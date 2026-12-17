<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class SupplierPolicy extends BasePolicy
{
    protected string $prefix = 'supplier';
}
