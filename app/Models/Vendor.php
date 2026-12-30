<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Vendor extends Model
{
    use HasFactory, BelongsToBranch;

    protected $fillable = ['branch_id', 'name', 'email', 'phone', 'address','opening_balance'];

      public function ledger()
    {
        return $this->hasOne(VendorLedger::class);
    }
}
