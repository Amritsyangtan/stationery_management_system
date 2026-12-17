<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class StockAdjustmentPolicy extends BasePolicy
{
    protected string $prefix = 'stock_adjustment';

    public function update(User $user, Model $model): bool
    {
        return ($model->status === 'pending') && $this->allowed($user, 'update');
    }

    public function delete(User $user, Model $model): bool
    {
        return ($model->status === 'pending') && $this->allowed($user, 'delete');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
