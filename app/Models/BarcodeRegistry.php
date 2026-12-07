<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BarcodeRegistry extends Model
{
    protected $table = 'barcode_registry';

    protected $primaryKey = 'barcode';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
