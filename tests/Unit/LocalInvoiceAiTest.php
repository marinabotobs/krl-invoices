<?php

namespace Tests\Unit;

use App\Services\LocalInvoiceAi;
use PHPUnit\Framework\TestCase;

class LocalInvoiceAiTest extends TestCase
{
    private function fixture(): array
    {
        return [
            "Example Host GmbH\nInvoice WEB-32 on 07/03/2026\nBuyer Store Ltd\nHosting plan €1,234.50\nBackup €3.50\nNet €1,238.00\nTax €0.00\nTotal €1,238.00\nReverse Charge",
            [
                'invoice_number' => 'WEB-32', 'invoice_date' => '2026-03-07', 'issuer_name' => 'Example Host GmbH',
                'customer_name' => 'Store Ltd', 'currency' => 'EUR', 'tax_treatment' => 'unknown',
                'totals' => ['subtotal' => 1238, 'vat_total' => 0, 'grand_total' => 1238],
                'lines' => [
                    ['description' => 'Hosting plan', 'line_total' => 1234.50],
                    ['description' => 'Backup', 'line_total' => 3.50],
                ],
            ],
        ];
    }

    public function test_grounded_overview_and_reverse_charge_remain_review_only(): void
    {
        [$source, $model] = $this->fixture();
        $result = LocalInvoiceAi::normalize($model, $source);

        $this->assertSame('WEB-32', $result['invoice_number']);
        $this->assertSame('2026-03-07', $result['invoice_date']);
        $this->assertSame('EUR', $result['currency']);
        $this->assertCount(2, $result['line_items']);
        $this->assertNull($result['line_items'][0]['quantity']);
        $this->assertNull($result['line_items'][0]['unit_price']);
        $this->assertTrue($result['amounts_agree']);
        $this->assertTrue($result['reverse_charge']);
        $this->assertFalse($result['complete']);
    }

    public function test_explicit_three_amount_columns_resolve_wrong_model_amount(): void
    {
        [$source, $model] = $this->fixture();
        $source = str_replace("Hosting plan €1,234.50", "Service  Total (excl. VAT)  Tax  Total\nHosting plan €1,234.50 €0.00 €1,234.50", $source);
        $model['lines'][0]['line_total'] = 3.50;
        $result = LocalInvoiceAi::normalize($model, $source);

        $this->assertSame(1234.5, $result['line_items'][0]['line_total']);
        $this->assertTrue($result['amounts_agree']);
    }

    public function test_a_complete_printed_overview_is_preferred_over_detail_rows(): void
    {
        [$source, $model] = $this->fixture();
        $source .= "\nService    Period    Total (excl. VAT)    Tax    Total\n"
            ."Hosting plan    03/2026    €1,234.50   €0.00   €1,234.50\n"
            ."Backup    03/2026    €3.50   €0.00   €3.50\n"
            ."Total    €1,238.00   €0.00   €1,238.00\n";
        $model['lines'] = [['description' => 'Hosting plan', 'line_total' => 3.50]];
        $result = LocalInvoiceAi::normalize($model, $source);

        $this->assertSame([1234.5, 3.5], array_column($result['line_items'], 'line_total'));
        $this->assertTrue($result['amounts_agree']);
        $this->assertFalse($result['complete']);
    }

    public function test_unseen_values_and_duplicate_totals_do_not_pass_reconciliation(): void
    {
        [$source, $model] = $this->fixture();
        $model['lines'][] = ['description' => 'Fake add-on', 'line_total' => 123.45];
        $model['lines'][] = ['description' => 'Backup', 'line_total' => 3.50];
        $model['totals']['grand_total'] = 999;
        $result = LocalInvoiceAi::normalize($model, str_replace(['1,234.50', '3.50', '1,238.00'], ['1.234,50', '3,50', '1.238,00'], $source));

        $this->assertSame(1, $result['unconfirmed']);
        $this->assertNull($result['totals']['grand_total']);
        $this->assertFalse($result['amounts_agree']);
        $this->assertFalse($result['complete']);
    }
}
