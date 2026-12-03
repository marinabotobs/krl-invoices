<?php

namespace App\Http\Controllers;

use App\Models\AccountingClient;
use App\Models\Invoice;
use App\Services\SoftoneGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ResetMydataSandboxCopiesController extends Controller
{
    public function __invoke(Request $request, string $client)
    {
        $user = $request->user();
        $company = $user->company;
        abort_unless($company?->isAccountingOffice() && SoftoneGateway::demo($company->id), 404);
        abort_unless($user->isAdmin() && ! config('app.debug'), 403);
        $selected = $company->accountingClients()->findOrFail($client);
        $request->validate(['confirm_local_sandbox_reset' => 'accepted']);

        $removed = DB::transaction(function () use ($company, $selected) {
            AccountingClient::where('company_id', $company->id)->lockForUpdate()->findOrFail($selected->id);

            return Invoice::where('company_id', $company->id)->where('accounting_client_id', $selected->id)
                ->whereNotNull('mydata_sandbox_mark')->where('file_path', '')->delete();
        });

        return redirect()->route('accounting.clients.mydata', ['client' => $selected->id, 'environment' => 'sandbox'])
            ->with('success', "Αφαιρέθηκαν {$removed} τοπικά αντίγραφα. Δεν έγινε καμία διαγραφή στην ΑΑΔΕ.");
    }
}
