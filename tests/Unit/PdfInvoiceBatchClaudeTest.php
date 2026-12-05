<?php

namespace Tests\Unit;

use App\Services\{PdfInvoiceBatchClaude,PdfInvoiceBatchHaikuProposal};
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PdfInvoiceBatchClaudeTest extends TestCase
{
    public function test_keeps_the_invoice_series_and_checks_totals_before_accepting_haiku(): void
    {
        $invoice = ['invoice_number'=>'ΤΠΥ 367','totals'=>['subtotal'=>700,'vat_total'=>168,'grand_total'=>868]];
        $this->assertTrue(PdfInvoiceBatchClaude::verified($invoice,'ΤΠΥ367'));
        $this->assertFalse(PdfInvoiceBatchClaude::verified($invoice,null));
        $this->assertFalse(PdfInvoiceBatchClaude::verified(array_replace($invoice,['invoice_number'=>'367']),'ΤΠΥ367'));
        $invoice['totals']['grand_total']=728;
        $this->assertFalse(PdfInvoiceBatchClaude::verified($invoice,'ΤΠΥ367'));
    }

    public function test_proposal_partitions_without_forwarding_extracted_fields(): void
    {
        $this->assertSame([[1,1,'invoice'],[2,3,'agreement']],PdfInvoiceBatchHaikuProposal::validate([
            ['start'=>1,'end'=>1,'kind'=>'invoice','unexpected'=>'ignored'],
            ['start'=>2,'end'=>3,'kind'=>'agreement'],
        ],3));
        $this->expectException(RuntimeException::class);
        PdfInvoiceBatchHaikuProposal::validate([['start'=>1,'end'=>1,'kind'=>'invoice'],['start'=>1,'end'=>3,'kind'=>'other']],3);
    }
}
