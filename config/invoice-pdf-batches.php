<?php

return [
    'enabled' => (bool) env('INVOICEAI_PDF_BATCH_ENABLED', false),
    'claude_enabled' => (bool) env('INVOICEAI_PDF_BATCH_CLAUDE_ENABLED', false),
    'claude_company_id' => env('INVOICEAI_PDF_BATCH_CLAUDE_COMPANY_ID'),
    'haiku_enabled' => (bool) env('INVOICEAI_PDF_BATCH_HAIKU_ENABLED', false),
    'ocr_bin' => env('INVOICEAI_PDF_BATCH_OCR_BIN'),
    'bin_dir' => env('INVOICEAI_PDF_BATCH_BIN_DIR', '/opt/homebrew/bin'),
];
