<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class InvoicePdfBatch extends Model
{
    use HasUuids;

    protected $fillable = ['company_id', 'accounting_client_id', 'state', 'pages', 'processed_pages', 'ranges', 'review_pages'];

    protected $casts = ['pages' => 'integer', 'processed_pages' => 'integer', 'ranges' => 'array', 'review_pages' => 'array'];

    public function directory(): string
    {
        return 'invoice-pdf-batches/'.$this->id;
    }
}
