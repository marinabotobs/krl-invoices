<?php
namespace Tests\Feature;

use App\Mail\WelcomeCompanyOwner;
use App\Models\{Company,Plan,User};
use App\Notifications\Auth\{ResetPasswordNotification,VerifyEmailNotification};
use Tests\TestCase;

class TransactionalMailQueueTest extends TestCase
{
    public function test_auth_and_owner_welcome_use_the_dedicated_mail_queue(): void
    {
        $this->assertSame(['mail' => 'invoiceai-mail'], (new ResetPasswordNotification('fixture'))->viaQueues());
        $this->assertSame(['mail' => 'invoiceai-mail'], (new VerifyEmailNotification)->viaQueues());
        $user = new User(['name' => 'QA', 'email' => 'owner@example.test']);
        $welcome = new WelcomeCompanyOwner($user, new Company(['name' => 'QA']), new Plan(['name' => 'Trial', 'invoice_limit' => 100]), '2026-12-19');
        $this->assertSame('invoiceai-mail', $welcome->queue);
        $html = $welcome->render();
        $this->assertStringContainsString(route('password.request'), $html);
        $this->assertStringNotContainsString('αλλάξτε τον κωδικό πρόσβασής σας μετά την πρώτη σύνδεση', $html);
        $this->assertFalse(property_exists($welcome, 'password'));
    }
}
