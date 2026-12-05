<?php

namespace App\Mail;

use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeCompanyOwner extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public User $user;
    public Company $company;
    public Plan $plan;
    public string $gracePeriodEnd;

    /**
     * Create a new message instance.
     */
    public function __construct(
        User $user,
        Company $company,
        Plan $plan,
        string $gracePeriodEnd
    ) {
        $this->user = $user;
        $this->company = $company;
        $this->plan = $plan;
        $this->gracePeriodEnd = $gracePeriodEnd;
        $this->onQueue('invoiceai-mail');
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Καλώς ορίσατε στο InvoiceAI – Ο λογαριασμός σας είναι έτοιμος',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.welcome-company-owner',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
