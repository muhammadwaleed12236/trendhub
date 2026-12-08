<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleExchange extends Model
{
    use HasFactory;

    protected $table = 'sale_exchanges';

    protected $fillable = [
        'uuid',
        'is_synced',
        'exchange_no',
        'exchange_date',
        'exchange_type',
        'original_sale_id',
        'sale_return_id',
        'replacement_sale_id',
        'customer_id',
        'warehouse_id',
        'return_total',
        'replacement_total',
        'difference_amount',
        'settlement_type',
        'payment_account_id',
        'paid_amount',
        'refund_amount',
        'credit_amount',
        'remarks',
        'created_by',
    ];

    protected $casts = [
        'exchange_date' => 'date',
        'return_total' => 'decimal:2',
        'replacement_total' => 'decimal:2',
        'difference_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
    ];

    public function originalSale()
    {
        return $this->belongsTo(Sale::class, 'original_sale_id');
    }

    public function saleReturn()
    {
        return $this->belongsTo(SaleReturn::class, 'sale_return_id');
    }

    public function replacementSale()
    {
        return $this->belongsTo(Sale::class, 'replacement_sale_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function paymentAccount()
    {
        return $this->belongsTo(Account::class, 'payment_account_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) \Illuminate\Support\Str::uuid();
            }
            if (!isset($model->is_synced)) {
                $model->is_synced = 0;
            }
        });
    }
}
