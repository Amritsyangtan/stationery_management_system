<?php

namespace App\Support;

final class NepaliNumber
{
    private const DIGITS = ['0' => '०', '1' => '१', '2' => '२', '3' => '३', '4' => '४', '5' => '५', '6' => '६', '7' => '७', '8' => '८', '9' => '९'];

    public static function digits(string|int|float|null $value): string
    {
        return strtr((string) $value, self::DIGITS);
    }

    public static function toAscii(string $value): string
    {
        return strtr($value, array_flip(self::DIGITS));
    }

    /** रकम अक्षरमा (नेपाली): १२३४५.५० → बाह्र हजार तीन सय पैँतालीस रुपैयाँ पचास पैसा */
    public static function inWords(string|float $amount): string
    {
        $amount = Money::round($amount, 2);
        [$rupees, $paisa] = explode('.', ltrim($amount, '-'));
        $rupees = (int) $rupees;
        $paisa = (int) $paisa;

        $words = $rupees === 0 ? 'शून्य' : self::convert($rupees);
        $out = $words . ' रुपैयाँ';
        if ($paisa > 0) {
            $out .= ' ' . self::belowHundred($paisa) . ' पैसा';
        }

        return $out . ' मात्र';
    }

    private static function convert(int $n): string
    {
        $parts = [];
        foreach ([[1000000000, 'अर्ब'], [10000000, 'करोड'], [100000, 'लाख'], [1000, 'हजार'], [100, 'सय']] as [$value, $name]) {
            if ($n >= $value) {
                $count = intdiv($n, $value);
                $parts[] = ($count >= 100 ? self::convert($count) : self::belowHundred($count)) . ' ' . $name;
                $n %= $value;
            }
        }
        if ($n > 0) {
            $parts[] = self::belowHundred($n);
        }

        return implode(' ', $parts);
    }

    private static function belowHundred(int $n): string
    {
        static $w = ['', 'एक', 'दुई', 'तीन', 'चार', 'पाँच', 'छ', 'सात', 'आठ', 'नौ', 'दस',
            'एघार', 'बाह्र', 'तेह्र', 'चौध', 'पन्ध्र', 'सोह्र', 'सत्र', 'अठार', 'उन्नाइस', 'बीस',
            'एक्काइस', 'बाइस', 'तेइस', 'चौबीस', 'पच्चीस', 'छब्बीस', 'सत्ताइस', 'अट्ठाइस', 'उनन्तीस', 'तीस',
            'एकतीस', 'बत्तीस', 'तेत्तीस', 'चौँतीस', 'पैँतीस', 'छत्तीस', 'सैँतीस', 'अठतीस', 'उनन्चालीस', 'चालीस',
            'एकचालीस', 'बयालीस', 'त्रिचालीस', 'चवालीस', 'पैँतालीस', 'छयालीस', 'सतचालीस', 'अठचालीस', 'उनन्चास', 'पचास',
            'एकाउन्न', 'बाउन्न', 'त्रिपन्न', 'चउन्न', 'पचपन्न', 'छपन्न', 'सन्ताउन्न', 'अन्ठाउन्न', 'उनन्साठी', 'साठी',
            'एकसट्ठी', 'बयसट्ठी', 'त्रिसट्ठी', 'चौंसट्ठी', 'पैंसट्ठी', 'छयसट्ठी', 'सतसट्ठी', 'अठसट्ठी', 'उनन्सत्तरी', 'सत्तरी',
            'एकहत्तर', 'बहत्तर', 'त्रिहत्तर', 'चौहत्तर', 'पचहत्तर', 'छयहत्तर', 'सतहत्तर', 'अठहत्तर', 'उनासी', 'असी',
            'एकासी', 'बयासी', 'त्रियासी', 'चौरासी', 'पचासी', 'छयासी', 'सतासी', 'अठासी', 'उनान्नब्बे', 'नब्बे',
            'एकानब्बे', 'बयानब्बे', 'त्रियानब्बे', 'चौरानब्बे', 'पन्चानब्बे', 'छयानब्बे', 'सन्तानब्बे', 'अन्ठानब्बे', 'उनान्सय'];

        return $w[$n] ?? (string) $n;
    }
}
