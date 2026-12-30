<?php

namespace App\Traits;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $builder) {
            $branchId = static::resolveActiveBranchId();

            if ($branchId !== null) {
                $builder->where($builder->getModel()->getTable() . '.branch_id', $branchId);
            }
        });

        static::creating(function (Model $model) {
            if (empty($model->branch_id)) {
                $branchId = static::resolveActiveBranchId();
                if ($branchId !== null) {
                    $model->branch_id = $branchId;
                }
            }
        });
    }

    public static function resolveActiveBranchId(): ?int
    {
        if (app()->runningInConsole() || !auth()->check()) {
            return null;
        }

        $user = auth()->user();

        // Super Admin sees all branches by default, or a specific branch if filtered via request('branch_id').
        if (method_exists($user, 'hasRole') && ($user->hasRole('Super Admin') || $user->hasRole('super admin') || $user->hasRole('super-admin'))) {
            $reqBranch = request()->input('branch_id');
            if (!empty($reqBranch) && $reqBranch !== 'all' && is_numeric($reqBranch)) {
                return (int) $reqBranch;
            }
            return null;
        }

        return !empty($user->branch_id) ? (int) $user->branch_id : null;
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
