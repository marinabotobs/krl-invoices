<?php

namespace Tests\Unit;

use App\Services\LocalInvoiceScanner;
use PHPUnit\Framework\TestCase;

class LocalInvoiceScannerTest extends TestCase
{
    public function test_known_layout_extracts_amounts_and_ignores_remarks(): void
    {
        $invoice = LocalInvoiceScanner::parse(<<<'TEXT'
        TEST PROVIDER
        Α.Φ.Μ.:123456789
        Συναλλασσόμενος         Στοιχεία παραστατικού
        TEST CUSTOMER           Τιμολόγιο Παροχής Υπηρεσιών
                                Νούμερο       Ημερομηνία
                                TEST101       08/01/2026
        ΑΦΜ: 876543219
        Περιγραφή     Ποσότητα     Τιμή (€)   Έκπτωση (%)   ΦΠΑ (%)   Αξία (€)
        Υπηρεσία Α     2 Τεμ.       50,00      0             24        100,00
        Σελίδα 1 από 1
        Καθαρή Αξία: 100,00 €
        Αξία Εκπτώσεων: 0,00 €
        Αξία ΦΠΑ: 24,00 €
        Παρακράτηση/Επιβάρυνση: 0,00 €
        Παρατηρήσεις 999,00 EUR
        Πληρωτέο: 124,00 €
        TEXT);
        self::assertTrue($invoice['complete']);
        self::assertSame('TEST101', $invoice['invoice_number']);
        self::assertSame('2026-01-08', $invoice['invoice_date']);
        self::assertSame(124.0, $invoice['totals']['grand_total']);
        self::assertSame('Υπηρεσία Α', $invoice['line_items'][0]['description']);
        self::assertSame('876543219', $invoice['customer']['vat_number']);
    }

    public function test_unlabeled_text_stays_unverified_without_guessing(): void
    {
        $invoice = LocalInvoiceScanner::parse('Προσφορά: 124,00 €');
        self::assertFalse($invoice['complete']);
        self::assertNull($invoice['totals']['grand_total']);
        self::assertSame([], $invoice['line_items']);
    }
}
