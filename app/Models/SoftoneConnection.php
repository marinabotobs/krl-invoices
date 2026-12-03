<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SoftoneConnection extends Model
{
    protected $fillable = ['company_id', 'options', 'credentials', 'enabled', 'verified_endpoint', 'revision'];

    protected $hidden = ['credentials', 'verified_endpoint'];

    protected $casts = ['options' => 'array', 'credentials' => 'encrypted:array', 'enabled' => 'boolean'];
}
