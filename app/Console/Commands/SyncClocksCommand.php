<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\Tournament;
use App\Services\Chess\GamePlayService;
use App\Services\Tournaments\TournamentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SyncClocksCommand extends Command
{
    protected $signature = 'chess:sync-clocks';

    protected $description = 'Фиксирует просроченное время в идущих партиях';

    public function handle(GamePlayService $play, TournamentService $tournaments): int
    {
        $expiredWaiting = Game::query()
            ->where('status', GameStatus::Waiting)
            ->where('created_at', '<', now()->subDay())
            ->update([
                'status' => GameStatus::Aborted,
                'result' => null,
                'result_reason' => Game::REASON_EXPIRED,
                'draw_offer_by' => null,
                'last_move_at' => null,
                'last_move_at_ms' => null,
                'finished_at' => now(),
                'version' => DB::raw('version + 1'),
                'updated_at' => now(),
            ]);

        $finished = 0;

        Game::query()
            ->where('status', GameStatus::Active)
            ->whereNotNull('last_move_at_ms')
            ->chunkById(100, function ($games) use ($play, &$finished): void {
                foreach ($games as $game) {
                    $play->syncClock($game);

                    if ($game->isFinished()) {
                        $finished++;
                    }
                }
            });

        $botMoves = 0;

        Tournament::query()
            ->where('status', 'running')
            ->each(function (Tournament $tournament) use ($play, $tournaments, &$botMoves): void {
                $games = $tournament->games()
                    ->where('status', GameStatus::Active)
                    ->with(['white', 'black'])
                    ->get();

                foreach ($games as $game) {
                    $botSide = $game->autoBotSide();

                    if (
                        $botSide !== null
                        && $game->turn === $botSide
                        && $game->last_move_at !== null
                        && $game->last_move_at->lt(now()->subSeconds(10))
                    ) {
                        $play->makeBotMove($game);
                        $botMoves++;
                    }
                }

                if ($tournament->isKnockout()) {
                    $tournaments->autoAdvanceKnockout($tournament);

                    return;
                }

                $tournaments->autoPlayBotGames($tournament);
            });

        $this->info('Завершено по времени: '.$finished.'; истекло ожиданий: '.$expiredWaiting.'; ходов ботов: '.$botMoves.'.');

        return self::SUCCESS;
    }
}
