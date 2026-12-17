<?php

namespace App\Support;

use App\Exceptions\BusinessException;
use App\Models\User;

final class Authz
{
    public static function can(?User $user, string $permission): bool
    {
        return $user !== null && ($user->isSuperAdmin() || $user->can($permission));
    }

    public static function require(?User $user, string $permission, ?string $message = null): void
    {
        if (! self::can($user, $permission)) {
            throw new BusinessException($message ?? "यो काम गर्ने अनुमति छैन ({$permission})।");
        }
    }

    /** Maker–Checker: बनाउने र स्वीकृत गर्ने फरक व्यक्ति (Super Admin बाहेक) */
    public static function requireDifferentApprover(?User $approver, ?int $makerId): void
    {
        if ($approver && ! $approver->isSuperAdmin() && $makerId !== null && $approver->id === $makerId) {
            throw new BusinessException('आफैंले बनाएको entry आफैं स्वीकृत गर्न मिल्दैन। अर्को अधिकृत व्यक्तिले स्वीकृत गर्नुपर्छ।');
        }
    }
}
