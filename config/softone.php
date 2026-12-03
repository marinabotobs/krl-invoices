<?php

return [
    'endpoint' => env('INVOICEAI_SOFTONE_ENDPOINT'),
    'writes_enabled' => (bool) env('INVOICEAI_SOFTONE_WRITES_ENABLED', false),
    'demo_company_id' => env('INVOICEAI_SOFTONE_DEMO_COMPANY_ID'),
];
