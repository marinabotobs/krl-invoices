<?php

namespace App\Services\Aade;

use App\Models\AccountingClient;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MydataSandboxImport
{
    /** @return array{imported:int, existing:int, skipped:int, cancelled:int, linked:int, links:array} */
    public function store(AccountingClient $client, User $user, array $documents, array $cancelledMarks = []): array
    {
        if (! app()->environment(['local', 'testing']) || (app()->environment('local') && config('app.debug'))
            || ! $user->isAdmin() || (int) $user->company_id !== (int) $client->company_id || ! $user->company?->isAccountingOffice()) {
            throw new RuntimeException('Invalid sandbox office context.');
        }

        return DB::transaction(function () use ($client, $user, $documents, $cancelledMarks) {
            $locked = AccountingClient::where('company_id', $user->company_id)->lockForUpdate()->findOrFail($client->id);
            if ($locked->vat_number !== $client->vat_number) {
                throw new RuntimeException('Sandbox client changed while fetching.');
            }
            $result = ['imported' => 0, 'existing' => 0, 'skipped' => 0, 'cancelled' => 0, 'linked' => 0, 'links' => []];
            foreach ($documents as $doc) {
                $mark = $doc['mark'] ?? '';
                $lines = $doc['lines'] ?? [];
                // Never persist a partial document or manufacture lines/amounts.
                if (! is_string($mark) || ! preg_match('/\A[1-9][0-9]{0,18}\z/D', $mark)
                    || ($doc['partialLines'] ?? true) || $lines === []
                    || count(array_unique(array_column($lines, 0))) !== count($lines)) {
                    $result['skipped']++;

                    continue;
                }

                $uid = is_string($doc['uid'] ?? null) && preg_match('/\A[a-f0-9]{40}\z/Di', $doc['uid'])
                    ? strtoupper($doc['uid']) : null;
                $type = in_array($doc['type'] ?? null, ['1.1','2.1','5.1','5.2'], true) ? $doc['type'] : null;
                $correlated = $doc['correlated'] ?? [];
                $invoice = Invoice::query()->where('company_id', $user->company_id)
                    ->where('accounting_client_id', $client->id)->where('mydata_sandbox_mark', $mark)->first();
                if ($invoice) {
                    if ($uid !== null && $invoice->mydata_sandbox_uid === null) {
                        $invoice->update(['mydata_sandbox_uid' => $uid]);
                    }
                    if ($type !== null && $invoice->mydata_sandbox_type === null) {
                        $invoice->update(['mydata_sandbox_type' => $type, 'mydata_sandbox_correlated' => $correlated]);
                    }
                    $result['existing']++;
                } else {
                    $invoice = Invoice::create([
                        'company_id' => $user->company_id, 'user_id' => $user->id, 'accounting_client_id' => $client->id,
                        'mydata_sandbox_mark' => $mark, 'mydata_sandbox_uid' => $uid,
                        'mydata_sandbox_type' => $type, 'mydata_sandbox_correlated' => $correlated, 'invoice_number' => $doc['number'] ?: null,
                        'invoice_date' => preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $doc['date']) ? $doc['date'] : null,
                        'issuer_name' => $doc['supplier'], 'issuer_vat' => $doc['issuerVat'] ?? null,
                        'customer_name' => $locked->name, 'customer_vat' => $locked->vat_number,
                        'currency' => 'EUR', 'subtotal' => $doc['net'], 'vat_total' => $doc['vat'], 'grand_total' => $doc['gross'],
                        'file_path' => '',
                    ]);
                    foreach ($lines as [$position, $net, $vat]) {
                        $invoice->lineItems()->create([
                            'description' => 'Γραμμή myDATA '.$position.' · χωρίς περιγραφή είδους',
                            'mydata_line_number' => (int) $position, 'mydata_line_vat' => $vat, 'line_total' => $net,
                            'quantity' => 0, 'unit_price' => 0,
                        ]);
                    }
                    $result['imported']++;
                }
                $result['links'][$mark] = route('invoices.show', $invoice);
            }

            $base = Invoice::query()->where('company_id', $user->company_id)
                ->where('accounting_client_id', $client->id)->whereNotNull('mydata_sandbox_mark');
            $explicit = array_values(array_filter($cancelledMarks,
                fn ($mark) => is_string($mark) && preg_match('/\A[1-9][0-9]{0,18}\z/D', $mark)));
            if ($explicit !== []) {
                $result['cancelled'] = (clone $base)->whereIn('mydata_sandbox_mark', $explicit)
                    ->whereNull('mydata_sandbox_cancelled_at')->update(['mydata_sandbox_cancelled_at' => now()]);
            }
            // Only join an explicitly cancelled record to a later active version by the AADE UID.
            // Never infer a replacement from the printed number or counterparty alone.
            foreach ((clone $base)->whereNotNull('mydata_sandbox_uid')->whereNotNull('mydata_sandbox_cancelled_at')->whereNull('mydata_sandbox_replaced_by')->get() as $old) {
                $match = (clone $base)->where('mydata_sandbox_uid', $old->mydata_sandbox_uid)
                    ->whereNull('mydata_sandbox_cancelled_at')->get()->filter(fn (Invoice $row) => strlen($row->mydata_sandbox_mark) > strlen($old->mydata_sandbox_mark)
                        || (strlen($row->mydata_sandbox_mark) === strlen($old->mydata_sandbox_mark)
                            && strcmp($row->mydata_sandbox_mark, $old->mydata_sandbox_mark) > 0)
                    );
                if ($match->count() === 1 && $old->mydata_sandbox_replaced_by !== $match->first()->mydata_sandbox_mark) {
                    $old->update(['mydata_sandbox_replaced_by' => $match->first()->mydata_sandbox_mark]);
                    $result['linked']++;
                }
            }

            return $result;
        });
    }
}
