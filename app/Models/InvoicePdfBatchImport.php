<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class InvoicePdfBatchImport extends Model
{
    protected $fillable = ['batch_id','requested_by','invoice_id','part','known_invoice','state','reason','reservation_kind','reservation_id','working_path'];

    protected $casts = ['known_invoice'=>'boolean','part'=>'integer'];
}
