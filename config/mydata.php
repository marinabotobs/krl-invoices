<?php

return [
    'sandbox' => [
        'enabled' => (bool) env('INVOICEAI_MYDATA_SANDBOX_ENABLED', false),
        'user' => env('INVOICEAI_MYDATA_SANDBOX_USER'),
        'key' => env('INVOICEAI_MYDATA_SANDBOX_KEY'),
        'recipient' => env('INVOICEAI_MYDATA_SANDBOX_RECIPIENT'),
    ],
    'client_environments' => [
        'sandbox' => [
            'endpoint' => env('INVOICEAI_MYDATA_CLIENT_SANDBOX_URL', 'https://mydataapidev.aade.gr/RequestDocs'),
        ],
        'production' => [
            'enabled' => (bool) env('INVOICEAI_MYDATA_CLIENT_PRODUCTION_ENABLED', false),
            'endpoint' => env('INVOICEAI_MYDATA_CLIENT_PRODUCTION_URL', 'https://mydatapi.aade.gr/myDATA/RequestDocs'),
        ],
    ],
    'ai_draft' => (bool) env('INVOICEAI_MYDATA_AI_DRAFT_ENABLED', false),
];
