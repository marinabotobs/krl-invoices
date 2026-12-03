<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\ClaudeInvoiceExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InvoiceUsageAtomicityTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_usage_increment_rolls_back_document_on_web_and_api(): void
    {
        $this->seed(\Database\Seeders\PlanSeeder::class);
        Storage::fake('local');
        Notification::fake();
        $owner = User::factory()->create(['role' => 'owner', 'company_id' => Company::create([
            'name' => 'Fixture Paid Company', 'is_active' => true,
        ])->id]);
        Subscription::create([
            'company_id' => $owner->company_id, 'plan_id' => Plan::firstOrFail()->id, 'status' => 'active',
            'current_period_start' => now()->subDay(), 'current_period_end' => now()->addMonth(),
        ]);
        $this->mock(ClaudeInvoiceExtractor::class)->shouldReceive('extract')->twice()
            ->andReturn(['issuer' => ['name' => 'Fixture'], 'totals' => ['grand_total' => 60]]);
        DB::unprepared("CREATE TRIGGER reject_test_usage BEFORE UPDATE ON invoice_usage BEGIN SELECT RAISE(ABORT, 'fixture usage error'); END");
        $this->actingAs($owner)->post('/invoices', ['invoice_files' => [UploadedFile::fake()->create('fixture.pdf', 5, 'application/pdf')]])
            ->assertSessionHasErrors('invoice_files');
        Sanctum::actingAs($owner);
        $this->postJson('/api/invoices', ['file' => UploadedFile::fake()->create('fixture.pdf', 5, 'application/pdf')])->assertStatus(422);
        $this->assertDatabaseCount('invoices', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('invoices'));
    }
}
