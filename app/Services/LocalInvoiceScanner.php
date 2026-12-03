<?php

namespace App\Services;

use App\Exceptions\InvoiceExtractionException;
use App\Models\Invoice;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class LocalInvoiceScanner
{
    private const PREFIX = 'invoiceai-local-v1:';

    private const NUM = '[+-]?(?:\d{1,3}(?:\.\d{3})+|\d+),\d{2}';

    public static function available(): bool
    {
        $binary = config('softone.local_scan_binary');

        return app()->environment('local') && PHP_OS_FAMILY === 'Darwin'
            && is_string($binary) && $binary !== '' && is_executable($binary);
    }

    public function scan(string $path): array
    {
        $file = Storage::disk(Invoice::FILE_DISK)->path($path);
        try {
            $process = new Process([config('softone.local_scan_binary'), $file], timeout: 22);
            $process->mustRun();
            $pages = json_decode($process->getOutput(), true, 16, JSON_THROW_ON_ERROR);
            $ocr = trim(implode("\n", array_merge(...array_column($pages, 'text'))));
            $qr = array_slice(array_values(array_unique(array_filter(array_merge(...array_column($pages, 'qr')),
                fn ($value) => is_string($value) && strlen($value) <= 1500))), 0, 5);
            $embedded = '';
            $pdftotext = config('softone.local_pdftotext');
            if (is_string($pdftotext) && is_executable($pdftotext) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'pdf') {
                $read = new Process([$pdftotext, '-enc', 'UTF-8', '-layout', '-f', '1', '-l', '8', $file, '-'], timeout: 5);
                $read->run();
                $embedded = $read->isSuccessful() ? trim($read->getOutput()) : '';
            }
            $text = $embedded !== '' ? $embedded : $ocr;
            if ($text === '' && $qr === []) {
                throw new InvoiceExtractionException('Δεν βρέθηκε αναγνώσιμο κείμενο ή QR.');
            }
            $orderConfirmation = LocalOrderConfirmation::read($text);
            $data = self::parse($text);
            $ai = ! $data['complete'] && $orderConfirmation === null ? app(LocalInvoiceAi::class)->read($text) : null;
            if ($ai !== null) {
                $data = $ai;
            }
            if ($orderConfirmation !== null) {
                $data['complete'] = false;
                $data['totals'] = ['subtotal' => null, 'vat_total' => null, 'grand_total' => null];
                $data['line_items'] = [];
            }
            $data['raw_response'] = self::PREFIX.Crypt::encryptString(json_encode([
                'source' => $embedded !== '' ? 'pdf_text' : 'ocr',
                'order_confirmation' => $orderConfirmation,
                'ai' => $ai !== null,
                'amounts_agree' => $data['amounts_agree'] ?? null,
                'unconfirmed' => $data['unconfirmed'] ?? null,
                'reverse_charge' => $data['reverse_charge'] ?? false,
                'observed_lines' => $ai !== null ? array_map(fn ($row) => [
                    'quantity' => $row['quantity'] !== null, 'unit_price' => $row['unit_price'] !== null,
                ], $ai['line_items']) : null,
                'pages' => count($pages), 'qr' => $qr, 'text' => mb_substr($text, 0, 8000),
                'complete' => $data['complete'],
                'observed_totals' => array_map(fn ($value) => $value !== null, $data['totals']),
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));

            return $data;
        } catch (InvoiceExtractionException $e) {
            throw $e;
        } catch (Throwable) {
            throw new InvoiceExtractionException('Δεν μπόρεσε να διαβαστεί τοπικά το αρχείο. Ελέγξτε ότι ανοίγει και ότι το PDF έχει έως 8 σελίδες.');
        }
    }

    public static function metadata(?string $stored): ?array
    {
        if (! is_string($stored) || ! str_starts_with($stored, self::PREFIX)) {
            return null;
        }
        try {
            return json_decode(Crypt::decryptString(substr($stored, strlen(self::PREFIX))), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }
    }

    private static function amount(?string $value): ?float
    {
        return $value === null ? null : (float) str_replace(',', '.', str_replace('.', '', $value));
    }

    public static function parse(string $text): array
    {
        // Conservative extraction for Greek documents with recognizable labels and tables.
        // Never use arbitrary remarks or a QR payload to guess invoice totals.
        $text = str_replace(["\u{00a0}", "\r"], [' ', ''], $text);
        $field = function (string $regex) use ($text): ?string {
            return preg_match($regex, $text, $m) ? trim($m[1]) : null;
        };
        $net = self::amount($field('/Καθαρή\h+Αξία\h*:\h*('.self::NUM.')\h*€/ui'));
        $vat = self::amount($field('/(?:Αξία\h+ΦΠΑ|Σύνολο\h+ΦΠΑ)\h*:\h*('.self::NUM.')\h*€/ui'));
        $gross = self::amount($field('/(?:Πληρωτέο|Γενικό\h+Σύνολο|Σύνολο\h+Πληρωτέο)\h*:\h*('.self::NUM.')\h*€/ui'));
        $discount = self::amount($field('/Αξία\h+Εκπτώσεων\h*:\h*('.self::NUM.')\h*€/ui'));
        $other = self::amount($field('/Παρακράτηση\/Επιβάρυνση\h*:\h*('.self::NUM.')\h*€/ui'));
        preg_match('/Νούμερο\h+Ημερομηνία[^\n]*\n[^\n]*?(?<number>[\p{L}\p{N}\-\/]+)\h{2,}(?<date>\d{2}\/\d{2}\/\d{4})/ui', $text, $head);
        $date = null;
        if (! empty($head['date'])) {
            [$day,$month,$year] = array_map('intval', explode('/', $head['date']));
            if (checkdate($month,$day,$year)) {
                $date = sprintf('%04d-%02d-%02d',$year,$month,$day);
            }
        }
        $parts = preg_split('/^\h*Συναλλασσόμενος\h+Στοιχεία παραστατικού.*$/mui', $text, 2);
        $issuer = $buyer = $issuerVat = $buyerVat = null;
        if (count($parts) === 2) {
            $issuer = preg_split('/\n/', trim($parts[0]))[0] ?? null;
            $buyer = preg_split('/\h{2,}/u', preg_split('/\n/', trim($parts[1]))[0])[0] ?? null;
            $pattern = '/Α\.?\h*Φ\.?\h*Μ\.?\h*:\h*(?:EL)?\h*(\d{9})(?!\d)/ui';
            $issuerVat = preg_match($pattern, $parts[0], $m) ? $m[1] : null;
            $buyerVat = preg_match($pattern, $parts[1], $m) ? $m[1] : null;
        }
        $lines = [];
        if (preg_match('/^\h*Περιγραφή\h+Ποσότητα\h+Τιμή[^\n]*\n(.*?)(?:^\h*Σελίδα|^\h*Ανάλυση\h+ΦΠΑ|\z)/msui', $text, $table)) {
            preg_match_all('/^\h*(\S[^\n]*?)\h{2,}(\d+(?:,\d{1,4})?)\h+\p{L}[\p{L}.]*\h+('.self::NUM.')\h+0(?:,00)?\h+(\d{1,2})\h+('.self::NUM.')\h*$/mu', $table[1], $matches, PREG_SET_ORDER);
            foreach (array_slice($matches, 0, 100) as $m) {
                $lines[] = ['description' => mb_substr(trim($m[1]),0,250), 'quantity' => (float) str_replace(',', '.', $m[2]),
                    'unit_price' => self::amount($m[3]), 'vat_rate' => (int) $m[4], 'line_total' => self::amount($m[5])];
            }
        }
        $complete = $net !== null && $vat !== null && $gross !== null && ! empty($lines) && $issuerVat !== null
            && $date !== null && ! empty($head['number']) && $discount === 0.0 && $other === 0.0
            && SoftoneInvoice::cents(array_sum(array_column($lines, 'line_total'))) === SoftoneInvoice::cents($net)
            && SoftoneInvoice::cents($net+$vat) === SoftoneInvoice::cents($gross);

        return [
            'invoice_number' => isset($head['number']) ? mb_substr($head['number'],0,150) : null,
            'invoice_date' => $date,
            'issuer' => ['name' => $issuer ? mb_substr(trim($issuer),0,250) : 'Εκδότης προς έλεγχο', 'vat_number' => $issuerVat],
            'customer' => ['name' => $buyer ? mb_substr(trim($buyer),0,250) : null, 'vat_number' => $buyerVat],
            'currency' => $gross !== null ? 'EUR' : null,
            'line_items' => $lines, 'totals' => ['subtotal' => $net, 'vat_total' => $vat, 'grand_total' => $gross],
            'complete' => $complete,
        ];
    }
}
