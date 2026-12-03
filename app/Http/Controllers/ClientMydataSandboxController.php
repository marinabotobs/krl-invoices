<?php

namespace App\Http\Controllers;

use App\Models\AccountingClient;
use App\Models\AccountingClientMydataConnection;
use App\Models\User;
use App\Rules\Afm;
use App\Services\Aade\MydataSandboxImport;
use App\Services\Aade\MydataSandboxReader;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ClientMydataSandboxController extends Controller
{
    public function show(Request $request, string $client)
    {
        return $this->render($this->accountingClient($request, $client), $this->environment($request), false);
    }

    public function update(Request $request, string $client)
    {
        $client = $this->accountingClient($request, $client);
        $environment = $this->environment($request);
        $redirect = ['client' => $client];
        if ($request->query->has('environment')) {
            $redirect['environment'] = $environment;
        }
        $recipient = (string) $client->vat_number;
        if (! Afm::isValid($recipient)) {
            return redirect()->route('accounting.clients.mydata', $redirect)
                ->with('error', 'Ο πελάτης χρειάζεται έγκυρο ελληνικό ΑΦΜ πριν ρυθμιστεί η σύνδεση.');
        }

        $values = $request->validate([
            'mydata_username' => ['required', 'string', 'regex:/\A[\x21-\x7e]{1,250}\z/D'],
            'mydata_subscription_key' => ['nullable', 'string', 'regex:/\A[\x21-\x7e]{1,250}\z/D'],
        ], [
            'mydata_username.required' => 'Συμπλήρωσε το αναγνωριστικό χρήστη myDATA.',
            'mydata_username.regex' => 'Το αναγνωριστικό χρήστη myDATA δεν έχει έγκυρη μορφή.',
            'mydata_subscription_key.regex' => 'Το κλειδί myDATA δεν έχει έγκυρη μορφή.',
        ]);

        DB::transaction(function () use ($client, $recipient, $values, $environment): void {
            // Lock the parent so first-time saves and blank-key retries are serialized.
            $locked = AccountingClient::whereKey($client->id)
                ->where('company_id', $client->company_id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->vat_number === $recipient, 409);

            $connection = AccountingClientMydataConnection::firstOrNew(['accounting_client_id' => $locked->id, 'environment' => $environment]);
            $username = $values['mydata_username'];
            $key = $values['mydata_subscription_key'] ?? null;
            if ($key === null) {
                try {
                    $sameIdentity = $connection->exists && $connection->recipient_vat === $recipient
                        && is_string($connection->username) && hash_equals($connection->username, $username);
                    $key = $sameIdentity ? $connection->subscription_key : null;
                } catch (DecryptException) {
                    $key = null;
                }
                if (! MydataSandboxReader::validCredentials($username, $key, $recipient)) {
                    throw ValidationException::withMessages([
                        'mydata_subscription_key' => 'Συμπλήρωσε το κλειδί για νέα σύνδεση, αλλαγή χρήστη ή αλλαγή ΑΦΜ.',
                    ]);
                }
            }

            $connection->fill(['recipient_vat' => $recipient, 'username' => $username, 'subscription_key' => $key])->save();
        });

        return redirect()->route('accounting.clients.mydata', $redirect)->with('success', 'Η σύνδεση myDATA αποθηκεύτηκε για αυτόν τον πελάτη.');
    }

    public function fetch(Request $request, string $client, MydataSandboxReader $reader)
    {
        return $this->render($this->accountingClient($request, $client), $this->environment($request), true, $reader, $request->user());
    }

    private function accountingClient(Request $request, string $id): AccountingClient
    {
        $company = current_company();
        $user = $request->user();
        abort_unless($company?->isAccountingOffice() && (int) $user?->company_id === (int) $company->id, 404);
        abort_unless($user->isAdmin(), 403);

        return $company->accountingClients()->findOrFail($id);
    }

    private function environment(Request $request): string
    {
        // Only query-string selectors are accepted; the server controls endpoint URLs.
        $environment = $request->query('environment', app()->environment('production') ? 'production' : 'sandbox');
        abort_unless(is_string($environment) && MydataSandboxReader::clientAvailable($environment), 404);

        return $environment;
    }

    private function render(AccountingClient $client, string $environment, bool $requested, ?MydataSandboxReader $reader = null, ?User $actor = null)
    {
        $recipient = (string) $client->vat_number;
        $validRecipient = Afm::isValid($recipient);
        $connection = AccountingClientMydataConnection::where('accounting_client_id', $client->id)->where('environment', $environment)->first();
        try {
            $storedUser = $connection?->username;
            $storedKey = $connection?->subscription_key;
        } catch (DecryptException) {
            $storedUser = $storedKey = null;
        }
        $hasKey = is_string($storedKey) && $storedKey !== '';
        $configured = $validRecipient && $connection?->recipient_vat === $recipient
            && MydataSandboxReader::validCredentials($storedUser, $storedKey, $recipient);
        $result = $requested && $configured ? $reader?->fetchForClient($storedUser, $storedKey, $recipient, $environment) : null;
        $importError = false;
        if ($environment === 'sandbox' && $result !== null && $actor !== null
            && ($result['documents'] !== [] || ($result['cancelledMarks'] ?? []) !== [])) {
            try {
                $result += app(MydataSandboxImport::class)->store($client, $actor, $result['documents'], $result['cancelledMarks'] ?? []);
            } catch (Throwable) {
                // Omit provider payloads, recipient identity and credentials from logs and errors.
                $importError = true;
            }
        }

        return response()->view('workspace.mydata-sandbox', [
            'client' => $client,
            'environment' => $environment,
            'availableEnvironments' => array_values(array_filter(['sandbox', 'production'], MydataSandboxReader::clientAvailable(...))),
            'configured' => $configured,
            'requested' => $requested,
            'result' => $result,
            'importError' => $importError,
            'hasKey' => $hasKey,
            'validRecipient' => $validRecipient,
            'username' => null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
