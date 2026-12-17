<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SubcategoryPolicy extends BasePolicy
{
    protected string $prefix = 'subcategory';
}
