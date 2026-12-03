<?php

namespace Tests\Feature;

use App\Models\PaidRegistrationCheckout;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\StripeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Tests\TestCase;

class PaidRegistrationCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const CUSTOMER = 'cus_signup_fixture';
    private const CHECKOUT = 'cs_test_signup_fixture';
    private const PRICE = 'price_signup_fixture';
    private const URL = 'https://checkout.stripe.com/c/pay/cs_test_signup_fixture';

    private Plan $plan;
    private object $customers;
    private object $checkouts;
    private object $prices;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(\Database\Seeders\PlanSeeder::class);
        $this->plan = Plan::where('slug', 'starter')->firstOrFail();
        $this->plan->update(['stripe_price_id' => self::PRICE, 'price' => '29.00']);
        $this->customers = Mockery::mock();
        $this->checkouts = Mockery::mock();
        $this->prices = Mockery::mock();
        $client = Mockery::mock(StripeClient::class);
        $client->shouldReceive('getService')->with('prices')->andReturn($this->prices);
        $client->shouldReceive('getService')->with('checkout')->andReturn((object) ['sessions' => $this->checkouts]);
        $client->shouldReceive('getService')->with('customers')->andReturn($this->customers);
        $this->app->instance(StripeService::class, new class($client) extends StripeService
        {
            public function __construct(StripeClient $fake)
            {
                $this->client = $fake;
            }
        });
    }

    private function register(): string
    {
        $this->post('/register', [
            'name' => 'Synthetic Owner', 'email' => 'checkout-owner@example.test',
            'company_name' => 'Synthetic company', 'workspace_type' => 'accounting', 'company_address' => 'Fixture Street 1',
            'vat_number' => '000000012', 'activity' => 'Fixture business',
            'password' => 'Temporary-Test-Only!42', 'password_confirmation' => 'Temporary-Test-Only!42',
            'plan_id' => $this->plan->id, 'terms' => '1',
        ])->assertRedirect(route('register.checkout'))->assertSessionHas('registration.workspace_type', 'accounting');
        $this->assertGuest();
        $this->get('/register/checkout')->assertOk()->assertSee('Λογιστικό γραφείο');

        return session('registration.attempt_id');
    }

    private function price(array $overrides = []): object
    {
        return (object) ($overrides + [
            'id' => self::PRICE, 'currency' => 'eur', 'active' => true, 'type' => 'recurring',
            'unit_amount' => 2900, 'billing_scheme' => 'per_unit', 'livemode' => false,
            'recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
        ]);
    }

    private function checkout(string $attemptId, array $overrides = []): Session
    {
        $price = ['id' => self::PRICE, 'currency' => 'eur', 'unit_amount' => 2900];

        return Session::constructFrom($overrides + [
            'id' => self::CHECKOUT, 'customer' => self::CUSTOMER, 'currency' => 'eur', 'payment_status' => 'paid',
            'status' => 'complete', 'livemode' => false, 'mode' => 'subscription', 'url' => self::URL,
            'amount_subtotal' => 2900, 'amount_total' => 2900,
            'metadata' => ['registration_id' => $attemptId, 'plan_id' => (string) $this->plan->id],
            'line_items' => ['has_more' => false, 'data' => [['quantity' => 1, 'price' => $price]]],
            'subscription' => ['id' => 'sub_signup_fixture', 'customer' => self::CUSTOMER, 'status' => 'active',
                'items' => ['has_more' => false, 'data' => [['price' => $price, 'quantity' => 1, 'current_period_start' => 1796253200, 'current_period_end' => 1798931600]]]],
        ]);
    }

    private function expectStart(string $attemptId): void
    {
        $this->prices->shouldReceive('retrieve')->once()->with(self::PRICE)->andReturn($this->price());
        $this->customers->shouldReceive('create')->once()->with(
            Mockery::on(fn ($p) => $p['metadata']['registration_id'] === $attemptId),
            ['idempotency_key' => 'invoiceai-register-customer-'.$attemptId],
        )->andReturn((object) ['id' => self::CUSTOMER, 'livemode' => false]);
        $this->checkouts->shouldReceive('create')->once()->with(
            Mockery::on(fn ($p) => $p['customer'] === self::CUSTOMER && $p['mode'] === 'subscription'
                && $p['line_items'] === [['price' => self::PRICE, 'quantity' => 1]]
                && $p['adaptive_pricing']['enabled'] === false && $p['automatic_tax']['enabled'] === false
                && $p['allow_promotion_codes'] === false && str_contains($p['success_url'], '{CHECKOUT_SESSION_ID}')),
            ['idempotency_key' => 'invoiceai-register-checkout-'.$attemptId],
        )->andReturn($this->checkout($attemptId, ['status' => 'open', 'payment_status' => 'unpaid']));
        $this->post('/register/checkout')->assertRedirect(self::URL);
    }

    public function test_binds_checkout_validates_item_amount_and_completes_despite_metadata_failure(): void
    {
        $attemptId = $this->register();
        $original = session('registration');
        $this->expectStart($attemptId);
        $this->assertDatabaseHas('paid_registration_checkouts', ['id' => $attemptId, 'stripe_checkout_id' => self::CHECKOUT, 'unit_amount' => 2900]);

        // Wrong callback never reaches Stripe. A changed Stripe price is refused after the bound retrieval.
        $this->get('/register/success?session_id=cs_unrelated')->assertRedirect(route('register.checkout'));
        $this->checkouts->shouldReceive('retrieve')->twice()
            ->with(self::CHECKOUT, ['expand' => ['line_items', 'subscription']])
            ->andReturn(
                $this->checkout($attemptId, ['line_items' => ['has_more' => false, 'data' => [['quantity' => 1, 'price' => ['id' => self::PRICE, 'currency' => 'eur', 'unit_amount' => 2800]]]]]),
                $this->checkout($attemptId),
            );
        $this->get('/register/success?session_id='.self::CHECKOUT)->assertRedirect(route('register.checkout'));
        $this->assertDatabaseCount('subscriptions', 0);
        $this->customers->shouldReceive('update')->once()->with(self::CUSTOMER, Mockery::type('array'))->andThrow(\RuntimeException::class, 'provider unavailable');

        $this->get('/register/success?session_id='.self::CHECKOUT)->assertRedirect(route('dashboard'));
        $user = User::where('email', 'checkout-owner@example.test')->firstOrFail();
        $this->assertSame('accounting', $user->company->workspace_type);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('paid_registration_checkouts', ['id' => $attemptId, 'completed_user_id' => $user->id, 'email_fingerprint' => null]);

        // Simulate a retry from an earlier same-browser request that still has the pending session.
        auth()->logout();
        $this->withSession(['registration' => $original])->get('/register/success?session_id='.self::CHECKOUT)
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_disallowed_price_never_creates_any_provider_customer_or_link(): void
    {
        $this->register();
        $this->prices->shouldReceive('retrieve')->once()->with(self::PRICE)->andReturn($this->price(['currency' => 'usd']));
        $this->post('/register/checkout')->assertRedirect(route('register.checkout'))->assertSessionHas('error');
        $this->assertDatabaseCount('paid_registration_checkouts', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_resume_open_checkout_reuses_existing_session_and_expiry_allows_later_retry(): void
    {
        $attemptId = $this->register();
        $this->expectStart($attemptId);
        $this->prices->shouldReceive('retrieve')->once()->with(self::PRICE)->andReturn($this->price());
        $this->checkouts->shouldReceive('retrieve')->twice()->with(self::CHECKOUT)->andReturn(
            $this->checkout($attemptId, ['status' => 'open', 'payment_status' => 'unpaid']),
            $this->checkout($attemptId, ['status' => 'expired', 'payment_status' => 'unpaid']),
        );
        $this->post('/register/checkout')->assertRedirect(self::URL);
        $this->post('/register/checkout')->assertRedirect(route('register.checkout'))->assertSessionMissing('registration.attempt_id');
        $this->assertNull(PaidRegistrationCheckout::findOrFail($attemptId)->email_fingerprint);
        $this->assertNotNull(PaidRegistrationCheckout::findOrFail($attemptId)->expired_at);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_fresh_browser_never_inherits_a_paid_or_open_checkout_and_can_continue_after_verified_expiry(): void
    {
        $earlier = $this->register();
        $this->expectStart($earlier);
        PaidRegistrationCheckout::whereKey($earlier)->update(['created_at' => now()->subHours(25)]);
        $this->flushSession();
        $fresh = $this->register();
        $this->assertNotSame($earlier, $fresh);
        $this->checkouts->shouldReceive('retrieve')->twice()->with(self::CHECKOUT)->andReturn(
            $this->checkout($earlier),
            $this->checkout($earlier, ['status' => 'expired', 'payment_status' => 'unpaid']),
        );
        $this->post('/register/checkout')->assertRedirect(route('register.checkout'))->assertSessionHas('error');
        $this->assertNull(PaidRegistrationCheckout::findOrFail($earlier)->expired_at);

        $this->prices->shouldReceive('retrieve')->once()->with(self::PRICE)->andReturn($this->price(['active' => false]));
        $this->post('/register/checkout')->assertRedirect(route('register.checkout'))->assertSessionHas('error');
        $this->assertNotNull(PaidRegistrationCheckout::findOrFail($earlier)->expired_at);
        $this->assertNull(PaidRegistrationCheckout::findOrFail($earlier)->email_fingerprint);
        $this->assertGuest();
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_an_existing_user_never_gets_a_second_checkout_link(): void
    {
        $this->register();
        User::factory()->create(['email' => 'checkout-owner@example.test']);
        $this->post('/register/checkout')->assertRedirect(route('register.checkout'))->assertSessionHas('error');
        $this->assertDatabaseCount('paid_registration_checkouts', 0);
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_legacy_checkout_without_binding_fails_closed(): void
    {
        $this->withSession(['registration' => ['stripe_customer_id' => self::CUSTOMER, 'plan_id' => $this->plan->id]]);
        $this->get('/register/success?session_id='.self::CHECKOUT)->assertRedirect(route('register.checkout'))->assertSessionHas('error');
        $this->post('/register/checkout')->assertRedirect(route('register.checkout'))->assertSessionHas('error');
        $this->assertDatabaseCount('subscriptions', 0);
    }

    public function test_local_completion_rollback_retains_binding_for_retry(): void
    {
        $attemptId = $this->register();
        $this->expectStart($attemptId);
        $this->checkouts->shouldReceive('retrieve')->once()->with(self::CHECKOUT, ['expand' => ['line_items', 'subscription']])
            ->andReturn($this->checkout($attemptId));
        Subscription::creating(fn () => throw new \RuntimeException('Fixture failure'));

        $this->get('/register/success?session_id='.self::CHECKOUT)->assertRedirect(route('register.checkout'));
        $this->assertGuest();
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('subscriptions', 0);
        $this->assertDatabaseHas('paid_registration_checkouts', ['id' => $attemptId, 'stripe_checkout_id' => self::CHECKOUT, 'completed_at' => null]);
    }
}
