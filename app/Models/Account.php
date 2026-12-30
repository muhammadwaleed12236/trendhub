<?php

namespace App\Models;

use App\Traits\BelongsToBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    use HasFactory, BelongsToBranch;

    protected $guarded = [];

    public function head()
    {
        return $this->belongsTo(AccountHead::class, 'head_id');
    }

    public function histories()
    {
        return $this->hasMany(AccountHistory::class, 'account_id')->latest();
    }
}
