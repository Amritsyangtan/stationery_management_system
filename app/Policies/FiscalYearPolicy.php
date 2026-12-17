<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class FiscalYearPolicy extends BasePolicy
{
    protected string $prefix = 'fiscal_year';
}
