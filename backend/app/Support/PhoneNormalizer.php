<?php

namespace App\Support;

class PhoneNormalizer
{
    public const KNOWN_CODES = [
        '967', '966', '971', '965', '974', '973', '968', '962', '964',
        '963', '961', '970', '249', '212', '213', '216', '218',
        '20', '60', '90', '44', '1',
    ];

    public static function countries(): array
    {
        return [
            ['code' => '967', 'iso' => 'YE', 'name' => 'اليمن', 'placeholder' => '771234567'],
            ['code' => '966', 'iso' => 'SA', 'name' => 'السعودية', 'placeholder' => '551234567'],
            ['code' => '971', 'iso' => 'AE', 'name' => 'الإمارات', 'placeholder' => '501234567'],
            ['code' => '965', 'iso' => 'KW', 'name' => 'الكويت', 'placeholder' => '50123456'],
            ['code' => '974', 'iso' => 'QA', 'name' => 'قطر', 'placeholder' => '50123456'],
            ['code' => '973', 'iso' => 'BH', 'name' => 'البحرين', 'placeholder' => '36123456'],
            ['code' => '968', 'iso' => 'OM', 'name' => 'عُمان', 'placeholder' => '92123456'],
            ['code' => '962', 'iso' => 'JO', 'name' => 'الأردن', 'placeholder' => '791234567'],
            ['code' => '20',  'iso' => 'EG', 'name' => 'مصر', 'placeholder' => '1012345678'],
            ['code' => '964', 'iso' => 'IQ', 'name' => 'العراق', 'placeholder' => '7701234567'],
            ['code' => '963', 'iso' => 'SY', 'name' => 'سوريا', 'placeholder' => '931234567'],
            ['code' => '961', 'iso' => 'LB', 'name' => 'لبنان', 'placeholder' => '71123456'],
            ['code' => '970', 'iso' => 'PS', 'name' => 'فلسطين', 'placeholder' => '591234567'],
            ['code' => '249', 'iso' => 'SD', 'name' => 'السودان', 'placeholder' => '912345678'],
            ['code' => '212', 'iso' => 'MA', 'name' => 'المغرب', 'placeholder' => '612345678'],
            ['code' => '213', 'iso' => 'DZ', 'name' => 'الجزائر', 'placeholder' => '551234567'],
            ['code' => '216', 'iso' => 'TN', 'name' => 'تونس', 'placeholder' => '20123456'],
            ['code' => '218', 'iso' => 'LY', 'name' => 'ليبيا', 'placeholder' => '912345678'],
            ['code' => '60',  'iso' => 'MY', 'name' => 'ماليزيا', 'placeholder' => '1123456789'],
            ['code' => '90',  'iso' => 'TR', 'name' => 'تركيا', 'placeholder' => '5321234567'],
            ['code' => '44',  'iso' => 'GB', 'name' => 'بريطانيا', 'placeholder' => '7700900123'],
            ['code' => '1',   'iso' => 'US', 'name' => 'أمريكا / كندا', 'placeholder' => '2025550123'],
        ];
    }

    public static function toAsciiDigits(string $value): string
    {
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return str_replace($persian, $ascii, str_replace($arabic, $ascii, $value));
    }

    private static function stripZeroAfterCode(string $digits, string $code): string
    {
        if (str_starts_with($digits, $code . '0') && strlen($digits) >= strlen($code) + 8) {
            return $code . ltrim(substr($digits, strlen($code)), '0');
        }

        return $digits;
    }

    public static function normalize(?string $raw, ?string $countryCode = null): ?string
    {
        $trimmed = trim(self::toAsciiDigits((string) $raw));
        if ($trimmed === '') {
            return null;
        }

        $explicitIntl = str_starts_with($trimmed, '+') || str_starts_with($trimmed, '00');
        $digits = preg_replace('/\D/', '', $trimmed) ?? '';

        if ($explicitIntl && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        if ($digits === '') {
            return null;
        }

        $cc = preg_replace('/\D/', '', (string) $countryCode) ?? '';

        if ($explicitIntl) {
            foreach (self::KNOWN_CODES as $known) {
                if (str_starts_with($digits, $known)) {
                    return self::stripZeroAfterCode($digits, $known);
                }
            }

            return $digits;
        }

        if ($cc !== '') {
            if (str_starts_with($digits, $cc) && strlen($digits) >= strlen($cc) + 7) {
                return self::stripZeroAfterCode($digits, $cc);
            }

            $local = ltrim($digits, '0');
            if ($local === '') {
                return null;
            }

            return $cc . $local;
        }

        foreach (self::KNOWN_CODES as $known) {
            if (str_starts_with($digits, $known)) {
                return self::stripZeroAfterCode($digits, $known);
            }
        }

        return $digits;
    }
}
