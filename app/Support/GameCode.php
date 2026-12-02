<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

final class GameCode
{
    public static function generate(): string
    {
        $alphabet = (string) config('chess.code_alphabet', '23456789ABCDEFGHJKLMNPQRSTUVWXYZ');
        $length = (int) config('chess.code_length', 6);
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    public static function normalize(?string $code): string
    {
        return Str::upper((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) $code));
    }

    public static function display(string $code): string
    {
        $code = self::normalize($code);

        if (strlen($code) === 6) {
            return substr($code, 0, 3).' '.substr($code, 3);
        }

        if (strlen($code) === 8) {
            return substr($code, 0, 4).' '.substr($code, 4);
        }

        return $code;
    }
}
