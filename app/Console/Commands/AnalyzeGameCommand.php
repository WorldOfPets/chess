<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Game;
use App\Services\Chess\MoveAnalysisService;
use Illuminate\Console\Command;

final class AnalyzeGameCommand extends Command
{
    protected $signature = 'chess:analyze-game {code : Код партии} {--level=2 : Глубина/уровень анализа 1–5}';

    protected $description = 'Разбирает партию и сохраняет оценку каждого хода';

    public function handle(MoveAnalysisService $analysis): int
    {
        $code = strtoupper(trim((string) $this->argument('code')));
        $game = Game::query()->where('code', $code)->first();

        if ($game === null) {
            $this->error('Партия '.$code.' не найдена.');

            return self::FAILURE;
        }

        $level = max(1, min(5, (int) $this->option('level')));
        $rows = $analysis->analyze($game, $level);

        $counts = $rows->countBy('classification');

        $this->info('Партия '.$code.' разобрана: '.$rows->count().' ходов.');
        $this->line('Лучших: '.($counts['best'] ?? 0).', хороших: '.($counts['good'] ?? 0)
            .', неточностей: '.($counts['inaccuracy'] ?? 0)
            .', ошибок: '.($counts['mistake'] ?? 0)
            .', зевков: '.($counts['blunder'] ?? 0).'.');

        return self::SUCCESS;
    }
}
