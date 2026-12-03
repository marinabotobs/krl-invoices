<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Rules\Afm;
use App\Services\Aade\RegistrationLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        // This guest endpoint serves synthetic local data only, regardless of credentials.
        if ($lookup->mode() !== 'demo') {
            return response()->json(['status' => 'unavailable'], 200, $headers);
        }

        $result = $lookup->find($afm);
        unset($result['activity_code']);

        return response()->json($result, 200, $headers);
    }
}
