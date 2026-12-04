<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Puzzle;
use App\Services\Puzzles\PuzzleFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class ImportLichessPuzzles extends Command
{
    protected $signature = 'puzzles:import-lichess
        {--csv= : Путь к распакованному lichess_db_puzzle.csv}
        {--limit=0 : Импортировать только первые N задач}
        {--fresh : Очистить таблицу перед импортом}';

    protected $description = 'Импортировать полный датасет Lichess Puzzles в таблицу puzzles';

    public function handle(PuzzleFactory $factory): int
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $path = (string) ($this->option('csv') ?: storage_path('app/puzzles/lichess_db_puzzle.csv'));

        if (! is_file($path)) {
            $this->error('CSV не найден: '.$path);
            $this->line('Скачайте и распакуйте lichess_db_puzzle.csv.zst в storage/app/puzzles/.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            Puzzle::query()->truncate();
            $this->line('Таблица puzzles очищена.');
        }

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA journal_mode=WAL');
            DB::statement('PRAGMA synchronous=NORMAL');
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            $this->error('Не удалось открыть CSV.');

            return self::FAILURE;
        }

        $header = fgetcsv($handle);
        $header = array_map(static fn (mixed $value): string => trim((string) $value), is_array($header) ? $header : []);
        $columns = array_flip($header);

        foreach (['PuzzleId', 'FEN', 'Moves', 'Rating', 'Themes', 'GameUrl'] as $required) {
            if (! isset($columns[$required])) {
                fclose($handle);
                $this->error("В CSV нет колонки {$required}.");

                return self::FAILURE;
            }
        }

        $limit = max(0, (int) $this->option('limit'));
        $order = array_flip(array_keys(PuzzleFactory::CATEGORY_LABELS));
        $batch = [];
        $imported = 0;
        $skipped = 0;
        $read = 0;
        $batchSize = 500;

        DB::beginTransaction();

        while (($row = fgetcsv($handle)) !== false) {
            $read++;

            $id = trim((string) ($row[$columns['PuzzleId']] ?? ''));
            $fen = trim((string) ($row[$columns['FEN']] ?? ''));
            $movesRaw = trim((string) ($row[$columns['Moves']] ?? ''));
            $rating = (int) ($row[$columns['Rating']] ?? 0);

            if ($id === '' || $fen === '' || $rating <= 0) {
                $skipped++;

                continue;
            }

            $moves = preg_split('/\s+/', $movesRaw) ?: [];

            if (count($moves) < 2) {
                $skipped++;

                continue;
            }

            $meta = $factory->metadata($fen, (string) ($row[$columns['Themes']] ?? ''), $rating);
            $turn = explode(' ', $fen)[1] ?? 'w';
            $gameUrl = trim((string) ($row[$columns['GameUrl']] ?? ''));

            $batch[] = [
                'puzzle_id' => $id,
                'fen' => $fen,
                'setup_move' => (string) $moves[0],
                'solution' => implode(' ', array_slice($moves, 1)),
                'rating' => $rating,
                'themes' => implode(' ', $meta['themes']),
                'category' => $meta['category'],
                'category_order' => $order[$meta['category']] ?? 99,
                'title' => $meta['title'],
                'difficulty' => $meta['difficulty'],
                'hint' => $meta['hint'],
                'side' => $turn === 'w' ? 'b' : 'w',
                'source' => 'https://lichess.org/training/'.$id,
                'game_url' => $gameUrl !== '' ? $gameUrl : null,
            ];

            if (count($batch) >= $batchSize) {
                $imported += DB::table('puzzles')->insertOrIgnore($batch);
                $batch = [];

                if ($imported % 20000 < $batchSize) {
                    DB::commit();
                    DB::beginTransaction();
                    $this->line("Импортировано: {$imported}, прочитано: {$read}");
                }
            }

            if ($limit > 0 && $read >= $limit) {
                break;
            }
        }

        if ($batch !== []) {
            $imported += DB::table('puzzles')->insertOrIgnore($batch);
        }

        DB::commit();
        fclose($handle);

        $this->info("Готово. Импортировано {$imported}, пропущено {$skipped}, прочитано {$read}.");
        $this->line('Всего в таблице: '.Puzzle::query()->count());

        Cache::forget('puzzles:total:v1');
        Cache::forget('puzzles:category-counts:v1');

        return self::SUCCESS;
    }
}
