<?php

declare(strict_types=1);

namespace App\Enums;

enum GameType: string
{
    case Bot = 'bot';
    case Online = 'online';
    case Tournament = 'tournament';

    public function label(): string
    {
        return match ($this) {
            self::Bot => 'Против бота',
            self::Online => 'С другом',
            self::Tournament => 'Турнир',
        };
    }
}
