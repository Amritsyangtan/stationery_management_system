<?php

namespace App\Support;

use App\Models\User;
use Filament\Notifications\Notification;

/**
 * Filament database notification (घण्टी icon) पठाउने।
 */
final class Notifier
{
    public static function toPermission(string $permission, string $title, ?string $body = null, string $color = 'warning'): int
    {
        $users = User::query()->where('is_active', true)->get()
            ->filter(fn (User $u) => $u->isSuperAdmin() || $u->can($permission));
        if ($users->isEmpty()) {
            return 0;
        }
        Notification::make()->title($title)->body($body)->color($color)
            ->icon(match ($color) { 'danger' => 'heroicon-o-exclamation-triangle', 'success' => 'heroicon-o-check-circle', default => 'heroicon-o-bell' })
            ->sendToDatabase($users);

        return $users->count();
    }
}
