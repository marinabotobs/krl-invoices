<?php

return [
    'sandbox' => [
        'enabled' => (bool) env('INVOICEAI_MYDATA_SANDBOX_ENABLED', false),
        'user' => env('INVOICEAI_MYDATA_SANDBOX_USER'),
        'key' => env('INVOICEAI_MYDATA_SANDBOX_KEY'),
        'recipient' => env('INVOICEAI_MYDATA_SANDBOX_RECIPIENT'),
    ],
    'ai_draft' => (bool) env('INVOICEAI_MYDATA_AI_DRAFT_ENABLED', false),
];
