<?php

declare(strict_types=1);

namespace App\Enums;

enum GameStatus: string
{
    case Waiting = 'waiting';
    case Active = 'active';
    case Finished = 'finished';
    case Aborted = 'aborted';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Ожидание соперника',
            self::Active => 'Идёт партия',
            self::Finished => 'Партия завершена',
            self::Aborted => 'Партия отменена',
        };
    }

    public function isPlayable(): bool
    {
        return $this === self::Active;
    }
}
