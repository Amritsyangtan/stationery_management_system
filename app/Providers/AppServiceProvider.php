<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Support\Money;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Super Admin: सबै permission (resource.action) पाउँछ। Model policy (update/delete) भने चलिरहन्छ —
        // त्यसैले "Financial record delete कहिल्यै होइन" जस्ता नियम Super Admin मा पनि लागू हुन्छन्।
        Gate::before(function (User $user, string $ability) {
            return str_contains($ability, '.') && $user->isSuperAdmin() ? true : null;
        });

        Gate::policy(Role::class, RolePolicy::class);

        // Login / Logout activity
        Event::listen(Login::class, function (Login $e) {
            if ($e->user instanceof User) {
                User::query()->whereKey($e->user->id)->update(['last_login_at' => now()]);
                $this->logAuth('login', $e->user->id);
            }
        });
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? $this->logAuth('logout', $e->user->getAuthIdentifier()) : null);
        Event::listen(Failed::class, fn (Failed $e) => $this->logAuth('login_failed', $e->user?->getAuthIdentifier(), ['email' => $e->credentials['email'] ?? null]));

        Blade::directive('money', fn ($expr) => "<?php echo e(\\App\\Support\\Money::format($expr)); ?>");
        Blade::directive('bs', fn ($expr) => "<?php echo e(\\App\\Support\\NepaliDate::format($expr)); ?>");
    }

    private function logAuth(string $event, $userId, array $data = []): void
    {
        AuditLog::query()->create([
            'user_id' => $userId,
            'event' => $event,
            'auditable_type' => User::class,
            'auditable_id' => $userId,
            'new_values' => $data ?: null,
            'ip' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 250),
        ]);
    }
}
