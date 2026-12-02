<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\GameFinished;
use App\Services\Tournaments\TournamentService;

final class RecordTournamentResult
{
    public function __construct(private readonly TournamentService $tournaments) {}

    public function handle(GameFinished $event): void
    {
        if ($event->game->tournament_id === null) {
            return;
        }

        $this->tournaments->recordGameResult($event->game);
    }
}
