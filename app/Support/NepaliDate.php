<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * BS ⇄ AD रूपान्तरण (BS 2070–2090)।
 * आधार: 2070-01-01 BS = 2013-04-14 AD।
 * नोट: File Tracking project को परीक्षण गरिएको NepaliDate (BS 2000–2090) छ भने त्यही राख्न सकिन्छ —
 * public method (toBs, toAd, format, fiscalYearName) उस्तै राख्नुहोस्।
 */
final class NepaliDate
{
    private const BASE_BS_YEAR = 2070;
    private const BASE_AD = '2013-04-14';

    private const MONTH_DAYS = [
        2070 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
        2071 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2072 => [31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30],
        2073 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
        2074 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
        2075 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2076 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
        2077 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
        2078 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
        2079 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
        2080 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
        2081 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
        2082 => [31, 31, 32, 31, 31, 30, 30, 30, 29, 30, 30, 30],
        2083 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 30],
        2084 => [31, 31, 32, 31, 31, 30, 30, 30, 29, 30, 30, 30],
        2085 => [31, 32, 31, 32, 30, 31, 30, 30, 29, 30, 30, 30],
        2086 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30],
        2087 => [31, 31, 32, 31, 31, 31, 30, 30, 29, 30, 30, 30],
        2088 => [30, 31, 32, 32, 30, 31, 30, 30, 29, 30, 30, 30],
        2089 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30],
        2090 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30],
    ];

    public const MONTHS = ['बैशाख', 'जेठ', 'असार', 'साउन', 'भदौ', 'असोज', 'कात्तिक', 'मंसिर', 'पुस', 'माघ', 'फागुन', 'चैत'];

    /** @return array{0:int,1:int,2:int} [year, month(1-12), day] */
    public static function toBs(CarbonInterface|string|null $ad): array
    {
        $ad = $ad instanceof CarbonInterface ? $ad->copy()->startOfDay() : Carbon::parse($ad ?? 'today')->startOfDay();
        $days = (int) Carbon::parse(self::BASE_AD)->startOfDay()->diffInDays($ad, false);
        if ($days < 0) {
            throw new InvalidArgumentException('BS 2070 भन्दा अघिको मिति समर्थित छैन।');
        }
        $year = self::BASE_BS_YEAR;
        while (true) {
            if (! isset(self::MONTH_DAYS[$year])) {
                throw new InvalidArgumentException('BS 2090 पछिको मिति समर्थित छैन।');
            }
            $yearDays = array_sum(self::MONTH_DAYS[$year]);
            if ($days < $yearDays) {
                break;
            }
            $days -= $yearDays;
            $year++;
        }
        $month = 0;
        while ($days >= self::MONTH_DAYS[$year][$month]) {
            $days -= self::MONTH_DAYS[$year][$month];
            $month++;
        }

        return [$year, $month + 1, $days + 1];
    }

    public static function toAd(int $year, int $month, int $day): Carbon
    {
        if (! isset(self::MONTH_DAYS[$year]) || $month < 1 || $month > 12 || $day < 1 || $day > self::MONTH_DAYS[$year][$month - 1]) {
            throw new InvalidArgumentException("अमान्य BS मिति: {$year}-{$month}-{$day}");
        }
        $days = 0;
        for ($y = self::BASE_BS_YEAR; $y < $year; $y++) {
            $days += array_sum(self::MONTH_DAYS[$y]);
        }
        for ($m = 0; $m < $month - 1; $m++) {
            $days += self::MONTH_DAYS[$year][$m];
        }
        $days += $day - 1;

        return Carbon::parse(self::BASE_AD)->addDays($days);
    }

    public static function daysInMonth(int $year, int $month): int
    {
        return self::MONTH_DAYS[$year][$month - 1] ?? 30;
    }

    /** २०८३-०८-२९ (nepali digits) वा 2083-08-29 */
    public static function format(CarbonInterface|string|null $ad, bool $nepaliDigits = true, bool $withMonthName = false): string
    {
        if ($ad === null || $ad === '') {
            return '';
        }
        try {
            [$y, $m, $d] = self::toBs($ad);
        } catch (InvalidArgumentException) {
            return Carbon::parse($ad)->format('Y-m-d');
        }
        $s = $withMonthName
            ? sprintf('%d %s %d', $d, self::MONTHS[$m - 1], $y)
            : sprintf('%04d-%02d-%02d', $y, $m, $d);

        return $nepaliDigits ? NepaliNumber::digits($s) : $s;
    }

    public static function monthLabel(int $year, int $month): string
    {
        return NepaliNumber::digits((string) $year) . ' ' . self::MONTHS[$month - 1];
    }

    /** साउन १ देखि असार मसान्त → '083/084' */
    public static function fiscalYearName(CarbonInterface|string|null $ad = null): string
    {
        [$y, $m] = self::toBs($ad);
        $start = $m >= 4 ? $y : $y - 1;

        return sprintf('%03d/%03d', $start % 1000, ($start + 1) % 1000);
    }

    /** @return array{0:Carbon,1:Carbon} */
    public static function fiscalYearRange(int $startBsYear): array
    {
        return [self::toAd($startBsYear, 4, 1), self::toAd($startBsYear + 1, 3, self::daysInMonth($startBsYear + 1, 3))];
    }
}
