<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\SoftoneTransmission;
use App\Services\InvoiceListStatus;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class InvoiceListStatusTest extends TestCase
{
    private function fixture(bool $hasLine, string $total = '124.00'): Invoice
    {
        $invoice = new Invoice(['grand_total' => $total, 'vat_total' => '24.00', 'currency' => 'EUR']);
        $invoice->setRelation('lineItems', new Collection($hasLine ? [(object) ['line_total' => 100]] : []));
        $invoice->setRelation('discounts', new Collection);
        $invoice->setRelation('otherCharges', new Collection);

        return $invoice;
    }

    public function test_upload_analysis_and_reconciliation_are_distinct(): void
    {
        $this->assertSame('uploaded', InvoiceListStatus::forInvoice($this->fixture(false), null)['state']);
        $this->assertNull(InvoiceListStatus::forInvoice($this->fixture(false), null)['amount']);
        $this->assertSame('analyzed', InvoiceListStatus::forInvoice($this->fixture(true), null)['state']);
        $this->assertSame('review', InvoiceListStatus::forInvoice($this->fixture(true, '123.00'), null)['state']);
    }

    public function test_softone_simulation_and_uncertainty_are_not_marked_sent(): void
    {
        $invoice = $this->fixture(true);
        foreach ([
            ['sent', true, 'simulation'],
            ['unknown', true, 'simulation-pending'],
            ['sent', false, 'sent'],
            ['sending', false, 'erp-pending'],
        ] as [$state, $simulated, $expected]) {
            $transfer = new SoftoneTransmission(['status' => $state, 'simulated' => $simulated]);
            $this->assertSame($expected, InvoiceListStatus::forInvoice($invoice, $transfer)['erp']);
        }
    }
}
