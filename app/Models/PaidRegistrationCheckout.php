<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaidRegistrationCheckout extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'stripe_livemode' => 'boolean',
        'unit_amount' => 'integer',
        'completed_at' => 'datetime',
        'expired_at' => 'datetime',
    ];
}
