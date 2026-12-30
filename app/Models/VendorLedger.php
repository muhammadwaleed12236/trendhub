<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VendorLedger extends Model
{
    use HasFactory;
    use SoftDeletes;
    use BelongsToBranch;

    protected $guarded = [];

    public function vendor()
    {
        return $this->belongsTo(Vendor::class,'vendor_id');
    }
}
