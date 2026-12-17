<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CategoryPolicy extends BasePolicy
{
    protected string $prefix = 'category';
}
