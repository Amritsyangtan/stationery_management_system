<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * साझा policy: permission नाम "{prefix}.{action}"।
 * Financial record को permanent delete कहिल्यै हुँदैन।
 */
abstract class BasePolicy
{
    protected string $prefix;

    protected function allowed(User $user, string $action): bool
    {
        return $user->is_active && ($user->isSuperAdmin() || $user->can("{$this->prefix}.{$action}"));
    }

    public function viewAny(User $user): bool
    {
        return $this->allowed($user, 'view');
    }

    public function view(User $user, Model $model): bool
    {
        return $this->allowed($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->allowed($user, 'create');
    }

    public function update(User $user, Model $model): bool
    {
        return $this->allowed($user, 'update');
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->allowed($user, 'delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->allowed($user, 'delete');
    }

    public function restore(User $user, Model $model): bool
    {
        return $this->allowed($user, 'delete');
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }
}
