<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        Notification::fake();
        $response = $this->post('/register', [
            'name' => 'Test User',
            'company_name' => 'Synthetic Trial',
            'vat_number' => '000000012',
            'company_address' => 'Fixture Street 1', 'activity' => 'Fixture services',
            'plan_id' => 'trial',
            'terms' => '1',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $this->assertSame('business', auth()->user()->company->workspace_type);
        $this->assertNotNull(auth()->user()->company->trialEntitlement);
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
