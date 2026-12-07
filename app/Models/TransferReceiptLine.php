<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferReceiptLine extends Model
{
    protected $guarded = ['id'];

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(TransferReceipt::class, 'transfer_receipt_id');
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rack::class);
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }
}
