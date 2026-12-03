<?php

return [
    'enabled' => (bool) env('INVOICEAI_PDF_BATCH_ENABLED', false),
    'bin_dir' => env('INVOICEAI_PDF_BATCH_BIN_DIR', '/opt/homebrew/bin'),
];
