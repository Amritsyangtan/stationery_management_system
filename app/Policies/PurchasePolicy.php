<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class PurchasePolicy extends BasePolicy
{
    protected string $prefix = 'purchase';

    public function update(User $user, Model $model): bool
    {
        return ($model->status === 'draft') && $this->allowed($user, 'update');
    }

    public function delete(User $user, Model $model): bool
    {
        return ($model->status === 'draft') && $this->allowed($user, 'delete');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
