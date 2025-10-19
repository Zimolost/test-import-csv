<?php

namespace App\Services;

class ImportNormalizer
{
    public static function normalizePhone(?string $phone): ?string
    {
        if (!$phone) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (!$digits) {
            return null;
        }

        $len = strlen($digits);

        if ($len === 11 && ($digits[0] === '8' || $digits[0] === '7')) {
            $national = substr($digits, 1);
        } elseif ($len === 10) {
            $national = $digits;
        } elseif ($len > 10) {
            $national = substr($digits, -10);
        } else {
            return null;
        }

        if (strlen($national) !== 10) {
            return null;
        }

        return '7'.$national;
    }

    public static function normalizeEmail(?string $email): ?string
    {
        if (!$email) {
            return null;
        }
        $s = mb_strtolower(trim((string) $email));

        return $s === '' ? null : $s;
    }
}
