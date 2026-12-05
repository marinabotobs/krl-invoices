<?php

namespace App\Services;

use App\Models\InvoicePdfBatch;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class PdfInvoiceBatchProcessor
{
    public const MAX_PAGES = 200;

    public static function available(int $company): bool
    {
        if (! config('invoice-pdf-batches.enabled') || (! SoftoneGateway::demo($company) && ! PdfInvoiceBatchAnalysisPolicy::usesClaude($company))) {
            return false;
        }
        foreach (['pdfinfo', 'pdftotext', 'pdfseparate', 'pdfunite'] as $name) {
            if (! is_executable(self::binary($name))) return false;
        }

        return true;
    }

    private static function binary(string $name): string
    {
        return rtrim((string) config('invoice-pdf-batches.bin_dir'), '/').'/'.$name;
    }

    public static function canPreviewPage(): bool
    {
        return is_executable(self::binary('pdftoppm'));
    }

    public function previewPage(InvoicePdfBatch $batch, int $page): string
    {
        $original = Storage::disk('local')->path($batch->directory().'/source.pdf');

        return $this->run(['pdftoppm', '-f', (string) $page, '-l', (string) $page,
            '-scale-to', '1400', '-singlefile', '-png', $original], 12);
    }

    public function printedInvoiceNumber(string $pdf): ?string
    {
        try {
            $read = $this->run(['pdftotext','-layout','-enc','UTF-8','-f','1','-l','1',$pdf,'-'],5);
            return PdfInvoiceBoundaries::markers($read)['number'];
        } catch (Throwable) {
            return null;
        }
    }

    public function improveWeakTextProposal(InvoicePdfBatch $batch): ?array
    {
        if ($batch->state !== 'review' || count($batch->ranges ?? []) !== 1
            || $batch->pages < 2 || count($batch->review_pages ?? []) !== $batch->pages - 1) {
            return null;
        }
        try {
            $original = Storage::disk('local')->path($batch->directory().'/source.pdf');
            $pages = explode("\f", $this->run(['pdftotext', '-layout', '-enc', 'UTF-8', $original, '-'], 5));
            if (count($pages) < $batch->pages) return null;
            $proposal = PdfInvoiceBoundaries::propose(array_map(PdfInvoiceBoundaries::markers(...), array_slice($pages, 0, $batch->pages)));

            return count($proposal['ranges']) > 1 ? $proposal : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function importKinds(InvoicePdfBatch $batch): array
    {
        return $batch->state === 'ready' ? $this->classifyRanges($batch,$batch->ranges ?? []) : [];
    }

    public function classifyRanges(InvoicePdfBatch $batch, array $ranges): array
    {
        try {
            $disk = Storage::disk('local');
            $path = $batch->directory().'/document-kinds.json';
            $kinds = $disk->exists($path) ? json_decode($disk->get($path),true,4,JSON_THROW_ON_ERROR) : null;
            if (!is_array($kinds) || count($kinds) !== $batch->pages) {
                $source = $disk->path($batch->directory().'/source.pdf');
                $pages = explode("\f", $this->run(['pdftotext','-layout','-enc','UTF-8',$source,'-'],5));
                $kinds = array_map(fn ($page) => PdfInvoiceBoundaries::markers($page)['kind'], $pages);
            }

            $aiPath = $batch->directory().'/claude-groups.json';
            $aiGroups = $disk->exists($aiPath) ? json_decode($disk->get($aiPath),true,20,JSON_THROW_ON_ERROR) : [];

            return array_map(function ($range) use ($kinds,$aiGroups) {
                [$first,$last] = $range;
                $inside = array_slice($kinds,$first-1,$last-$first+1);
                if (in_array('agreement',$inside,true)) return 'agreement';
                foreach ($aiGroups as [$a,$b,$kind]) {
                    if ($kind === 'agreement' && $a <= $last && $b >= $first) return 'agreement';
                    if ($a === $first && $b === $last && $kind==='other') return 'unknown';
                }
                // AI boundaries alone never turn an unknown document into an automatically queued invoice.
                return $inside[0] ?? 'unknown';
            }, $ranges);
        } catch (Throwable) {
            return [];
        }
    }

    public function detect(InvoicePdfBatch $batch): void
    {
        $disk = Storage::disk('local');
        $folder = $disk->path($batch->directory());
        $original = $folder.'/source.pdf';
        $info = $this->run(['pdfinfo', $original], 12);
        if (! preg_match('/^Pages:\s*([0-9]+)\s*$/m', $info, $m)) throw new RuntimeException('Invalid PDF.');
        $pages = (int) $m[1];
        if ($pages < 1 || $pages > self::MAX_PAGES) throw new RuntimeException('Unsupported page count.');
        $batch->update(['pages' => $pages]);

        try {
            $text = $this->run(['pdftotext','-layout','-enc','UTF-8',$original,'-'], 40);
            $embedded = explode("\f", $text);
        } catch (Throwable) {
            $embedded = [];
        }

        $markers = [];
        for ($i = 1; $i <= $pages; $i++) {
            $page = $embedded[$i - 1] ?? '';
            $marker = PdfInvoiceBoundaries::markers($page);
            if ($marker['number'] === null && $marker['page'] === null && mb_strlen(trim($page)) < 100) {
                try {
                    $marker = PdfInvoiceBoundaries::markers($this->ocr($original, $folder, $i));
                } catch (Throwable) {
                    // Unknown boundaries remain flagged; never infer a split from an OCR failure.
                }
            }
            $markers[] = $marker;
            if ($i % 5 === 0 || $i === $pages) {
                $batch->update(['processed_pages' => $i]);
            }
        }
        $plan = PdfInvoiceBoundaries::propose($markers);
        // Keep only document categories, not OCR text or invoice identifiers.
        $disk->put($batch->directory().'/document-kinds.json',
            json_encode(array_column($markers, 'kind'), JSON_THROW_ON_ERROR));
        $batch->update(['state' => 'review', 'ranges' => $plan['ranges'], 'review_pages' => $plan['review']]);
    }

    public function split(InvoicePdfBatch $batch): void
    {
        $disk = Storage::disk('local');
        $folder = $disk->path($batch->directory());
        $folderOut = $batch->directory().'/output';
        $disk->makeDirectory($folderOut);
        $size = 0;
        try {
            foreach ($batch->ranges as $i => [$first, $last]) {
                $parts = [];
                try {
                    $scratchBytes = 0;
                    for ($p = $first; $p <= $last; $p++) {
                        $this->run(['pdfseparate', '-f', (string) $p, '-l', (string) $p, $folder.'/source.pdf', $folder.'/part-%d.pdf'], 15);
                        $fragment = $folder.'/part-'.$p.'.pdf';
                        $bytes = filesize($fragment);
                        if ($bytes === false || $bytes < 1 || ($scratchBytes += $bytes) > 80 * 1024 * 1024) {
                            throw new RuntimeException('Intermediate output too large.');
                        }
                        $parts[] = $fragment;
                    }
                    $final = $disk->path($folderOut.'/'.($i + 1).'.pdf');
                    $this->run(['pdfunite', ...$parts, $final], 35);
                    $bytes = filesize($final);
                    if ($bytes === false || $bytes < 1 || ($size += $bytes) > 160 * 1024 * 1024) {
                        throw new RuntimeException('Output too large.');
                    }
                } finally {
                    foreach (glob($folder.'/part-*.pdf') ?: [] as $part) @unlink($part);
                }
            }
            $batch->update(['state' => 'ready']);
        } catch (Throwable $e) {
            $disk->deleteDirectory($folderOut);
            throw $e;
        }
    }

    private function ocr(string $source, string $folder, int $page): string
    {
        $ocr = config('invoice-pdf-batches.ocr_bin');
        if (PHP_OS_FAMILY === 'Linux' && is_string($ocr) && $ocr !== '' && is_executable($ocr) && self::canPreviewPage()) {
            $raster = $this->run(['pdftoppm','-f',(string)$page,'-l',(string)$page,'-scale-to','1800','-gray','-singlefile',$source],12);
            $process = new Process([$ocr,'stdin','stdout','-l','ell+eng'],env:['OMP_THREAD_LIMIT'=>'1'],input:$raster,timeout:15);

            return $process->mustRun()->getOutput();
        }


        $binary = config('softone.local_scan_binary');
        if (PHP_OS_FAMILY !== 'Darwin' || ! is_string($binary) || ! is_executable($binary)) return '';
        $temp = $folder.'/ocr-'.$page.'.pdf';
        try {
            $this->run(['pdfseparate','-f',(string) $page,'-l',(string) $page,$source,$folder.'/ocr-%d.pdf'], 10);
            $process = new Process([$binary, $temp], env: ['LC_ALL' => 'C'], timeout: 14);
            $result = json_decode($process->mustRun()->getOutput(), true, 12, JSON_THROW_ON_ERROR);
            $lines = $result[0]['text'] ?? [];

            return is_array($lines) ? implode("\n", array_filter($lines, 'is_string')) : '';
        } finally {
            @unlink($temp);
        }
    }

    private function run(array $args, int $timeout): string
    {
        $args[0] = self::binary($args[0]);
        $process = new Process($args, env: ['LC_ALL' => 'C'], timeout: $timeout);

        return $process->mustRun()->getOutput();
    }
}
