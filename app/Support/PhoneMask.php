<?php

namespace App\Support;

class PhoneMask
{
    /**
     * Country dial rules: mask pattern ('X' = digit), min/max national digits (without trunk '0'), and optional allowed first digits.
     *
     * @return array<string, array{code: string, label: string, name_ar: string, name_en: string, mask: string, min: int, max: int, starts_with: array<int, string>}>
     */
    public static function countries(): array
    {
        return [
            '+963' => [
                'code' => '+963',
                'label' => '🇸🇾 +963',
                'name_ar' => 'سوريا',
                'name_en' => 'Syria',
                'mask' => '9XX XXX XXX',
                'min' => 9,
                'max' => 9,
                'starts_with' => ['9'],
            ],
            '+966' => [
                'code' => '+966',
                'label' => '🇸🇦 +966',
                'name_ar' => 'السعودية',
                'name_en' => 'Saudi Arabia',
                'mask' => '5XX XXX XXX',
                'min' => 9,
                'max' => 9,
                'starts_with' => ['5'],
            ],
            '+971' => [
                'code' => '+971',
                'label' => '🇦🇪 +971',
                'name_ar' => 'الإمارات',
                'name_en' => 'UAE',
                'mask' => '5X XXX XXXX',
                'min' => 9,
                'max' => 9,
                'starts_with' => ['5'],
            ],
            '+962' => [
                'code' => '+962',
                'label' => '🇯🇴 +962',
                'name_ar' => 'الأردن',
                'name_en' => 'Jordan',
                'mask' => '7X XXX XXXX',
                'min' => 9,
                'max' => 9,
                'starts_with' => ['7'],
            ],
            '+961' => [
                'code' => '+961',
                'label' => '🇱🇧 +961',
                'name_ar' => 'لبنان',
                'name_en' => 'Lebanon',
                'mask' => 'XX XXX XXX',
                'min' => 7,
                'max' => 8,
                'starts_with' => ['3', '7', '8'],
            ],
            '+90' => [
                'code' => '+90',
                'label' => '🇹🇷 +90',
                'name_ar' => 'تركيا',
                'name_en' => 'Turkey',
                'mask' => '5XX XXX XX XX',
                'min' => 10,
                'max' => 10,
                'starts_with' => ['5'],
            ],
            '+964' => [
                'code' => '+964',
                'label' => '🇮🇶 +964',
                'name_ar' => 'العراق',
                'name_en' => 'Iraq',
                'mask' => '7XX XXX XXXX',
                'min' => 10,
                'max' => 10,
                'starts_with' => ['7'],
            ],
            '+20' => [
                'code' => '+20',
                'label' => '🇪🇬 +20',
                'name_ar' => 'مصر',
                'name_en' => 'Egypt',
                'mask' => '1XX XXX XXXX',
                'min' => 10,
                'max' => 10,
                'starts_with' => ['1'],
            ],
            '+965' => [
                'code' => '+965',
                'label' => '🇰🇼 +965',
                'name_ar' => 'الكويت',
                'name_en' => 'Kuwait',
                'mask' => 'XXXX XXXX',
                'min' => 8,
                'max' => 8,
                'starts_with' => ['4', '5', '6', '9'],
            ],
            '+974' => [
                'code' => '+974',
                'label' => '🇶🇦 +974',
                'name_ar' => 'قطر',
                'name_en' => 'Qatar',
                'mask' => 'XXXX XXXX',
                'min' => 8,
                'max' => 8,
                'starts_with' => ['3', '5', '6', '7'],
            ],
            '+968' => [
                'code' => '+968',
                'label' => '🇴🇲 +968',
                'name_ar' => 'عُمان',
                'name_en' => 'Oman',
                'mask' => 'XXXX XXXX',
                'min' => 8,
                'max' => 8,
                'starts_with' => ['7', '9'],
            ],
            '+973' => [
                'code' => '+973',
                'label' => '🇧🇭 +973',
                'name_ar' => 'البحرين',
                'name_en' => 'Bahrain',
                'mask' => 'XXXX XXXX',
                'min' => 8,
                'max' => 8,
                'starts_with' => ['3', '6'],
            ],
            '+49' => [
                'code' => '+49',
                'label' => '🇩🇪 +49',
                'name_ar' => 'ألمانيا',
                'name_en' => 'Germany',
                'mask' => '1XX XXXXXXXX',
                'min' => 10,
                'max' => 11,
                'starts_with' => ['1'],
            ],
            '+44' => [
                'code' => '+44',
                'label' => '🇬🇧 +44',
                'name_ar' => 'بريطانيا',
                'name_en' => 'UK',
                'mask' => '7XXX XXXXXX',
                'min' => 10,
                'max' => 10,
                'starts_with' => ['7'],
            ],
            '+1' => [
                'code' => '+1',
                'label' => '🇺🇸 +1',
                'name_ar' => 'أمريكا / كندا',
                'name_en' => 'US / Canada',
                'mask' => 'XXX XXX XXXX',
                'min' => 10,
                'max' => 10,
                'starts_with' => [],
            ],
        ];
    }

    /**
     * Normalize & validate phone input against country rules.
     *
     * @return array{valid: bool, e164: string, error: ?string}
     */
    public static function normalizeAndValidate(?string $countryCode, string $rawPhone, string $locale = 'ar'): array
    {
        $isAr = $locale === 'ar';
        $countries = self::countries();
        $trimmedRaw = trim($rawPhone);
        $code = trim((string) $countryCode);

        // If rawPhone starts with '+', infer matching country code if none explicitly contradicts it
        if (str_starts_with($trimmedRaw, '+')) {
            $allDigits = preg_replace('/\D+/', '', $trimmedRaw);
            $fullPlus = '+' . $allDigits;

            // Match longest country code first (e.g. +963 before +90/+1)
            $sortedCodes = array_keys($countries);
            usort($sortedCodes, fn (string $a, string $b) => strlen($b) <=> strlen($a));

            foreach ($sortedCodes as $candidate) {
                if (str_starts_with($fullPlus, $candidate)) {
                    $code = $candidate;
                    $localDigits = ltrim(substr($fullPlus, strlen($candidate)), '0');

                    return self::validateForRule($countries[$code], $localDigits, $isAr);
                }
            }

            if (preg_match('/^\+[1-9]\d{6,14}$/', $fullPlus)) {
                return ['valid' => true, 'e164' => $fullPlus, 'error' => null];
            }
        }

        if ($code !== '' && isset($countries[$code])) {
            $digits = preg_replace('/\D+/', '', $trimmedRaw);
            $codeDigits = ltrim($code, '+');
            if (str_starts_with($digits, $codeDigits) && strlen($digits) > $countries[$code]['max']) {
                $digits = substr($digits, strlen($codeDigits));
            }
            $localDigits = ltrim((string) $digits, '0');

            return self::validateForRule($countries[$code], $localDigits, $isAr);
        }

        $fallbackDigits = ltrim((string) preg_replace('/\D+/', '', $trimmedRaw), '0');
        $e164 = ($code !== '' ? $code : '+') . $fallbackDigits;

        if (! preg_match('/^\+[1-9]\d{6,14}$/', $e164)) {
            return [
                'valid' => false,
                'e164' => '',
                'error' => $isAr
                    ? 'يرجى إدخال رقم جوال صحيح بالأرقام فقط.'
                    : 'Please enter a valid phone number.',
            ];
        }

        return ['valid' => true, 'e164' => $e164, 'error' => null];
    }

    /**
     * @param array{code: string, name_ar: string, name_en: string, mask: string, min: int, max: int, starts_with: array<int, string>} $rule
     * @return array{valid: bool, e164: string, error: ?string}
     */
    protected static function validateForRule(array $rule, string $localDigits, bool $isAr): array
    {
        $len = strlen($localDigits);
        $countryName = $isAr ? $rule['name_ar'] : $rule['name_en'];
        $lenDesc = $rule['min'] === $rule['max']
            ? (string) $rule['min']
            : "{$rule['min']}–{$rule['max']}";

        if ($len < $rule['min'] || $len > $rule['max']) {
            return [
                'valid' => false,
                'e164' => '',
                'error' => $isAr
                    ? "يرجى إدخال رقم جوال صحيح لـ {$countryName} مكوّن من {$lenDesc} أرقام بدون الصفر (مثال: {$rule['mask']})."
                    : "Please enter a valid {$countryName} mobile number ({$lenDesc} digits, format: {$rule['mask']}).",
            ];
        }

        if (! empty($rule['starts_with']) && ! in_array($localDigits[0], $rule['starts_with'], true)) {
            $prefixes = implode('/', $rule['starts_with']);

            return [
                'valid' => false,
                'e164' => '',
                'error' => $isAr
                    ? "رقم الجوال في {$countryName} يجب أن يبدأ بـ {$prefixes} (مثال: {$rule['mask']})."
                    : "{$countryName} mobile numbers must start with {$prefixes} (format: {$rule['mask']}).",
            ];
        }

        return [
            'valid' => true,
            'e164' => $rule['code'] . $localDigits,
            'error' => null,
        ];
    }
}
