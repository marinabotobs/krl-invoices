<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceDiscount;
use App\Models\InvoiceLineItem;
use App\Models\InvoiceOtherCharge;
use App\Notifications\WhatsApp\InvoiceFailed;
use App\Notifications\WhatsApp\InvoiceProcessed;
use App\Notifications\WhatsApp\UsageWarning;
use App\Services\ClaudeInvoiceExtractor;
use App\Services\DemoInvoiceSample;
use App\Services\InvoiceListStatus;
use App\Services\LocalInvoiceDetails;
use App\Services\LocalInvoiceScanner;
use App\Services\LocalOrderConfirmation;
use App\Services\SoftoneGateway;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $query = Invoice::orderByDesc('id');
        $office = current_company()?->isAccountingOffice() ?? false;
        $client = $this->selectedClient($request);
        if ($client !== null) {
            $query->where('accounting_client_id', $client->id);
        }
        if (! $office && ! is_file(public_path('build/manifest.json')) && ! is_file(public_path('hot'))) {
            return view('invoices.index', ['invoices' => $query->paginate(15)]);
        }

        $search = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        if ($search !== '') {
            $query->where(fn ($builder) => $builder->whereLike('invoice_number', '%'.$search.'%')
                ->orWhereLike('issuer_name', '%'.$search.'%'));
        }
        $invoices = $query->with(['lineItems', 'discounts', 'otherCharges'])->paginate(15)->withQueryString();
        $companyId = (int) $request->user()->company_id;
        $transmissions = $companyId > 0 && $request->user()->isAdmin()
            ? InvoiceListStatus::transfers($invoices, $companyId) : collect();
        $rows = $invoices->map(fn (Invoice $invoice) => [
            'id' => $invoice->id, 'issuer' => $invoice->issuer_name ?: 'Χωρίς εκδότη',
            'issuerRegion' => \App\Services\IssuerRegion::forInvoice($invoice)['label'],
            'number' => $invoice->invoice_number, 'date' => $invoice->invoice_date?->format('d/m/Y'),
            'uploaded' => $invoice->created_at ? date_el($invoice->created_at) : null,
            'url' => route('invoices.show', $invoice),
        ] + InvoiceListStatus::forInvoice($invoice, $transmissions->get($invoice->id)))->all();
        $directory = ['rows' => $rows, 'query' => $search, 'office' => $office, 'clientName' => $client?->name,
            'clientId' => $client?->id, 'total' => $invoices->total(),
            'page' => $invoices->currentPage(), 'lastPage' => $invoices->lastPage(),
            'previous' => $invoices->previousPageUrl(), 'next' => $invoices->nextPageUrl(),
            'index' => route('invoices.index'), 'clear' => route('invoices.index', $client ? ['client' => $client->id] : []),
            'upload' => route('invoices.create', $client ? ['client' => $client->id] : []),
            'export' => $companyId > 0 && (int) current_company()?->id === $companyId
                ? route('invoices.export', array_filter(['client' => $client?->id, 'q' => $search], fn ($value) => $value !== null && $value !== '')) : null,
            'clients' => $office ? route('accounting.clients.index') : null];

        return view('workspace.invoices', compact('directory'));
    }

    private function selectedClient(Request $request): ?\App\Models\AccountingClient
    {
        if (! $request->query->has('client')) {
            return null;
        }
        $id = $request->query('client');
        $company = current_company();
        abort_unless($company?->isAccountingOffice() && (int) $request->user()->company_id === (int) $company->id
            && is_string($id) && ctype_digit($id), 404);

        return $company->accountingClients()->findOrFail((int) $id);
    }

    public function create(Request $request)
    {
        $office = current_company()?->isAccountingOffice() ?? false;
        $client = $this->selectedClient($request);
        if ($office && $client === null) {
            return redirect()->route('accounting.clients.index')->with('info', 'Διάλεξε πελάτη για το νέο ανέβασμα.');
        }
        $built = is_file(public_path('build/manifest.json')) || is_file(public_path('hot'));

        return view($built || $office ? 'workspace.upload' : 'invoices.create', [
            'client' => $client,
            'usesSyntheticSample' => SoftoneGateway::demo((int) current_company()?->id),
            'sampleAvailable' => DemoInvoiceSample::available(),
            'localScanning' => LocalInvoiceScanner::available() && SoftoneGateway::demo((int) current_company()?->id),
        ]);
    }

    public function store(Request $request)
    {
        $company = current_company();

        // Users without a company cannot upload.
        if (! $company && ! $request->user()->is_super_admin) {
            return redirect()->route('dashboard')
                ->with('error', 'Ο λογαριασμός σας δεν είναι συνδεδεμένος με εταιρεία.');
        }

        $client = null;
        if ($company?->isAccountingOffice()) {
            abort_unless((int) $request->user()->company_id === (int) $company->id, 404);
            $clientId = $request->validate(['accounting_client_id' => ['required', 'integer', 'min:1']])['accounting_client_id'];
            $client = $company->accountingClients()->findOrFail($clientId);
        } else {
            abort_if($request->filled('accounting_client_id'), 404);
        }

        $demo = SoftoneGateway::demo((int) $company?->id);
        if ($request->boolean('use_demo_sample') && $demo && DemoInvoiceSample::available()) {
            $files = [DemoInvoiceSample::file()];
        } else {
            $request->validate([
                'invoice_files' => 'required|array|min:1',
                'invoice_files.*' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,pdf'],
            ]);
            $files = $request->file('invoice_files');
        }

        if ($demo && count($files) > 1) {
            return back()->with('error', 'Για την τοπική ανάγνωση επιλέξτε ένα αρχείο τη φορά.');
        }

        if ($demo && ! LocalInvoiceScanner::available() && collect($files)->contains(fn ($file) => ! DemoInvoiceSample::matches($file))) {
            return back()->with('error', 'Η τοπική προσομοίωση δέχεται μόνο το συνθετικό δείγμα. Δεν αποθηκεύτηκε ούτε στάλθηκε το αρχείο σας.');
        }
        $unlimitedPreview = SoftoneGateway::unlimitedPreviewUploads($request->user(), (int) $company?->id);
        $manualContract = ! $unlimitedPreview && ! $request->user()->is_super_admin && ($company?->hasManualInvoiceContract() ?? false);
        // Local free trial (unless paid or on a manual contract): total limit and
        // end date are enforced per file with an atomic reservation below.
        $trial = ($company && ! $unlimitedPreview && ! $request->user()->is_super_admin) ? $company->governingTrial() : null;

        if ($trial) {
            $denial = $trial->denial(count($files));

            if ($denial) {
                return redirect()->route('billing.plans')->with('error', $denial['message']);
            }
        } elseif ($company && ! $unlimitedPreview && ! $request->user()->is_super_admin) {
            if (! $company->hasInvoiceEntitlement()) {
                return redirect()->route('billing.plans')
                    ->with('error', 'Επιλέξτε πακέτο συνδρομής για να ανεβάσετε τιμολόγια.');
            }

            $remaining = $company->invoicesRemainingThisMonth();

            if (count($files) > $remaining) {
                if ($manualContract) {
                    return back()->with('error', 'Το λογιστικό γραφείο μπορεί να ανεβάσει ακόμη '.number_el($remaining)
                        .' παραστατικά αυτόν τον μήνα (όριο '.number_el($company->invoiceLimit()).').');
                }
                $plan = $company->currentPlan();

                return back()->with('error',
                    "Αυτόν τον μήνα μπορείτε να ανεβάσετε ακόμη {$remaining} τιμολόγιο/α. ".
                    "Το πακέτο {$plan->name} περιλαμβάνει {$plan->invoice_limit} τιμολόγια τον μήνα. ".
                    'Αναβαθμίστε το πακέτο σας για περισσότερα.'
                );
            }
        }

        $extractor = null;
        if (! $demo) {
            try {
                $extractor = app(ClaudeInvoiceExtractor::class);
            } catch (Exception) {
                return back()->with('error', 'Η υπηρεσία ανάλυσης δεν έχει ρυθμιστεί. Δεν αποθηκεύτηκε ούτε στάλθηκε το αρχείο σας.');
            }
        }

        $processedCount = 0;
        $errors = [];
        $lastInvoice = null;
        $usedLocalScanner = false;

        foreach ($files as $file) {
            $originalFilename = $file->getClientOriginalName();

            // Trial: take the slot before any storage/extraction; fails closed when expired/full.
            if ($trial && ! $trial->reserveSlot()) {
                $errors[] = $originalFilename.': '.($trial->denial()['message'] ?? 'Η δωρεάν δοκιμή δεν επιτρέπει άλλα τιμολόγια.');

                continue;
            }

            $reservedUsage = $manualContract ? $company->reserveManualInvoiceSlot() : null;
            if ($manualContract && $reservedUsage === null) {
                $errors[] = $originalFilename.': Συμπληρώθηκε το μηνιαίο όριο ή άλλαξε η χειροκίνητη συμφωνία του γραφείου.';

                continue;
            }

            $path = null;
            try {
                $path = $file->store('invoices', Invoice::FILE_DISK);
                if (! is_string($path) || $path === '') {
                    throw new RuntimeException('Invoice file could not be stored.');
                }
                if ($demo) {
                    if (DemoInvoiceSample::matches($file)) {
                        $extractedData = DemoInvoiceSample::fields();
                    } else {
                        $extractedData = app(LocalInvoiceScanner::class)->scan($path);
                        $usedLocalScanner = true;
                    }
                } else {
                    $extractedData = $extractor->extract($path, Invoice::FILE_DISK);
                }

                $invoice = DB::transaction(function () use ($extractedData, $path, $originalFilename, $request, $client, $company, $unlimitedPreview, $trial, $reservedUsage) {
                    $invoice = Invoice::create([
                        'user_id' => $request->user()->id,
                        'accounting_client_id' => $client?->id,
                        'invoice_number' => $extractedData['invoice_number'] ?? null,
                        'invoice_date' => $extractedData['invoice_date'] ?? null,
                        'issuer_name' => $extractedData['issuer']['name'],
                        'issuer_vat' => $extractedData['issuer']['vat_number'] ?? null,
                        'issuer_address' => $extractedData['issuer']['address'] ?? null,
                        'customer_name' => $extractedData['customer']['name'] ?? null,
                        'customer_vat' => $extractedData['customer']['vat_number'] ?? null,
                        'customer_address' => $extractedData['customer']['address'] ?? null,
                        'currency' => $extractedData['currency'] ?? null,
                        'subtotal' => $extractedData['totals']['subtotal'] ?? 0,
                        'vat_total' => $extractedData['totals']['vat_total'] ?? 0,
                        'grand_total' => $extractedData['totals']['grand_total'] ?? 0,
                        'file_path' => $path,
                        'original_filename' => $originalFilename,
                        'raw_response' => $extractedData['raw_response'] ?? null,
                    ]);

                    if (! empty($extractedData['line_items'])) {
                        foreach ($extractedData['line_items'] as $item) {
                            InvoiceLineItem::create([
                                'invoice_id' => $invoice->id,
                                'description' => $item['description'],
                                'quantity' => $item['quantity'] ?? 1,
                                'unit_price' => $item['unit_price'] ?? 0,
                                'vat_rate' => $item['vat_rate'] ?? null,
                                'line_total' => $item['line_total'] ?? 0,
                            ]);
                        }
                    }

                    if (! empty($extractedData['discounts'])) {
                        foreach ($extractedData['discounts'] as $discount) {
                            InvoiceDiscount::create([
                                'invoice_id' => $invoice->id,
                                'description' => $discount['description'],
                                'amount' => $discount['amount'] ?? 0,
                            ]);
                        }
                    }

                    if (! empty($extractedData['other_charges'])) {
                        foreach ($extractedData['other_charges'] as $charge) {
                            InvoiceOtherCharge::create([
                                'invoice_id' => $invoice->id,
                                'description' => $charge['description'],
                                'amount' => $charge['amount'] ?? 0,
                            ]);
                        }
                    }

                    if ($company && ! $unlimitedPreview && ! $request->user()->is_super_admin && ! $trial && ! $reservedUsage) {
                        $company->incrementInvoiceUsage();
                    }

                    return $invoice;
                });

                $lastInvoice = $invoice;
                $processedCount++;

                // Send WhatsApp notification for processed invoice
                try {
                    if (! $demo && $client === null) {
                        $request->user()->notify(new InvoiceProcessed($invoice));
                    }
                } catch (Throwable $e) {
                    Log::warning('WhatsApp notification failed for processed invoice', ['exception' => get_class($e), 'invoice_id' => $invoice->id]);
                }

                // A notification failure after commit must not remove the persisted original.
                if (! $demo && $company && ! $unlimitedPreview && ! $request->user()->is_super_admin && ! $trial && ! $manualContract) {
                    try {
                        $this->checkUsageWarning($request->user(), $company);
                    } catch (Throwable $e) {
                        Log::warning('Invoice usage notification failed', ['exception' => get_class($e)]);
                    }
                }

            } catch (Throwable $e) {
                $trial?->releaseSlot();
                if ($reservedUsage !== null) {
                    $company->releaseManualInvoiceSlot($reservedUsage);
                }
                if (is_string($path)) {
                    Storage::disk(Invoice::FILE_DISK)->delete($path);
                }
                $safe = $e instanceof \App\Exceptions\InvoiceExtractionException;
                $errors[] = $originalFilename.': '.($safe ? $e->getMessage() : 'Σφάλμα κατά την επεξεργασία. Δοκιμάστε ξανά.');

                // No exception message for unexpected errors: DB errors can carry invoice values.
                Log::error('Invoice processing failed', [
                    'exception' => get_class($e),
                    'error' => $safe ? $e->getMessage() : null,
                    'at' => basename($e->getFile()).':'.$e->getLine(),
                    'file' => $originalFilename,
                ]);

                // WhatsApp notification (live WaSenderAPI feature): only the safe user-facing text,
                // never the raw exception message (it can contain invoice values).
                try {
                    if (! $demo && $client === null) {
                        $request->user()->notify(new InvoiceFailed(
                            $originalFilename,
                            $safe ? $e->getMessage() : 'Σφάλμα κατά την επεξεργασία. Δοκιμάστε ξανά.'
                        ));
                    }
                } catch (Exception $notifyError) {
                    Log::warning('WhatsApp notification failed for processing error', ['exception' => get_class($notifyError)]);
                }
            }
        }

        if ($processedCount === 0) {
            return back()
                ->withInput()
                ->withErrors(['invoice_files' => 'Δεν ήταν δυνατή η επεξεργασία κανενός αρχείου. '.implode('; ', $errors)]);
        }

        $message = $processedCount === 1
            ? 'Το τιμολόγιο επεξεργάστηκε και αποθηκεύτηκε. Ελέγξτε τα στοιχεία πριν τα χρησιμοποιήσετε.'
            : "Επεξεργάστηκαν και αποθηκεύτηκαν {$processedCount} τιμολόγια. Ελέγξτε τα στοιχεία πριν τα χρησιμοποιήσετε.";

        if (! empty($errors)) {
            $message .= ' Ορισμένα αρχεία απέτυχαν: '.implode('; ', $errors);
        }

        if ($demo && ! $usedLocalScanner) {
            $message = 'Το συνθετικό δείγμα επεξεργάστηκε σε προσομοίωση. Δεν στάλθηκε αρχείο σε εξωτερική υπηρεσία.';
        } elseif ($usedLocalScanner) {
            $message .= ' Η ανάγνωση έγινε τοπικά, χωρίς εξωτερική υπηρεσία.';
        }

        if ($processedCount === 1 && $lastInvoice) {
            return redirect()->route('invoices.show', $lastInvoice)->with('success', $message);
        }

        return redirect()->route('invoices.index', $client ? ['client' => $client->id] : [])->with('success', $message);
    }

    protected function checkUsageWarning($user, $company): void
    {
        $plan = $company->currentPlan();
        if (! $plan || $plan->invoice_limit <= 0) {
            return;
        }

        $used = $company->invoicesUsedThisMonth();
        $limit = $plan->invoice_limit;
        $percentage = round(($used / $limit) * 100);

        if ($percentage === 80) {
            try {
                $user->notify(new UsageWarning($used, $limit, $percentage));
            } catch (Exception $e) {
                Log::warning('WhatsApp usage warning notification failed', ['error' => $e->getMessage(), 'company_id' => $company->id]);
            }
        }
    }

    public function show(Request $request, Invoice $invoice)
    {
        $invoice->load(['lineItems', 'discounts', 'otherCharges']);
        $built = is_file(public_path('build/manifest.json')) || is_file(public_path('hot'));

        $softone = $built ? app(SoftoneController::class)->state($request, $invoice) : null;

        $localScan = $built ? LocalInvoiceScanner::metadata($invoice->raw_response) : null;

        $orderConfirmation = $localScan['order_confirmation'] ?? LocalOrderConfirmation::read($localScan['text'] ?? '');
        $detailRows = $localScan && $orderConfirmation === null ? app(LocalInvoiceDetails::class)->forInvoice($invoice, $localScan) : [];
        $view = view($built ? 'workspace.review' : 'invoices.show', compact('invoice', 'softone', 'localScan', 'detailRows', 'orderConfirmation'));

        return $localScan ? response($view)->header('Cache-Control', 'private, no-store') : $view;
    }

    public function destroy(Request $request, Invoice $invoice)
    {
        // Global scope ensures invoice belongs to current company
        // Delete the file
        $invoice->deleteStoredFile();

        $invoice->delete();

        return redirect()
            ->route('invoices.index')
            ->with('success', 'Το τιμολόγιο και το αρχείο του διαγράφηκαν.');
    }

    /**
     * Stream the original file to an authenticated user of the owning company.
     * (Route-model binding applies the company global scope, so other companies get 404.)
     */
    public function file(Request $request, Invoice $invoice)
    {
        $disk = $invoice->fileDisk();

        abort_if($disk === null, 404);

        $name = $invoice->original_filename ?: basename($invoice->file_path);

        return Storage::disk($disk)->response($invoice->file_path, $name, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
