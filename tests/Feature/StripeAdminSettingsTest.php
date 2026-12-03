<?php

namespace Tests\Feature;

use App\Models\StripeSettings;
use App\Models\User;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripeAdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_super_admin' => true])->save();

        return $user;
    }

    public function test_stripe_admin_is_private_and_get_does_not_contact_stripe(): void
    {
        Http::preventStrayRequests();
        $this->mock(StripeService::class)->shouldNotReceive('testConnection');
        $this->get('/admin/stripe/setup')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/admin/stripe/setup')->assertForbidden();
        $this->post('/admin/stripe/save-credentials')->assertForbidden();
        StripeSettings::getInstance()->update([
            'stripe_publishable_key' => 'pk_test_fixture_public',
            'stripe_secret_key' => 'sk_test_fixture_private',
            'stripe_webhook_secret' => 'whsec_fixture_private',
        ]);
        $this->actingAs($this->admin())->get('/admin/stripe/setup')->assertOk()
            ->assertHeader('cache-control', 'no-store, private')
            ->assertSee('data-invoiceai-stripe-settings', false)
            ->assertDontSee('pk_test_fixture_public')
            ->assertDontSee('sk_test_fixture_private')
            ->assertDontSee('whsec_fixture_private');
    }

    public function test_validation_does_not_flash_keys_or_allow_mixed_modes(): void
    {
        $this->actingAs($this->admin())->from('/admin/stripe/setup')
            ->post('/admin/stripe/save-credentials', [
                'stripe_publishable_key' => 'pk_live_fixture_public',
                'stripe_secret_key' => 'sk_test_fixture_private',
                'stripe_webhook_secret' => 'whsec_fixture_private',
            ])->assertRedirect('/admin/stripe/setup')->assertSessionHasErrors('stripe_secret_key');
        foreach (['stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret'] as $field) {
            $this->assertNull(session()->getOldInput($field));
        }
        $this->assertNull(StripeSettings::getInstance()->stripe_secret_key);
    }

    public function test_save_without_network_then_explicit_mocked_read_only_test_and_keep_webhook(): void
    {
        $this->mock(StripeService::class)->shouldReceive('testConnection')->once()
            ->andReturn(['success' => true, 'account_id' => 'acct_fixture', 'business_name' => 'Fixture']);
        $this->actingAs($this->admin())->from('/admin/stripe/setup')->post('/admin/stripe/save-credentials', [
            'stripe_publishable_key' => 'pk_test_fixture_public',
            'stripe_secret_key' => 'rk_test_fixture_private',
            'stripe_webhook_secret' => 'whsec_fixture_private',
        ])->assertSessionHas('success');
        $saved = StripeSettings::getInstance();
        $this->assertFalse($saved->isConfigured());
        $this->assertSame('test', $saved->livemode);
        $this->assertSame('rk_test_fixture_private', $saved->stripe_secret_key);
        $this->assertNotSame('rk_test_fixture_private', $saved->getRawOriginal('stripe_secret_key'));
        $this->assertNotSame('whsec_fixture_private', $saved->getRawOriginal('stripe_webhook_secret'));

        $this->post('/admin/stripe/test')->assertSessionHas('success');
        $this->post('/admin/stripe/save-credentials', [])->assertSessionHas('success');
        $this->assertTrue($saved->refresh()->isConfigured());
        $this->assertSame('whsec_fixture_private', $saved->stripe_webhook_secret);
        $this->assertSame('acct_fixture', $saved->account_details['account_id']);
    }
}
