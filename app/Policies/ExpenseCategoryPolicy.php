<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategoryPolicy extends BasePolicy
{
    protected string $prefix = 'expense_category';
}
