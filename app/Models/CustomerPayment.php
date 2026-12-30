<?php

// app/Models/CustomerPayment.php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

class CustomerPayment extends Model
{
    use BelongsToBranch;
    protected $fillable = [
        'customer_id',
        'admin_or_user_id',
        'amount',
        'payment_method',
        'payment_date',
        'note',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
