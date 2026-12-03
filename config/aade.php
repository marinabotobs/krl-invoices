<?php

return [
    'registration_enabled' => (bool) env('INVOICEAI_AADE_REGISTRY_ENABLED', false),
    'username' => env('INVOICEAI_AADE_REGISTRY_USERNAME'),
    'password' => env('INVOICEAI_AADE_REGISTRY_PASSWORD'),
];
