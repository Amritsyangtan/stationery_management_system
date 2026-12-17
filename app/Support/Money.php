<?php

namespace App\Support;

/**
 * पैसा र मात्राको हिसाब — float rounding गल्ती नहोस् भनेर bcmath प्रयोग।
 * सबै मान string मा आउँछन् र जान्छन्।
 */
final class Money
{
    public const SCALE = 6;

    public static function s(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '0';
        }
        if (is_float($v)) {
            return number_format($v, self::SCALE, '.', '');
        }

        return (string) $v;
    }

    public static function add(mixed ...$values): string
    {
        $sum = '0';
        foreach ($values as $v) {
            $sum = bcadd($sum, self::s($v), self::SCALE);
        }

        return $sum;
    }

    public static function sub(mixed $a, mixed $b): string
    {
        return bcsub(self::s($a), self::s($b), self::SCALE);
    }

    public static function mul(mixed $a, mixed $b): string
    {
        return bcmul(self::s($a), self::s($b), self::SCALE);
    }

    public static function div(mixed $a, mixed $b): string
    {
        if (bccomp(self::s($b), '0', self::SCALE) === 0) {
            return '0';
        }

        return bcdiv(self::s($a), self::s($b), self::SCALE);
    }

    /** Half-up rounding */
    public static function round(mixed $v, int $places = 2): string
    {
        $v = self::s($v);
        $half = '0.' . str_repeat('0', $places) . '5';
        $r = str_starts_with($v, '-') ? bcsub($v, $half, $places) : bcadd($v, $half, $places);

        return $r === '-' . self::zero($places) ? self::zero($places) : $r;
    }

    public static function cmp(mixed $a, mixed $b): int
    {
        return bccomp(self::s($a), self::s($b), self::SCALE);
    }

    public static function isZero(mixed $v): bool
    {
        return self::cmp($v, '0') === 0;
    }

    public static function max(mixed $a, mixed $b): string
    {
        return self::cmp($a, $b) >= 0 ? self::s($a) : self::s($b);
    }

    public static function min(mixed $a, mixed $b): string
    {
        return self::cmp($a, $b) <= 0 ? self::s($a) : self::s($b);
    }

    public static function isWhole(mixed $v): bool
    {
        $v = self::s($v);

        return self::cmp($v, bcadd($v, '0', 0)) === 0;
    }

    public static function zero(int $places = 2): string
    {
        return $places ? '0.' . str_repeat('0', $places) : '0';
    }

    /** रु. १,२३४.५० जस्तो देखाउन (भारतीय/नेपाली comma ढाँचा) */
    public static function format(mixed $v, bool $nepaliDigits = false, bool $symbol = true): string
    {
        $v = self::round($v, 2);
        $neg = str_starts_with($v, '-');
        $v = ltrim($v, '-');
        [$int, $dec] = array_pad(explode('.', $v), 2, '00');
        if (strlen($int) > 3) {
            $last3 = substr($int, -3);
            $rest = substr($int, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $int = $rest . ',' . $last3;
        }
        $out = ($neg ? '-' : '') . $int . '.' . $dec;
        if ($nepaliDigits) {
            $out = NepaliNumber::digits($out);
        }

        return ($symbol ? 'रु. ' : '') . $out;
    }
}
