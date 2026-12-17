<?php

namespace App\Filament\Support;

use App\Exceptions\BusinessException;
use App\Support\Authz;
use App\Support\Money;
use App\Support\NepaliDate;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Validation\ValidationException;

/**
 * Filament screen हरूमा दोहोरिने सानो सहयोगी।
 */
final class UI
{
    public static function can(string $permission): bool
    {
        return Authz::can(auth()->user(), $permission);
    }

    /** Service बोलाउने; BusinessException आए रातो सूचना देखाउने */
    public static function run(callable $fn, ?string $success = null): mixed
    {
        try {
            $result = $fn();
            if ($success) {
                Notification::make()->title($success)->success()->send();
            }

            return $result;
        } catch (BusinessException $e) {
            Notification::make()->title('काम हुन सकेन')->body($e->getMessage())->danger()->persistent()->send();
        } catch (ValidationException $e) {
            Notification::make()->title('विवरण मिलेन')->body(implode("\n", $e->validator->errors()->all()))->danger()->send();
        }

        return null;
    }

    public static function money(string $name, ?string $label = null): TextColumn
    {
        return TextColumn::make($name)->label($label)->alignEnd()
            ->formatStateUsing(fn ($state) => Money::format($state, false, false));
    }

    public static function bsDate(string $name, ?string $label = 'मिति'): TextColumn
    {
        return TextColumn::make($name)->label($label)->sortable()
            ->formatStateUsing(fn ($state) => $state ? NepaliDate::format($state) : '-')
            ->tooltip(fn ($state) => $state ? 'AD: ' . \Carbon\Carbon::parse($state)->format('Y-m-d') : null);
    }

    public static function datePicker(string $name, string $label = 'मिति'): DatePicker
    {
        return DatePicker::make($name)->label($label)->native(true)->default(now())->live()
            ->helperText(fn ($state) => $state ? 'वि.सं. ' . NepaliDate::format($state) : null);
    }

    public static function methods(bool $cheque = true): array
    {
        return ['cash' => 'नगद (Cash)', 'bank' => 'Bank', 'qr' => 'QR / Wallet'] + ($cheque ? ['cheque' => 'Cheque'] : []);
    }

    public static function statusColor(?string $s): string
    {
        return match ($s) {
            'completed', 'confirmed', 'approved' => 'success',
            'draft', 'pending' => 'warning',
            'cancelled', 'rejected' => 'danger',
            default => 'gray',
        };
    }

    public static function statusLabel(?string $s): string
    {
        return [
            'completed' => 'सम्पन्न', 'confirmed' => 'Confirm', 'approved' => 'स्वीकृत', 'draft' => 'Draft',
            'pending' => 'स्वीकृत हुन बाँकी', 'cancelled' => 'Cancel', 'rejected' => 'अस्वीकृत',
        ][$s] ?? (string) $s;
    }
}
