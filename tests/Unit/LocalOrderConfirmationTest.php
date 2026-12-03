<?php

namespace Tests\Unit;

use App\Services\LocalOrderConfirmation;
use PHPUnit\Framework\TestCase;

class LocalOrderConfirmationTest extends TestCase
{
    public function test_distinguishes_printed_total_discount_and_payment(): void
    {
        $text = "Visa: ****0000    \u{200e}176.29\nDiscount    \u{200e}44.00\nDiscount    -44.00\nTotal in EUR (incl. VAT)    220.29\nThis order confirmation is not a tax invoice.";
        $this->assertSame(['gross' => 22029, 'discount' => 4400, 'paid' => 17629, 'reconciled' => true], LocalOrderConfirmation::read($text));
        $this->assertNull(LocalOrderConfirmation::read(str_replace('This order confirmation is not a tax invoice.', 'Invoice', $text)));
        $this->assertNull(LocalOrderConfirmation::read(str_replace('EUR', 'USD', $text))['paid']);
        $this->assertFalse(LocalOrderConfirmation::read(str_replace('176.29', '160.00', $text))['reconciled']);
    }
}
