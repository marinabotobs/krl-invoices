<?php

namespace App\Services;

final class PdfInvoiceBatchAnalysisPolicy
{
    /** A non-demo account requires its own opt-in. The global batch flag stays off by default. */
    public static function usesClaude(int $companyId): bool
    {
        return PHP_OS_FAMILY === 'Linux'
            && config('invoice-pdf-batches.enabled')
            && config('invoice-pdf-batches.claude_enabled')
            && $companyId > 0
            && $companyId === (int) config('invoice-pdf-batches.claude_company_id')
            && filled(config('services.anthropic.api_key'))
            && filled(config('services.anthropic.model'));
    }

    public static function canAnalyse(int $companyId): bool
    {
        return PdfInvoiceBatchProcessor::available($companyId)
            && (self::usesClaude($companyId) || (SoftoneGateway::demo($companyId) && app(LocalInvoiceScanner::class)->available()));
    }
}
