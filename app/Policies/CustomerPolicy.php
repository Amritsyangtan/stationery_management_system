<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CustomerPolicy extends BasePolicy
{
    protected string $prefix = 'customer';
}
