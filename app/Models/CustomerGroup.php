<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerGroup extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'allow_credit' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'default_credit_limit' => 'decimal:2',
        ];
    }

    public const STUDENT = 'student';
    public const TEACHER = 'teacher';
    public const SCHOOL = 'school';
    public const REGULAR = 'regular';
    public const WALKIN = 'walkin';

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }
}
