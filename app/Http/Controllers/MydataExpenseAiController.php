<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\MydataExpenseAiDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MydataExpenseAiController
{
    public function __invoke(Request $request, Invoice $invoice, MydataExpenseAiDraft $draft): JsonResponse
    {
        $companyId = (int) $request->user()->company_id;
        abort_unless($companyId > 0 && $companyId === (int) $invoice->company_id, 404);
        $invoice->loadMissing(['lineItems', 'discounts', 'otherCharges']);
        $headers = ['Cache-Control' => 'private, no-store'];
        if (! MydataExpenseAiDraft::available($invoice, $companyId)) {
            return response()->json(['status' => 'ineligible'], 422, $headers);
        }

        $suggestions = $draft->suggest($invoice);

        return $suggestions === null
            ? response()->json(['status' => 'unavailable'], 503, $headers)
            : response()->json(['status' => 'suggested', 'lines' => $suggestions], 200, $headers);
    }
}
