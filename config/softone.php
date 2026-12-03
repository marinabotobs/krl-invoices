<?php

return [
    'endpoint' => env('INVOICEAI_SOFTONE_ENDPOINT'),
    'writes_enabled' => (bool) env('INVOICEAI_SOFTONE_WRITES_ENABLED', false),
    'local_scan_binary' => env('INVOICEAI_LOCAL_SCAN_BINARY'),
    'local_invoice_ai' => (bool) env('INVOICEAI_LOCAL_INVOICE_AI', false),
    'local_pdftotext' => env('INVOICEAI_LOCAL_PDFTOTEXT'),
    'unlimited_preview_upload_user_id' => env('INVOICEAI_UNLIMITED_PREVIEW_UPLOAD_USER_ID'),
    'demo_company_id' => env('INVOICEAI_SOFTONE_DEMO_COMPANY_ID'),
];
