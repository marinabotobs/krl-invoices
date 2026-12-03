<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MydataIncomingPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_incoming_demo_is_scoped_and_loads_only_synthetic_examples(): void
    {
        $url = route('accounting.mydata.preview');
        $office = Company::create(['name' => 'Fixture Office', 'email' => 'fixture@example.test', 'workspace_type' => 'accounting']);
        $user = User::factory()->create(['company_id' => $office->id, 'role' => 'owner']);
        Http::fake();
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($user)->get($url.'?sample=1')->assertNotFound();
        config(['softone.demo_company_id' => $office->id]);
        $this->get($url)->assertOk()->assertDontSee('DEMO Α-17');
        $this->get($url.'?sample=1')->assertOk()->assertHeader('cache-control', 'no-store, private')
            ->assertSee('Προσομοίωση με συνθετικά δεδομένα')
            ->assertSee('DEMO Α-17')
            ->assertSee('DEMO Β-42')
            ->assertSee('Γραμμή 02');
        $this->assertDatabaseCount('invoices', 0);
        Http::assertNothingSent();
    }
}
