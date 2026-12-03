<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\SoftoneConnection;
use App\Models\SoftoneTransmission;
use App\Services\SoftoneGateway;
use App\Services\LocalInvoiceScanner;
use App\Services\SoftoneInvoice;
use App\Services\SoftonePurchasePreflight;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SoftoneController extends Controller
{
    private function company(Request $request): int
    {
        $id = (int) $request->user()->company_id;
        abort_unless($id > 0 && $request->user()->isAdmin() && (int) current_company()?->id === $id, 403);

        return $id;
    }

    private function connection(int $company): ?SoftoneConnection
    {
        return SoftoneConnection::where('company_id', $company)->first();
    }

    private static function endpointVerified(?SoftoneConnection $connection, ?string $endpoint): bool
    {
        return $connection && $endpoint && $connection->verified_endpoint === hash('sha256', $endpoint);
    }

    public function index(Request $request)
    {
        $company = $this->company($request);
        $connection = $this->connection($company);

        return view('workspace.softone', [
            'options' => $connection?->options ?? [],
            'enabled' => $connection?->enabled ?? false,
            'hasPassword' => ! empty($connection?->credentials['password']),
            'username' => $connection?->credentials['username'] ?? null,
            'hasEndpoint' => SoftoneGateway::endpoint() !== null,
            'endpoint' => SoftoneGateway::endpoint(),
            'verified' => self::endpointVerified($connection, SoftoneGateway::endpoint()),
            'demo' => SoftoneGateway::demo($company),
            'writes' => config('softone.writes_enabled'),
        ]);
    }

    public function update(Request $request)
    {
        $company = $this->company($request);
        $demo = SoftoneGateway::demo($company);
        if (! $demo && ! SoftoneGateway::endpoint()) {
            return back()->with('error', 'Ο διαχειριστής του InvoiceAI πρέπει πρώτα να ορίσει το URL SoftOne στον διακομιστή.');
        }
        $connection = $this->connection($company);
        // Keep secrets out of flashed input, even when validation fails.
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'endpoint' => 'prohibited',
            'username' => ($demo ? 'nullable' : 'required').'|string|max:150',
            'password' => ($demo || ! empty($connection?->credentials['password']) ? 'nullable' : 'required').'|string|max:250',
            'app_id' => 'required|integer|min:1|max:2147483647',
            'erp_company' => 'required|integer|min:1|max:2147483647',
            'branch' => 'required|integer|min:0|max:2147483647',
            'module' => 'required|integer|min:0|max:2147483647',
            'ref_id' => 'required|integer|min:0|max:2147483647',
            'series' => 'required|integer|min:1|max:2147483647',
            'purchase_form' => ['nullable', 'string', 'max:100', 'regex:/\A[\p{L}\p{N} _.-]+\z/uD'],
            'purchase_quantity_field' => 'nullable|in:QTY,QTY1',
            'warehouse' => 'nullable|integer|min:1|max:2147483647',
            'currency_id' => 'required|integer|min:1|max:2147483647',
        ]);
        if (! $demo && $connection && ($connection->credentials['username'] ?? null) !== $data['username'] && empty($data['password'])) {
            return back()->with('error', 'Για αλλαγή χρήστη εισάγετε και τον νέο κωδικό.');
        }
        $credentials = $demo ? null : [
            'username' => $data['username'],
            'password' => $data['password'] ?? $connection?->credentials['password'] ?? null,
        ];
        unset($data['username'], $data['password'], $data['enabled']);
        SoftoneConnection::updateOrCreate(['company_id' => $company], [
            'options' => $data, 'credentials' => $credentials,
            'enabled' => $request->boolean('enabled'), 'verified_endpoint' => null, 'revision' => (string) Str::uuid(),
        ]);

        return back()->with('success', $demo ? 'Οι ρυθμίσεις προσομοίωσης αποθηκεύτηκαν.' : 'Οι ρυθμίσεις αποθηκεύτηκαν. Κάντε έλεγχο σύνδεσης πριν την αποστολή.');
    }

    public function test(Request $request, SoftoneGateway $gateway)
    {
        $company = $this->company($request);
        if (SoftoneGateway::demo($company)) {
            return back()->with('success', 'Η προσομοίωση είναι διαθέσιμη. Δεν έγινε κλήση σε ERP.');
        }
        $connection = $this->connection($company);
        $endpoint = SoftoneGateway::endpoint();
        if (! $connection?->enabled || ! $endpoint || ! $connection->credentials) {
            return back()->with('error', 'Αποθηκεύστε και ενεργοποιήστε πρώτα τη σύνδεση.');
        }
        SoftoneConnection::whereKey($connection->id)->where('revision', $connection->revision)->update(['verified_endpoint' => null]);
        try {
            $gateway->login($connection, $endpoint);
        } catch (Throwable) {
            return back()->with('error', 'Ο έλεγχος σύνδεσης απέτυχε. Ελέγξτε λογαριασμό, εταιρεία και δικαιώματα.');
        }
        // A concurrent settings save must not bless new credentials.
        $updated = SoftoneConnection::whereKey($connection->id)
            ->where('revision', $connection->revision)
            ->where('enabled', true)
            ->update(['verified_endpoint' => hash('sha256', $endpoint)]);

        return back()->with($updated ? 'success' : 'error', $updated
            ? 'Η σύνδεση με το SoftOne επιβεβαιώθηκε. Δεν καταχωρήθηκε παραστατικό.'
            : 'Οι ρυθμίσεις άλλαξαν κατά τον έλεγχο. Δοκιμάστε ξανά.');
    }

    public function state(Request $request, Invoice $invoice): ?array
    {
        $company = (int) $request->user()->company_id;
        if ($company < 1 || $company !== (int) $invoice->company_id || ! $request->user()->isAdmin()) {
            return null;
        }
        $demo = SoftoneGateway::demo($company);
        $connection = $this->connection($company);
        $history = $invoice->accounting_client_id !== null ? null : SoftoneTransmission::where('company_id', $company)->where('simulated', $demo)
            ->where('fingerprint', SoftoneInvoice::fingerprint($invoice))->first();
        $blocker = match (true) {
            $history !== null => null,
            $invoice->accounting_client_id !== null => 'Η αποστολή για πελάτες λογιστικού γραφείου χρειάζεται ξεχωριστή διασύνδεση για κάθε πελάτη.',
            ! $connection?->enabled => 'Ενεργοποιήστε τη σύνδεση στις ρυθμίσεις SoftOne.',
            ! $demo && ! self::endpointVerified($connection, SoftoneGateway::endpoint()) => 'Χρειάζεται επιτυχής έλεγχος σύνδεσης.',
            ! $demo && ! config('softone.writes_enabled') => 'Οι πραγματικές αποστολές δεν έχουν ενεργοποιηθεί στον διακομιστή.',
            (LocalInvoiceScanner::metadata($invoice->raw_response)['complete'] ?? true) === false => 'Η τοπική ανάγνωση δεν επιβεβαίωσε όλα τα πεδία. Το παραστατικό χρειάζεται χειροκίνητο έλεγχο.',
            default => SoftoneInvoice::blocker($invoice, $demo),
        };

        return [
            'blocked' => $blocker,
            'demo' => $demo,
            'status' => $history?->status,
            'remoteId' => $history?->remote_id,
            'warehouse' => ! empty($connection?->options['warehouse']),
            'lines' => $invoice->lineItems->map(fn ($line) => ['id' => $line->id, 'description' => $line->description])->values()->all(),
        ];
    }

    public function send(Request $request, Invoice $invoice, SoftoneGateway $gateway)
    {
        $company = $this->company($request);
        abort_unless($company === (int) $invoice->company_id, 404);
        $invoice->load(['lineItems', 'discounts', 'otherCharges']);
        $state = $this->state($request, $invoice);
        if ($state['status'] || $state['blocked']) {
            return back()->with('error', $state['blocked'] ?? 'Υπάρχει ήδη αποστολή ή εκκρεμής έλεγχος για αυτό το παραστατικό.');
        }
        $mapping = $request->validate([
            'confirmed' => 'accepted',
            'supplier_id' => 'required|integer|min:1|max:2147483647',
            'lines' => 'required|array|size:'.$invoice->lineItems->count(),
            'payment_id' => 'nullable|integer|min:1|max:2147483647',
            'lines.*' => 'required|array:id,type,vat_id',
            'lines.*.vat_id' => 'nullable|integer|min:1|max:2147483647',
            'lines.*.id' => 'required|integer|min:1|max:2147483647',
            'lines.*.type' => $state['warehouse'] ? 'required|in:item,service' : 'required|in:service',
        ]);
        if (array_diff($invoice->lineItems->modelKeys(), array_keys($mapping['lines']))) {
            return back()->with('error', 'Αντιστοιχίστε κάθε γραμμή του παραστατικού.');
        }
        $demo = $state['demo'];
        $endpoint = SoftoneGateway::endpoint();
        $connection = $this->connection($company);
        if (! $connection?->enabled || (! $demo && (! config('softone.writes_enabled') || ! self::endpointVerified($connection, $endpoint)))) {
            return back()->with('error', 'Οι ρυθμίσεις άλλαξαν. Ελέγξτε ξανά τη σύνδεση.');
        }
        if (empty($connection->options['warehouse']) && in_array('item', array_column($mapping['lines'], 'type'), true)) {
            return back()->with('error', 'Για είδη απαιτείται αποθήκη στις ρυθμίσεις.');
        }
        $fingerprint = SoftoneInvoice::fingerprint($invoice);
        $payload = SoftoneInvoice::payload($invoice, $connection->options, $mapping);
        $purchaseObject = ['OBJECT' => 'PURDOC', 'KEY' => ''];
        if (! empty($connection->options['purchase_form'])) {
            $purchaseObject['FORM'] = $connection->options['purchase_form'];
        }

        $base = [];
        if (! $demo) {
            try {
                $base = ['clientID' => $gateway->login($connection, $endpoint), 'appId' => (string) $connection->options['app_id']];
                $supplier = $gateway->request($endpoint, $base + [
                    'service' => 'getData', 'OBJECT' => 'SUPPLIER', 'KEY' => (string) $mapping['supplier_id'],
                    'LOCATEINFO' => 'SUPPLIER:AFM',
                ]);
                $returnedVat = $supplier['data']['SUPPLIER'][0]['AFM'] ?? null;
                if (! $supplier['success'] || ! is_string($returnedVat) ||
                    SoftoneInvoice::vat($returnedVat) !== SoftoneInvoice::vat($invoice->issuer_vat)) {
                    return back()->with('error', 'Το ΑΦΜ του προμηθευτή στο SoftOne δεν συμφωνεί με το τιμολόγιο.');
                }
                $calculated = $gateway->request($endpoint, $base + [
                    'service' => 'calculate',
                    'LOCATEINFO' => SoftonePurchasePreflight::locateInfo($connection->options), 'data' => $payload,
                ] + $purchaseObject);
                if (! SoftonePurchasePreflight::headerMatches($calculated, $invoice)) {
                    return back()->with('error', 'Το SoftOne δεν επιβεβαίωσε καθαρή αξία, ΦΠΑ και σύνολο. Δεν έγινε καταχώρηση.');
                }
                if (! SoftonePurchasePreflight::linesMatch($calculated, $invoice, $connection->options, $mapping)) {
                    return back()->with('error', 'Το SoftOne δεν επιβεβαίωσε τις γραμμές (είδη, ποσότητες, τιμές, αξίες ή ΦΠΑ). Δεν έγινε καταχώρηση.');
                }
            } catch (Throwable) {
                return back()->with('error', 'Απέτυχε ο έλεγχος του παραστατικού. Δεν έγινε καταχώρηση.');
            }

            $latest = $this->connection($company);
            if (! $latest?->enabled || $latest->revision !== $connection->revision || ! self::endpointVerified($latest, $endpoint)) {
                return back()->with('error', 'Οι ρυθμίσεις άλλαξαν κατά τον έλεγχο. Δεν έγινε καταχώρηση.');
            }
        }

        try {
            $transfer = SoftoneTransmission::create([
                'company_id' => $company, 'invoice_id' => $invoice->id, 'user_id' => $request->user()->id,
                'fingerprint' => $fingerprint, 'status' => 'sending', 'simulated' => $demo,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'Υπάρχει ήδη απόπειρα καταχώρησης. Δεν θα σταλεί δεύτερη φορά.');
        }

        if ($demo) {
            $transfer->update(['status' => 'sent', 'remote_id' => 'DEMO-'.$transfer->id]);

            return back()->with('success', 'Η προσομοίωση ολοκληρώθηκε. Δεν στάλθηκαν δεδομένα στο SoftOne.');
        }
        try {
            $result = $gateway->request($endpoint, $base + [
                'service' => 'setData', 'data' => $payload,
            ] + $purchaseObject);
            $id = $result['id'] ?? null;
            if (! $result['success'] || ! (is_int($id) || is_string($id)) || ! preg_match('/^[1-9][0-9]{0,20}$/D', (string) $id)) {
                throw new RuntimeException('softone_write_unconfirmed');
            }
            $transfer->update(['status' => 'sent', 'remote_id' => (string) $id]);

            return back()->with('success', 'Το παραστατικό καταχωρήθηκε στο SoftOne με κωδικό '.$id.'.');
        } catch (Throwable) {
            $transfer->update(['status' => 'unknown']);

            return back()->with('error', 'Δεν επιβεβαιώθηκε η καταχώρηση. Ελέγξτε το SoftOne πριν γίνει άλλη ενέργεια.');
        }
    }
}
