<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class IdentityNormalizer
{
    public function email(?string $email): ?string
    {
        if ($email === null || trim($email) === '') {
            return null;
        }

        return mb_strtolower(trim($email), 'UTF-8');
    }

    public function phone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $phone = strtr(trim($phone), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $digits = preg_replace('/\D+/', '', $phone);

        if (str_starts_with($digits, '0020')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '01')) {
            $digits = '20'.substr($digits, 1);
        }

        if (! preg_match('/^20(10|11|12|15)\d{8}$/', $digits)) {
            throw ValidationException::withMessages([
                'phone' => ['Enter a valid Egyptian mobile number.'],
            ]);
        }

        return '+'.$digits;
    }
}
