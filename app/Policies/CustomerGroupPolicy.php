<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class CustomerGroupPolicy extends BasePolicy
{
    protected string $prefix = 'customer_group';
}
