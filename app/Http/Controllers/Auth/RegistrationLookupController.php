<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\Afm;
use App\Services\Aade\RegistrationLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

final class RegistrationLookupController extends Controller
{
    public function __invoke(Request $request, RegistrationLookup $lookup): JsonResponse
    {
        $value = $request->input('vat_number');
        $afm = is_string($value) && strlen($value) < 40 ? Afm::normalize($value) : '';
        $headers = ['Cache-Control' => 'private, no-store'];
        if (! Afm::isValid($afm)) {
            return response()->json(['status' => 'invalid'], 422, $headers);
        }
        $mode = $lookup->mode();
        if ($mode === null) {
            return response()->json(['status' => 'unavailable'], 200, $headers);
        }
        if ($mode !== 'demo'
            && ! RateLimiter::attempt('invoiceai:registration-aade', 24, fn () => true, 60)) {
            return response()->json(['status' => 'unavailable'], 429, $headers);
        }

        return response()->json($lookup->find($afm), 200, $headers);
    }
}
