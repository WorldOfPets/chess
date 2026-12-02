<?php

declare(strict_types=1);

namespace App\Services\Lessons;

use PChess\Chess\Chess;

final class LessonRepository
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $tracks = null;

    /** @var array<string, array{track: array<string, mixed>, lesson: array<string, mixed>}>|null */
    private ?array $lessons = null;

    /** @var array<string, mixed>|null */
    private ?array $enrichment = null;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function tracks(): array
    {
        if ($this->tracks !== null) {
            return $this->tracks;
        }

        $tracks = [];

        foreach (glob(resource_path('lessons/*.php')) ?: [] as $file) {
            if (str_ends_with($file, 'enrichment.php')) {
                continue;
            }

            $track = require $file;

            if (is_array($track) && isset($track['slug'], $track['lessons'])) {
                $track['lessons'] = array_map(
                    fn (array $lesson): array => $this->enrichLesson($track, $lesson),
                    $track['lessons'],
                );
                $tracks[] = $track;
            }
        }

        usort($tracks, static fn (array $a, array $b): int => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));

        return $this->tracks = $tracks;
    }

    /**
     * @param  array<string, mixed>  $track
     * @param  array<string, mixed>  $lesson
     * @return array<string, mixed>
     */
    private function enrichLesson(array $track, array $lesson): array
    {
        $enrichment = $this->enrichment();
        $slug = (string) $lesson['slug'];
        $trackSlug = (string) $track['slug'];
        $trackBenefit = (string) ($enrichment['track_defaults'][$trackSlug]['benefit'] ?? 'Урок даёт практический навык, который можно сразу проверить на доске.');
        $lessonBenefit = (string) ($enrichment['lessons'][$slug]['benefit'] ?? trim(($lesson['summary'] ?? '').' '.$trackBenefit));

        $lesson['benefit'] = $lessonBenefit;
        $lesson['summary'] = $lesson['summary'] ?? '';
        $steps = $lesson['steps'];

        $demo = $enrichment['lessons'][$slug]['demo'] ?? null;
        $demo ??= $this->demoFromMoveStep($steps);
        $demo ??= $enrichment['track_defaults'][$trackSlug]['demo'] ?? null;

        $line = [];

        if (is_array($demo) && ! empty($demo['line'])) {
            $line = array_map(
                static fn (mixed $ply): array => is_array($ply)
                    ? ['uci' => (string) ($ply['uci'] ?? ''), 'note' => (string) ($ply['note'] ?? '')]
                    : ['uci' => (string) $ply, 'note' => ''],
                $demo['line'],
            );
            $line = array_values(array_filter($line, static fn (array $ply): bool => strlen($ply['uci']) >= 4));

            if ($line !== []) {
                $steps[] = [
                    'type' => 'demo',
                    'title' => 'Продолжение',
                    'text' => 'Посмотрите, как этот приём работает в партии. Ходы появляются с пояснениями; кнопка «Пауза» оставляет пояснение на экране.',
                    'hint' => 'Следите не только за своим ходом, но и за ответами соперника.',
                    'fen' => $demo['fen'],
                    'line' => $line,
                ];
            }
        }

        $finalFen = is_array($demo) && ! empty($demo['fen']) ? $this->fenAfterLine((string) $demo['fen'], $line) : ($steps[array_key_last($steps)]['fen'] ?? null);
        $benefitText = $lessonBenefit;

        $steps[] = [
            'type' => 'explain',
            'title' => 'Что это даёт',
            'text' => $benefitText,
            'hint' => 'Сформулируйте одной фразой, какую проблему решает этот приём.',
            'fen' => $finalFen ?? $steps[array_key_last($steps)]['fen'],
            'arrows' => [],
            'highlights' => [],
        ];

        $lesson['steps'] = $steps;

        return $lesson;
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @return array{fen: string, line: array<int, array{uci: string, note: string}>}|null
     */
    private function demoFromMoveStep(array $steps): ?array
    {
        $moveSteps = array_values(array_filter($steps, static fn (array $step): bool => ($step['type'] ?? null) === 'move'));

        if ($moveSteps === []) {
            return null;
        }

        $step = $moveSteps[array_key_last($moveSteps)];
        $expected = (array) ($step['expected'] ?? []);

        if ($expected === [] || in_array($expected[0], ['e2e4', 'd2d4', 'g1f3'], true)) {
            return null;
        }

        $line = [['uci' => (string) $expected[0], 'note' => 'Ключевой ход урока.']];
        $replies = is_array($step['reply'] ?? null) ? $step['reply'] : [$step['reply'] ?? null];

        foreach ($replies as $reply) {
            if (is_string($reply) && strlen($reply) >= 4) {
                $line[] = ['uci' => $reply, 'note' => 'Ответ соперника.'];
            }
        }

        return ['fen' => (string) $step['fen'], 'line' => $line];
    }

    /**
     * @param  array<int, array{uci: string, note: string}>  $line
     */
    private function fenAfterLine(string $fen, array $line): string
    {
        $chess = new Chess($fen);

        foreach ($line as $ply) {
            $uci = $ply['uci'];
            $move = $chess->move([
                'from' => substr($uci, 0, 2),
                'to' => substr($uci, 2, 2),
                'promotion' => strlen($uci) > 4 ? substr($uci, 4, 1) : null,
            ]);

            if ($move === null) {
                break;
            }
        }

        return $chess->fen();
    }

    /**
     * @return array<string, mixed>
     */
    private function enrichment(): array
    {
        if ($this->enrichment !== null) {
            return $this->enrichment;
        }

        $file = resource_path('lessons/enrichment.php');

        if (! is_file($file)) {
            return $this->enrichment = [];
        }

        $data = require $file;

        return $this->enrichment = is_array($data) ? $data : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function track(string $slug): ?array
    {
        foreach ($this->tracks() as $track) {
            if ($track['slug'] === $slug) {
                return $track;
            }
        }

        return null;
    }

    /**
     * @return array{track: array<string, mixed>, lesson: array<string, mixed>}|null
     */
    public function find(string $slug): ?array
    {
        if ($this->lessons === null) {
            $this->lessons = [];

            foreach ($this->tracks() as $track) {
                foreach ($track['lessons'] as $lesson) {
                    $this->lessons[$lesson['slug']] = [
                        'track' => $track,
                        'lesson' => $lesson,
                    ];
                }
            }
        }

        return $this->lessons[$slug] ?? null;
    }

    /**
     * @return array<int, array{track: array<string, mixed>, lesson: array<string, mixed>}>
     */
    public function allLessons(): array
    {
        $all = [];

        foreach ($this->tracks() as $track) {
            foreach ($track['lessons'] as $lesson) {
                $all[] = ['track' => $track, 'lesson' => $lesson];
            }
        }

        return $all;
    }

    public function totalLessons(): int
    {
        return count($this->allLessons());
    }
}
