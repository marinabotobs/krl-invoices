<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AccountingClientMydataConnection extends Model
{
    protected $fillable = ['accounting_client_id', 'environment', 'recipient_vat', 'username', 'subscription_key'];

    protected $hidden = ['username', 'subscription_key'];

    protected $casts = ['username' => 'encrypted', 'subscription_key' => 'encrypted'];
}
