<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class BrandPolicy extends BasePolicy
{
    protected string $prefix = 'brand';
}
