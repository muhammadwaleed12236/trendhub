<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExpenseVoucher extends Model
{
    use HasFactory, BelongsToBranch;

    protected $guarded = [];

    public static function generateInvoiceNo()
    {
        $last = self::latest('id')->first();
        $nextId = $last ? $last->id + 1 : 1;
        return 'EVID-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);
    }
}
