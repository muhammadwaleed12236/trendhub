<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $table = 'stock_movements';

    use HasFactory, BelongsToBranch;

    protected $guarded = [];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
