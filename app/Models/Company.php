<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'email',
        'phone',
        'address',
        'vat_number',
        'activity_code',
        'activity',
        'settings',
        'is_active',
        'workspace_type',
    ];

    public function isAccountingOffice(): bool
    {
        return $this->workspace_type === 'accounting';
    }

    public function accountingClients(): HasMany
    {
        return $this->hasMany(AccountingClient::class);
    }

    protected $casts = [
        'settings' => 'array',
        'is_active' => 'boolean',
        'accounting_client_limit_override' => 'integer',
        'accounting_invoice_limit_override' => 'integer',
    ];

    /**
     * The company-specific limit takes precedence, including an explicit zero.
     * Without an override, only the active plan applies; null means no client cap is configured.
     */
    public function accountingClientLimit(): ?int
    {
        if (! $this->isAccountingOffice()) {
            return null;
        }

        return $this->accounting_client_limit_override
            ?? ($this->hasActiveSubscription() ? $this->currentPlan()?->accounting_client_limit : null);
    }

    /**
     * A super-admin-configured manual invoice allowance, separate from Stripe and subscriptions.
     */
    public function hasManualInvoiceContract(): bool
    {
        return $this->isAccountingOffice() && $this->is_active
            && $this->accounting_invoice_limit_override !== null && $this->accounting_invoice_limit_override > 0;
    }

    public function hasInvoiceEntitlement(): bool
    {
        return $this->hasManualInvoiceContract() || $this->hasActiveSubscription();
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($company) {
            if (empty($company->slug)) {
                $company->slug = Str::slug($company->name);

                // Ensure uniqueness
                $count = static::where('slug', 'like', $company->slug.'%')->count();
                if ($count > 0) {
                    $company->slug = $company->slug.'-'.($count + 1);
                }
            }
        });
    }

    /**
     * Get the users for the company.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * Get the invoices for the company.
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get the owner of the company.
     */
    public function owner()
    {
        return $this->users()->where('role', 'owner')->first();
    }

    /**
     * Get the active subscription for the company.
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->latest();
    }

    /**
     * Get all subscriptions for the company.
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Local free trial granted at self-service registration (none for other companies).
     */
    public function trialEntitlement(): HasOne
    {
        return $this->hasOne(TrialEntitlement::class);
    }

    /**
     * The trial that governs uploads when there is no manual contract or active
     * paid subscription. It may be expired
     * or used up; callers must check denial()/reserveSlot().
     */
    public function governingTrial(): ?TrialEntitlement
    {
        if ($this->hasInvoiceEntitlement()) {
            return null;
        }

        return $this->trialEntitlement;
    }

    /**
     * The governing trial (no paid subscription) is neither expired nor used up.
     */
    public function hasActiveTrial(): bool
    {
        $trial = $this->governingTrial();

        return $trial !== null && $trial->isActive();
    }

    /**
     * Get invoice usage records for the company.
     */
    public function invoiceUsages(): HasMany
    {
        return $this->hasMany(InvoiceUsage::class);
    }

    /**
     * Check if the company has an active subscription.
     */
    public function hasActiveSubscription(): bool
    {
        $subscription = $this->subscription;

        return $subscription && $subscription->isActive();
    }

    /**
     * Get the current plan for the company.
     */
    public function currentPlan(): ?Plan
    {
        $subscription = $this->subscription;

        return $subscription ? $subscription->plan : null;
    }

    /**
     * Get the Stripe customer ID for the company.
     */
    public function stripeCustomerId(): ?string
    {
        $subscription = $this->subscription;

        return $subscription ? $subscription->stripe_customer_id : null;
    }

    /**
     * Get the number of invoices used this month.
     */
    public function invoicesUsedThisMonth(): int
    {
        $usage = InvoiceUsage::getCurrentMonthUsage($this->id);

        return $usage->count;
    }

    /**
     * Reserve a manual-contract upload before reading the file. The locked company
     * serializes quota updates and settings edits; the conditional increment also
     * accounts for uploads that have started but not yet finished.
     */
    public function reserveManualInvoiceSlot(): ?InvoiceUsage
    {
        return DB::transaction(function () {
            $lockedCompany = self::query()->lockForUpdate()->findOrFail($this->id);
            if (! $lockedCompany->hasManualInvoiceContract()) {
                return null;
            }

            $usage = InvoiceUsage::getCurrentMonthUsage($lockedCompany->id);
            $reserved = InvoiceUsage::query()->whereKey($usage->id)
                ->where('count', '<', $lockedCompany->invoiceLimit())->increment('count');

            return $reserved === 1 ? $usage : null;
        }, 3);
    }

    /**
     * Use the reserved row, not the current month, if a read fails across midnight.
     */
    public function releaseManualInvoiceSlot(InvoiceUsage $usage): void
    {
        $this->invoiceUsages()->whereKey($usage->id)->where('count', '>', 0)->decrement('count');
    }

    /**
     * Get the invoice limit for the current month.
     */
    public function invoiceLimit(): int
    {
        if ($this->hasManualInvoiceContract()) {
            return $this->accounting_invoice_limit_override;
        }

        $plan = $this->currentPlan();

        return $plan ? $plan->invoice_limit : 0;
    }

    /**
     * Get the number of invoices remaining this month.
     */
    public function invoicesRemainingThisMonth(): int
    {
        return max(0, $this->invoiceLimit() - $this->invoicesUsedThisMonth());
    }

    /**
     * Get the usage percentage for this month.
     */
    public function usagePercentage(): float
    {
        $limit = $this->invoiceLimit();
        if ($limit === 0) {
            return 100;
        }

        return min(100, ($this->invoicesUsedThisMonth() / $limit) * 100);
    }

    /**
     * Check if the company can create more invoices this month.
     */
    public function canCreateInvoice(): bool
    {
        if (! $this->hasInvoiceEntitlement()) {
            return false;
        }

        return $this->invoicesRemainingThisMonth() > 0;
    }

    /**
     * Increment the invoice usage for the current month.
     */
    public function incrementInvoiceUsage(int $amount = 1): void
    {
        $usage = InvoiceUsage::getCurrentMonthUsage($this->id);
        $usage->incrementCount($amount);
    }

    /**
     * Check if usage is at or above the warning threshold (80%).
     */
    public function isNearingLimit(): bool
    {
        return $this->usagePercentage() >= 80;
    }

    /**
     * Check if the company is at the usage limit.
     */
    public function isAtLimit(): bool
    {
        return $this->invoicesRemainingThisMonth() === 0;
    }
}
