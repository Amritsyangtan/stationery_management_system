<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class UnitPolicy extends BasePolicy
{
    protected string $prefix = 'unit';
}
