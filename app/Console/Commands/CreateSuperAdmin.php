<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * सुरक्षित तरिकाले Super Admin बनाउने (password code मा लेखिँदैन)।
 * php artisan app:create-super-admin
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'app:create-super-admin {--name=} {--email=}';

    protected $description = 'Super Admin प्रयोगकर्ता बनाउने';

    public function handle(): int
    {
        $name = $this->option('name') ?: text('नाम', required: true);
        $email = $this->option('email') ?: text('Email (login)', required: true);
        $pass = password('Password (कम्तीमा ८ अक्षर)', required: true);
        $confirm = password('Password फेरि', required: true);

        $v = Validator::make(compact('name', 'email', 'pass'), [
            'name' => 'required|max:100', 'email' => 'required|email', 'pass' => 'required|min:8',
        ]);
        if ($v->fails() || $pass !== $confirm) {
            $this->error($pass !== $confirm ? 'Password मिलेन।' : implode("\n", $v->errors()->all()));

            return self::FAILURE;
        }

        $user = User::withTrashed()->firstOrNew(['email' => $email]);
        $user->fill(['name' => $name, 'password' => $pass, 'is_active' => true]);
        $user->deleted_at = null;
        $user->save();
        $user->syncRoles([User::SUPER_ADMIN]);

        $this->info("Super Admin तयार: {$email}");

        return self::SUCCESS;
    }
}
