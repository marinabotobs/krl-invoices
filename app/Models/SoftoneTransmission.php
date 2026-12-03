<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SoftoneTransmission extends Model
{
    protected $fillable = ['company_id', 'invoice_id', 'user_id', 'fingerprint', 'status', 'simulated', 'remote_id'];

    protected $casts = ['simulated' => 'boolean'];
}
