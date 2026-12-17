<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PaymentAllocation extends Model
{
    protected $guarded = ['id'];

    public function payment(): MorphTo
    {
        return $this->morphTo();
    }

    public function invoice(): MorphTo
    {
        return $this->morphTo();
    }
}
