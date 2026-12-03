<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WorkspaceRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Workspace Test',
            'company_name' => 'Synthetic Workspace', 'vat_number' => '000000012',
            'company_address' => 'Fixture Street 1', 'activity' => 'Fixture services',
            'email' => 'workspace-test@example.test',
            'password' => 'Local-Synthetic-Test!9',
            'password_confirmation' => 'Local-Synthetic-Test!9',
            'plan_id' => 'trial',
            'terms' => '1',
        ];
    }

    public function test_registration_presents_both_account_types_in_greek_and_english(): void
    {
        $this->mock(StripeService::class);
        $this->get('/register')->assertOk()->assertSee('Τύπος λογαριασμού')
            ->assertSee('Λογιστικό γραφείο')->assertSee('Επιχείρηση');
        $this->get('/en')->assertOk();
        $this->get('/register')->assertOk()->assertSee('Account type')
            ->assertSee('Accounting firm')->assertSee('Business');
    }

    public function test_trial_creates_an_accounting_workspace(): void
    {
        Notification::fake();
        $this->mock(StripeService::class);
        $this->post('/register', $this->form(['workspace_type' => 'accounting']))
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $owner = User::where('email', 'workspace-test@example.test')->firstOrFail();
        $this->assertSame('accounting', $owner->company->workspace_type);
        $this->assertNotNull($owner->company->trialEntitlement);
    }

    public function test_unsupported_type_is_rejected_and_omission_defaults_to_business(): void
    {
        Notification::fake();
        $this->mock(StripeService::class);

        $this->from('/register')->post('/register', $this->form(['workspace_type' => 'super_admin']))
            ->assertRedirect('/register')->assertSessionHasErrors('workspace_type');
        $this->assertDatabaseCount('companies', 0);
        $this->post('/register', $this->form())->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('companies', ['email' => 'workspace-test@example.test', 'workspace_type' => 'business']);
    }

    public function test_paid_type_survives_until_checkout(): void
    {
        $this->mock(StripeService::class);
        $this->seed(\Database\Seeders\PlanSeeder::class);
        $plan = Plan::where('slug', 'starter')->firstOrFail();

        $this->post('/register', $this->form(['workspace_type' => 'accounting', 'plan_id' => $plan->id]))
            ->assertRedirect(route('register.checkout'))
            ->assertSessionHas('registration.workspace_type', 'accounting');
        $this->assertGuest();
        $this->assertDatabaseCount('companies', 0);
        $this->get('/register/checkout')->assertOk()->assertSee('Λογιστικό γραφείο');
    }
}
