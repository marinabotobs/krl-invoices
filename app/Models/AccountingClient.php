<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountingClient extends Model
{
    protected $fillable = ['name', 'vat_number'];

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
