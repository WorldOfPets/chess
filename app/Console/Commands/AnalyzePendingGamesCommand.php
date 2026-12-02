<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Services\Chess\MoveAnalysisService;
use Illuminate\Console\Command;

final class AnalyzePendingGamesCommand extends Command
{
    protected $signature = 'chess:analyze-pending {--limit=1 : Сколько партий разобрать за запуск} {--level=2 : Глубина анализа 1–5}';

    protected $description = 'Разбирает завершённые партии без сохранённой аналитики';

    public function handle(MoveAnalysisService $analysis): int
    {
        $limit = max(1, min(5, (int) $this->option('limit')));
        $level = max(1, min(5, (int) $this->option('level')));

        $games = Game::query()
            ->whereIn('status', [GameStatus::Finished, GameStatus::Aborted])
            ->whereHas('moves')
            ->whereDoesntHave('moveAnalyses')
            ->withCount('moves')
            ->orderBy('moves_count')
            ->limit($limit)
            ->get();

        if ($games->isEmpty()) {
            $this->info('Нет партий, ожидающих анализа.');

            return self::SUCCESS;
        }

        foreach ($games as $game) {
            try {
                $gameLevel = $game->moves_count > 40 ? 1 : $level;
                $rows = $analysis->analyze($game, $gameLevel);
                $this->info($game->code.': разобрано ходов — '.$rows->count().' (уровень '.$gameLevel.')');
            } catch (\Throwable $exception) {
                report($exception);
                $this->error($game->code.': '.$exception->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
