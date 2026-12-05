<?php

namespace Tests\Unit;

use App\Services\PdfInvoiceBoundaries;
use PHPUnit\Framework\TestCase;

class PdfInvoiceBoundariesTest extends TestCase
{
    public function test_keeps_multipage_invoices_and_starts_a_new_invoice_at_its_first_page(): void
    {
        $inputs = [
            'Invoice Number: A-719 Page 1 of 1',
            'Αριθμός παραστατικού: Β-601 Σελίδα 1 από 3',
            'Σελίδα 2 από 3',
            'Αριθμός παραστατικού: Β-601 Σελίδα 3 από 3',
            'Invoice #900 Page 1/2',
            'Page 2/2',
        ];
        $result = PdfInvoiceBoundaries::propose(array_map(PdfInvoiceBoundaries::markers(...), $inputs));
        $this->assertSame([[1,1],[2,4],[5,6]], $result['ranges']);
        $this->assertSame([], $result['review']);
    }

    public function test_marks_continuation_conflicts_and_unreadable_boundaries_without_splitting_them(): void
    {
        $inputs = ['Invoice Number: A-1 Page 1 of 2', 'Invoice Number: B-2 Page 2 of 2', '', 'Invoice Number: C-3'];
        $result = PdfInvoiceBoundaries::propose(array_map(PdfInvoiceBoundaries::markers(...), $inputs));
        $this->assertSame([[1,3],[4,4]], $result['ranges']);
        $this->assertSame([2,3], $result['review']);
    }

    public function test_mixed_greek_packet_keeps_the_agreement_and_splits_distinct_invoice_headers(): void
    {
        $inputs = [
            "ΑΦΜ EL000000012\nΤιμολόγιο Παροχής Υπηρεσιών ΤΠΥS000078",
            "Τιμολόγιο Παροχής Υπηρεσιών\nΑ.Φ.Μ. : 000000024\nΣελίδα 1",
            "Ιδιωτικό Συμφωνητικό Παροχής Υπηρεσιών\nΣελίδα: 1/2",
            "Συνέχεια συμφωνητικού\nΣελίδα: 2/2",
            "ΤΙΜΟΛΟΓΙΟ ΠΑΡΟΧΗΣ ΥΠΗΡΕΣΙΩΝ\nΑριθμός ΤΠΥ 999",
            "Τιμολόγιο Παροχής Υπηρεσιών ΤΠΥ-E1-123\nΣελ.: 1/1",
        ];
        $result = PdfInvoiceBoundaries::propose(array_map(PdfInvoiceBoundaries::markers(...), $inputs));
        $this->assertSame([[1, 1], [2, 2], [3, 4], [5, 5], [6, 6]], $result['ranges']);
        $this->assertSame([], $result['review']);
    }

    public function test_manual_review_must_cover_all_pages_in_order(): void
    {
        $this->assertSame([[1,3],[4,4],[5,6]], PdfInvoiceBoundaries::parseRanges('1–3, 4, 5-6',6));
        foreach (['1-2, 4-6','1-3, 3-6','2-6','1-7','1-5','1, 2,','1,3,2-6'] as $bad) {
            $this->assertNull(PdfInvoiceBoundaries::parseRanges($bad,6));
        }
    }
}
