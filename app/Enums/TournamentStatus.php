<?php

declare(strict_types=1);

namespace App\Enums;

enum TournamentStatus: string
{
    case Draft = 'draft';
    case Registration = 'registration';
    case Running = 'running';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Черновик',
            self::Registration => 'Регистрация',
            self::Running => 'Идёт турнир',
            self::Finished => 'Завершён',
        };
    }

    public function isRegistrationOpen(): bool
    {
        return $this === self::Registration;
    }
}
