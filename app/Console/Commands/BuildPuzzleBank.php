<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Puzzles\PuzzleFactory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

final class BuildPuzzleBank extends Command
{
    protected $signature = 'puzzles:build
        {--refresh : Download the CC0 Lichess sample again}';

    protected $description = 'Build the local puzzle bank from the CC0 Lichess sample';

    /** @var array<string, string> */
    private const SOURCES = [
        'easy' => 'https://raw.githubusercontent.com/BucciMobile/SchachKenner/main/data/puzzles/easy.json',
        'medium' => 'https://raw.githubusercontent.com/BucciMobile/SchachKenner/main/data/puzzles/medium.json',
        'hard' => 'https://raw.githubusercontent.com/BucciMobile/SchachKenner/main/data/puzzles/hard.json',
    ];

    /** @var array<string, int> */
    private const QUOTAS = [
        'opening' => 12,
        'middlegame' => 22,
        'tactics' => 26,
        'defense' => 10,
        'mate' => 18,
        'endgame' => 12,
    ];

    public function handle(PuzzleFactory $factory): int
    {
        $limit = array_sum(self::QUOTAS);
        $candidates = [];

        foreach (self::SOURCES as $level => $url) {
            $source = $this->loadSource($level, $url);

            if ($source === null) {
                $this->error("Не удалось прочитать источник {$level}.");

                return self::FAILURE;
            }

            foreach ($source['puzzles'] ?? [] as $id => $entry) {
                if (! is_array($entry)) {
                    continue;
                }

                $puzzle = $factory->fromLichessSample((string) $id, $entry);

                if ($puzzle === null || $puzzle['rating'] > 2200) {
                    continue;
                }

                $candidates[$puzzle['id']] = $puzzle;
            }

            $this->line("{$level}: ".count($candidates).' кандидатов');
        }

        $selected = $this->select($candidates, $limit);

        if (count($selected) < $limit) {
            $this->warn('Найдено меньше задач, чем запрошено: '.count($selected));
        }

        $path = resource_path('puzzles/bank.json');
        File::ensureDirectoryExists(dirname($path));

        $json = json_encode($selected, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($json === false || file_put_contents($path, $json.PHP_EOL) === false) {
            $this->error('Не удалось записать '.$path);

            return self::FAILURE;
        }

        $counts = [];

        foreach ($selected as $puzzle) {
            $counts[$puzzle['category']] = ($counts[$puzzle['category']] ?? 0) + 1;
        }

        $this->info('Записано '.count($selected).' задач в '.$path);

        foreach ($counts as $category => $count) {
            $this->line("  {$category}: {$count}");
        }

        Cache::forget('puzzles:total:v1');
        Cache::forget('puzzles:category-counts:v1');

        return self::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadSource(string $level, string $url): ?array
    {
        $path = storage_path("app/puzzles/source-{$level}.json");

        if (! $this->option('refresh') && is_file($path)) {
            $cached = json_decode((string) file_get_contents($path), true);

            if (is_array($cached)) {
                return $cached;
            }
        }

        $this->line("Загружаю {$level}...");
        $response = Http::withHeaders(['User-Agent' => 'GambitLocal/1.0'])
            ->timeout(30)
            ->get($url);

        if (! $response->successful()) {
            if (is_file($path)) {
                $cached = json_decode((string) file_get_contents($path), true);

                return is_array($cached) ? $cached : null;
            }

            return null;
        }

        File::ensureDirectoryExists(dirname($path));
        file_put_contents($path, $response->body());

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, array<string, mixed>>  $candidates
     * @return array<int, array<string, mixed>>
     */
    private function select(array $candidates, int $limit): array
    {
        $groups = [];

        foreach ($candidates as $puzzle) {
            $groups[$puzzle['category']][] = $puzzle;
        }

        foreach ($groups as &$group) {
            usort($group, static fn (array $a, array $b): int => $a['rating'] <=> $b['rating']);
        }
        unset($group);

        $selected = [];

        foreach (self::QUOTAS as $category => $quota) {
            $pool = $groups[$category] ?? [];
            $take = min($quota, count($pool));

            if ($take === 0) {
                continue;
            }

            for ($index = 0; $index < $take; $index++) {
                $position = $take === 1
                    ? 0
                    : (int) round($index * (count($pool) - 1) / ($take - 1));

                $puzzle = $pool[$position];
                $selected[$puzzle['id']] = $puzzle;
            }
        }

        if (count($selected) < $limit) {
            $remaining = array_values(array_filter(
                $candidates,
                static fn (array $puzzle): bool => ! isset($selected[$puzzle['id']]),
            ));
            usort($remaining, static fn (array $a, array $b): int => $a['rating'] <=> $b['rating']);

            foreach ($remaining as $puzzle) {
                if (count($selected) >= $limit) {
                    break;
                }

                $selected[$puzzle['id']] = $puzzle;
            }
        }

        $result = array_values($selected);

        usort($result, static function (array $a, array $b): int {
            $order = array_flip(array_keys(self::QUOTAS));

            return [$order[$a['category']] ?? 99, $a['rating'], $a['id']]
                <=> [$order[$b['category']] ?? 99, $b['rating'], $b['id']];
        });

        foreach ($result as $index => &$puzzle) {
            $puzzle['number'] = $index + 1;
        }
        unset($puzzle);

        return $result;
    }
}
