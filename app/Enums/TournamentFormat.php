<?php

declare(strict_types=1);

namespace App\Enums;

enum TournamentFormat: string
{
    case Swiss = 'swiss';
    case Knockout = 'knockout';

    public function label(): string
    {
        return match ($this) {
            self::Swiss => 'Швейцарская система',
            self::Knockout => 'Плей-офф (олимпийская система)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Swiss => 'Швейцарка',
            self::Knockout => 'Плей-офф',
        };
    }
}
