<?php

namespace App\Http\Controllers;

use App\Services\SoftoneGateway;
use Illuminate\Http\Request;

final class MydataIncomingPreviewController
{
    public function __invoke(Request $request)
    {
        $company = $request->user()->company;
        abort_unless($company?->isAccountingOffice() && SoftoneGateway::demo($company->id), 404);

        // Hardcoded demonstration records. No credential fields, network access, or database writes.
        $documents = $request->boolean('sample') ? [
            [
                'number' => 'DEMO Α-17', 'mark' => 'Δείγμα 001', 'supplier' => 'Προμηθευτής Α (συνθετικός)',
                'date' => '01/12/2026', 'net' => 130, 'vat' => 31.20, 'gross' => 161.20,
                'lines' => [['01', 100, 24], ['02', 30, 7.20]],
            ],
            [
                'number' => 'DEMO Β-42', 'mark' => 'Δείγμα 002', 'supplier' => 'Προμηθευτής Β (συνθετικός)',
                'date' => '02/12/2026', 'net' => 80, 'vat' => 19.20, 'gross' => 99.20,
                'lines' => [['01', 80, 19.20]],
            ],
        ] : null;

        return response()->view('workspace.mydata-incoming-preview', compact('documents'))
            ->header('Cache-Control', 'private, no-store');
    }
}
