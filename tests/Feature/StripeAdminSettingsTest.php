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
    public function test_rotating_an_api_key_never_silently_clears_the_webhook_secret(): void
    {
        $settings = StripeSettings::getInstance();
        $settings->update([
            'stripe_publishable_key' => 'pk_test_old_public',
            'stripe_secret_key' => 'sk_test_old_private',
            'stripe_webhook_secret' => 'whsec_old_fixture',
            'is_connected' => true,
            'livemode' => 'test',
        ]);
        $this->actingAs($this->admin())->from('/admin/stripe/setup');
        $rotated = ['stripe_secret_key' => 'sk_test_new_private'];

        $this->post('/admin/stripe/save-credentials', $rotated)
            ->assertSessionHasErrors('stripe_webhook_action');
        $settings->refresh();
        $this->assertSame('sk_test_old_private', $settings->stripe_secret_key);
        $this->assertSame('whsec_old_fixture', $settings->stripe_webhook_secret);
        $this->assertTrue($settings->isConfigured());

        $this->post('/admin/stripe/save-credentials', $rotated + ['stripe_webhook_action' => 'keep'])
            ->assertSessionHas('success');
        $settings->refresh();
        $this->assertSame('sk_test_new_private', $settings->stripe_secret_key);
        $this->assertSame('whsec_old_fixture', $settings->stripe_webhook_secret);
        $this->assertFalse($settings->isConfigured());
    }

    public function test_a_change_of_mode_requires_a_replacement_webhook_secret(): void
    {
        $settings = StripeSettings::getInstance();
        $settings->update([
            'stripe_publishable_key' => 'pk_test_old_public',
            'stripe_secret_key' => 'sk_test_old_private',
            'stripe_webhook_secret' => 'whsec_old_fixture',
            'is_connected' => true,
            'livemode' => 'test',
        ]);
        $this->actingAs($this->admin())->from('/admin/stripe/setup');
        $next = ['stripe_publishable_key' => 'pk_live_fixture_public', 'stripe_secret_key' => 'sk_live_fixture_private'];

        $this->post('/admin/stripe/save-credentials', $next + ['stripe_webhook_action' => 'keep'])
            ->assertSessionHasErrors('stripe_webhook_action');
        $this->post('/admin/stripe/save-credentials', $next + ['stripe_webhook_action' => 'replace'])
            ->assertSessionHasErrors('stripe_webhook_secret');
        $this->post('/admin/stripe/save-credentials', $next + ['stripe_webhook_action' => 'replace', 'stripe_webhook_secret' => 'whsec_old_fixture'])
            ->assertSessionHasErrors('stripe_webhook_action');
        $this->assertSame('whsec_old_fixture', $settings->refresh()->stripe_webhook_secret);
        $this->assertTrue($settings->isConfigured());

        $this->post('/admin/stripe/save-credentials', $next + ['stripe_webhook_action' => 'replace', 'stripe_webhook_secret' => 'whsec_new_fixture'])
            ->assertSessionHas('success');
        $this->assertSame('live', $settings->refresh()->livemode);
        $this->assertSame('whsec_new_fixture', $settings->stripe_webhook_secret);
        $this->assertFalse($settings->isConfigured());
    }
}
