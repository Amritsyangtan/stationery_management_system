<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SalePolicy extends BasePolicy
{
    protected string $prefix = 'sale';

    public function update(User $user, Model $model): bool
    {
        return false;
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->allowed($user, 'view') && ($user->isSuperAdmin() || $user->can('sale.view_all') || $model->created_by === $user->id);
    }
}
