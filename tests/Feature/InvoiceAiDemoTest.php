<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceAiDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_is_open_localized_and_clearly_synthetic(): void
    {
        $this->get('/demo')->assertOk()->assertSee('lang="el"', false)
            ->assertSee('Διαδραστικό δείγμα τιμολογίου')
            ->assertSee('δεν αποστέλλεται κανένα αρχείο')
            ->assertSee('content="noindex"', false);

        $this->get('/en/demo')->assertOk()->assertSee('lang="en"', false)
            ->assertSee('This sample is synthetic, and no files are sent.');
    }

    public function test_real_workspace_still_requires_login(): void
    {
        foreach (['/dashboard', '/invoices/create', '/invoices/782'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }
}
