<?php

namespace Tests\Unit;

use App\Services\LocalInvoiceDetails;
use PHPUnit\Framework\TestCase;

class LocalInvoiceDetailsTest extends TestCase
{
    private function source(): string
    {
        $header = 'Pos Product     Unit     Quantity     Unit Price     Total (excl. VAT)     Tax     Total';

        return "Summary\nServer € 23.50\f".$header."\n"
            ."1 Storage     Hours     2     € 1.2350     € 2.47     € 0.00     € 2.47\n"
            ."Subtotal € 2.47\f".$header."\n"
            ."2 Services     Months     1     € 21.0300     € 21.03     € 0.00A7     € 21.03\n";
    }

    public function test_returns_reconciled_multi_page_detail_without_counting_summary(): void
    {
        $rows = LocalInvoiceDetails::parse($this->source(), 23.50);

        $this->assertSame([2, 3], array_column($rows, 'page'));
        $this->assertSame([2.0, 1.0], array_column($rows, 'quantity'));
        $this->assertSame([1.235, 21.03], array_column($rows, 'price'));
        $this->assertEqualsWithDelta(23.50, array_sum(array_column($rows, 'total')), 0.00001);
    }

    public function test_rejects_mismatched_total_or_missing_position(): void
    {
        $this->assertSame([], LocalInvoiceDetails::parse($this->source(), 23.51));
        $this->assertSame([], LocalInvoiceDetails::parse(str_replace('2 Services', '3 Services', $this->source()), 23.50));
        $this->assertSame([], LocalInvoiceDetails::parse(str_replace('0.00A7', '0.01A7', $this->source()), 23.50));
    }
}
