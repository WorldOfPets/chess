<?php

declare(strict_types=1);

namespace App\Services\Puzzles;

use App\Models\Puzzle;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

final class PuzzleRepository
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $puzzles = null;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $byId = null;

    private ?bool $database = null;

    public function __construct(private readonly PuzzleFactory $factory) {}

    /**
     * JSON fallback used on a fresh installation and in tests.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        if ($this->puzzles !== null) {
            return $this->puzzles;
        }

        $path = resource_path('puzzles/bank.json');

        if (! is_file($path)) {
            return $this->puzzles = [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (! is_array($data)) {
            return $this->puzzles = [];
        }

        $puzzles = array_values(array_filter($data, static fn (mixed $puzzle): bool => is_array($puzzle) && isset($puzzle['id'], $puzzle['fen'])));

        usort($puzzles, static fn (array $a, array $b): int => ((int) ($a['number'] ?? 0)) <=> ((int) ($b['number'] ?? 0)));

        return $this->puzzles = $puzzles;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function byId(): array
    {
        if ($this->byId !== null) {
            return $this->byId;
        }

        $this->byId = [];

        foreach ($this->all() as $puzzle) {
            $this->byId[(string) $puzzle['id']] = $puzzle;
        }

        return $this->byId;
    }

    public function usesDatabase(): bool
    {
        if ($this->database !== null) {
            return $this->database;
        }

        return $this->database = Schema::hasTable('puzzles') && Puzzle::query()->limit(1)->exists();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id): ?array
    {
        if ($this->usesDatabase()) {
            $row = Puzzle::query()->where('puzzle_id', $id)->first();

            return $row === null ? null : $this->normalizeRow($row);
        }

        return $this->byId()[$id] ?? null;
    }

    /**
     * @return array<string, int>
     */
    private function categoryCounts(): array
    {
        return Puzzle::query()
            ->select('category')
            ->selectRaw('count(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->all();
    }

    /**
     * @return array<string, array{label: string, count: int}>
     */
    public function categories(): array
    {
        if ($this->usesDatabase()) {
            $counts = app()->isProduction()
                ? Cache::remember(
                    'puzzles:category-counts:v1',
                    now()->addHour(),
                    fn (): array => $this->categoryCounts(),
                )
                : $this->categoryCounts();
        } else {
            $counts = [];

            foreach ($this->all() as $puzzle) {
                $category = (string) ($puzzle['category'] ?? '');

                if ($category !== '') {
                    $counts[$category] = ($counts[$category] ?? 0) + 1;
                }
            }
        }

        $categories = [];

        foreach (PuzzleFactory::CATEGORY_LABELS as $key => $label) {
            $count = (int) ($counts[$key] ?? 0);

            if ($count > 0) {
                $categories[$key] = ['label' => $label, 'count' => $count];
            }
        }

        return $categories;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function filter(?string $category): array
    {
        if ($category === null || $category === '') {
            return $this->all();
        }

        return array_values(array_filter(
            $this->all(),
            static fn (array $puzzle): bool => ($puzzle['category'] ?? '') === $category,
        ));
    }

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(?string $category, int $perPage, int $page): LengthAwarePaginator
    {
        if ($this->usesDatabase()) {
            $query = Puzzle::query()
                ->orderBy('category_order')
                ->orderBy('rating')
                ->orderBy('id');

            if ($category !== null && $category !== '') {
                $query->where('category', $category);
            }

            $total = $category !== null && $category !== ''
                ? (int) ($this->categories()[$category]['count'] ?? 0)
                : $this->total();

            $paginator = new LengthAwarePaginator(
                $query->forPage($page, $perPage)->get(),
                $total,
                $perPage,
                $page,
                [
                    'path' => route('puzzles.index'),
                    'query' => $category === null || $category === '' ? [] : ['theme' => $category],
                ],
            );

            $paginator->setCollection($paginator->getCollection()->map(fn (Puzzle $puzzle): array => [
                'id' => $puzzle->puzzle_id,
                'number' => $puzzle->id,
                'title' => $puzzle->title,
                'category' => $puzzle->category,
                'category_label' => PuzzleFactory::CATEGORY_LABELS[$puzzle->category] ?? $puzzle->category,
                'difficulty' => $puzzle->difficulty,
                'rating' => $puzzle->rating,
            ]));

            return $paginator;
        }

        $filtered = $this->filter($category);
        $total = count($filtered);
        $items = array_slice($filtered, ($page - 1) * $perPage, $perPage);

        return new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            [
                'path' => route('puzzles.index'),
                'query' => $category === null || $category === '' ? [] : ['theme' => $category],
            ],
        );
    }

    public function total(): int
    {
        if (! $this->usesDatabase()) {
            return count($this->all());
        }

        if (! app()->isProduction()) {
            return Puzzle::query()->count();
        }

        return Cache::remember(
            'puzzles:total:v1',
            now()->addHour(),
            static fn (): int => Puzzle::query()->count(),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function next(string $id): ?array
    {
        if ($this->usesDatabase()) {
            $row = Puzzle::query()->where('puzzle_id', $id)->first();

            if ($row === null) {
                return null;
            }

            $next = Puzzle::query()->where('id', '>', $row->id)->orderBy('id')->first()
                ?? Puzzle::query()->orderBy('id')->first();

            return $next === null ? null : $this->normalizeRow($next);
        }

        $puzzles = $this->all();

        if ($puzzles === []) {
            return null;
        }

        foreach ($puzzles as $index => $puzzle) {
            if ((string) $puzzle['id'] === $id) {
                return $puzzles[($index + 1) % count($puzzles)];
            }
        }

        return $puzzles[0];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function random(): ?array
    {
        if ($this->usesDatabase()) {
            $max = (int) Puzzle::query()->max('id');

            if ($max < 1) {
                return null;
            }

            $row = Puzzle::query()->where('id', '>=', random_int(1, $max))->orderBy('id')->first()
                ?? Puzzle::query()->orderBy('id')->first();

            return $row === null ? null : $this->normalizeRow($row);
        }

        $puzzles = $this->all();

        return $puzzles === [] ? null : $puzzles[array_rand($puzzles)];
    }

    /**
     * @param  array<int, string>  $solved
     */
    public function solvedCount(array $solved): int
    {
        if ($solved === []) {
            return 0;
        }

        if ($this->usesDatabase()) {
            return Puzzle::query()->whereIn('puzzle_id', $solved)->count();
        }

        return count($this->solvedIn($solved));
    }

    /**
     * @param  array<int, string>  $solved
     * @return array<int, string>
     */
    public function solvedIn(array $solved): array
    {
        return array_values(array_intersect($solved, array_column($this->all(), 'id')));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeRow(Puzzle $row): ?array
    {
        $solution = preg_split('/\s+/', trim((string) $row->solution)) ?: [];
        $entry = [
            'fen' => $row->fen,
            'moves' => array_merge([$row->setup_move], array_values(array_filter($solution))),
            'rating' => $row->rating,
            'themes' => $row->themes,
            'gameUrl' => $row->game_url,
        ];

        $puzzle = $this->factory->fromLichessSample((string) $row->puzzle_id, $entry);

        if ($puzzle === null) {
            return null;
        }

        $puzzle['number'] = (int) $row->id;
        $puzzle['category'] = $row->category;
        $puzzle['category_label'] = PuzzleFactory::CATEGORY_LABELS[$row->category] ?? $row->category;
        $puzzle['title'] = $row->title;
        $puzzle['difficulty'] = $row->difficulty;
        $puzzle['hint'] = $row->hint;
        $puzzle['rating'] = (int) $row->rating;

        return $puzzle;
    }
}
