<?php
// app/Models/CustomerLedger.php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

class CustomerLedger extends Model
{
    use BelongsToBranch;
    protected $guarded = [];


    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
