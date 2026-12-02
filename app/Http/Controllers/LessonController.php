<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\LessonProgress;
use App\Services\Lessons\LessonRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PChess\Chess\Chess;

final class LessonController extends Controller
{
    public function __construct(private readonly LessonRepository $lessons) {}

    public function index(Request $request): View
    {
        return view('lessons.index', [
            'tracks' => $this->lessons->tracks(),
            'progress' => $this->progressMap($request),
            'totalLessons' => $this->lessons->totalLessons(),
        ]);
    }

    public function show(Request $request, string $slug): View
    {
        $found = $this->lessons->find($slug);

        abort_if($found === null, 404);

        $lesson = $found['lesson'];
        $track = $found['track'];
        $progress = $this->progressFor($request, $slug);
        $lastIndex = max(0, count($lesson['steps']) - 1);
        $initialStep = (int) $request->query('step', $progress['last_step']);
        $initialStep = max(0, min($lastIndex, $initialStep));
        $trackLessons = $track['lessons'];
        $position = array_search($slug, array_column($trackLessons, 'slug'), true);
        $previous = $position !== false && $position > 0 ? $trackLessons[$position - 1] : null;
        $next = $position !== false && $position < count($trackLessons) - 1 ? $trackLessons[$position + 1] : null;

        $steps = [];

        foreach ($lesson['steps'] as $index => $step) {
            $chess = new Chess($step['fen']);
            $stepData = [
                'index' => $index,
                'type' => $step['type'],
                'title' => $step['title'],
                'text' => $step['text'],
                'hint' => $step['hint'],
                'fen' => $step['fen'],
                'side' => $chess->turn,
                'arrows' => $step['arrows'] ?? [],
                'highlights' => $step['highlights'] ?? [],
                'benefit' => $lesson['benefit'],
                'legal_moves' => $step['type'] === 'move' ? $this->legalMoves($chess) : [],
            ];

            if ($step['type'] === 'demo') {
                $stepData['demo'] = $this->demoFrames($step);
            }

            $steps[] = $stepData;
        }

        return view('lessons.show', [
            'track' => $track,
            'lesson' => $lesson,
            'totalLessons' => $this->lessons->totalLessons(),
            'lessonState' => [
                'slug' => $slug,
                'trackSlug' => $track['slug'],
                'title' => $lesson['title'],
                'benefit' => $lesson['benefit'],
                'previous' => $previous === null ? null : [
                    'title' => $previous['title'],
                    'url' => route('lessons.show', $previous['slug']),
                ],
                'next' => $next === null ? null : [
                    'title' => $next['title'],
                    'url' => route('lessons.show', $next['slug']),
                ],
                'initialStep' => $initialStep,
                'lastStep' => $lastIndex,
                'steps' => $steps,
                'progress' => $progress,
                'moveUrl' => route('lessons.move', $slug),
                'progressUrl' => route('lessons.progress', $slug),
                'catalogUrl' => route('lessons.index'),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array<int, array{fen: string, san: string, note: string, from: string, to: string}>
     */
    private function demoFrames(array $step): array
    {
        $chess = new Chess((string) $step['fen']);
        $frames = [];

        foreach ($step['line'] ?? [] as $ply) {
            $uci = is_array($ply) ? (string) ($ply['uci'] ?? '') : (string) $ply;
            $note = is_array($ply) ? (string) ($ply['note'] ?? '') : '';
            $move = $this->applyUci($chess, $uci);

            if ($move === null) {
                break;
            }

            $frames[] = [
                'fen' => $chess->fen(),
                'san' => (string) $move->san,
                'note' => $note,
                'from' => $move->from,
                'to' => $move->to,
            ];
        }

        return $frames;
    }

    public function move(Request $request, string $slug): JsonResponse
    {
        $found = $this->lessons->find($slug);

        abort_if($found === null, 404);

        $data = $request->validate([
            'step' => ['required', 'integer', 'min:0'],
            'from' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'to' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'promotion' => ['nullable', 'string', 'in:q,r,b,n'],
        ]);

        $lesson = $found['lesson'];
        $index = (int) $data['step'];
        $step = $lesson['steps'][$index] ?? null;

        if ($step === null || $step['type'] !== 'move') {
            return response()->json(['message' => 'Для этого шага ход не требуется.'], 422);
        }

        $chess = new Chess($step['fen']);
        $promotion = isset($data['promotion']) ? (string) $data['promotion'] : null;
        $move = $chess->move([
            'from' => $data['from'],
            'to' => $data['to'],
            'promotion' => $promotion,
        ]);

        if ($move === null) {
            return response()->json([
                'message' => 'Такой ход невозможен. Проверьте правила фигуры и попробуйте ещё раз.',
                'hint' => $step['hint'],
            ], 422);
        }

        $uci = $move->from.$move->to.($move->promotion ?? '');

        if (! in_array($uci, $step['expected'], true)) {
            return response()->json([
                'message' => 'Ход по правилам возможен, но в этом уроке нужен другой. Подумайте о цели задания.',
                'hint' => $step['hint'],
            ], 422);
        }

        $reply = null;

        if (! empty($step['reply'])) {
            $reply = $this->applyUci($chess, (string) $step['reply']);

            if ($reply === null) {
                report(new \RuntimeException('Lesson reply is illegal: '.$lesson['slug'].' step '.$index));
            }
        }

        $this->advanceProgress($request, $slug, $index, count($lesson['steps']));

        return response()->json([
            'ok' => true,
            'message' => $step['success'],
            'fen' => $chess->fen(),
            'move' => [
                'from' => $move->from,
                'to' => $move->to,
                'san' => (string) $move->san,
            ],
            'reply' => $reply === null ? null : [
                'from' => $reply->from,
                'to' => $reply->to,
                'san' => (string) $reply->san,
            ],
            'is_last' => $index >= count($lesson['steps']) - 1,
        ]);
    }

    public function progress(Request $request, string $slug): JsonResponse
    {
        $found = $this->lessons->find($slug);

        abort_if($found === null, 404);

        $data = $request->validate([
            'step' => ['required', 'integer', 'min:0'],
        ]);

        $lesson = $found['lesson'];
        $index = min((int) $data['step'], count($lesson['steps']) - 1);
        $state = $this->advanceProgress($request, $slug, $index, count($lesson['steps']));

        return response()->json([
            'ok' => true,
            'last_step' => $state['last_step'],
            'completed' => $state['completed'],
        ]);
    }

    /**
     * @return array{last_step: int, completed: bool}
     */
    private function progressFor(Request $request, string $slug): array
    {
        $user = $request->user();

        if ($user !== null) {
            $progress = LessonProgress::query()
                ->where('user_id', $user->id)
                ->where('lesson_slug', $slug)
                ->first();

            return [
                'last_step' => (int) ($progress?->last_step ?? 0),
                'completed' => (bool) ($progress?->completed ?? false),
            ];
        }

        $all = (array) $request->session()->get('lessons.progress', []);
        $entry = (array) ($all[$slug] ?? []);

        return [
            'last_step' => (int) ($entry['last_step'] ?? 0),
            'completed' => (bool) ($entry['completed'] ?? false),
        ];
    }

    /**
     * @return array<string, array{last_step: int, completed: bool}>
     */
    private function progressMap(Request $request): array
    {
        $user = $request->user();

        if ($user !== null) {
            return LessonProgress::query()
                ->where('user_id', $user->id)
                ->get()
                ->mapWithKeys(static fn (LessonProgress $progress): array => [
                    $progress->lesson_slug => [
                        'last_step' => $progress->last_step,
                        'completed' => $progress->completed,
                    ],
                ])
                ->all();
        }

        return (array) $request->session()->get('lessons.progress', []);
    }

    /**
     * @return array{last_step: int, completed: bool}
     */
    private function advanceProgress(Request $request, string $slug, int $step, int $totalSteps): array
    {
        $nextStep = min($step + 1, max(0, $totalSteps - 1));
        $completed = $step >= $totalSteps - 1;
        $user = $request->user();

        if ($user !== null) {
            $progress = LessonProgress::query()->firstOrCreate(
                ['user_id' => $user->id, 'lesson_slug' => $slug],
                ['last_step' => 0, 'completed_steps' => 0, 'completed' => false],
            );

            $progress->last_step = max($progress->last_step, $nextStep);
            $progress->completed_steps = max($progress->completed_steps, min($step + 1, $totalSteps));
            $progress->completed = $progress->completed || $completed;

            if ($progress->completed && $progress->completed_at === null) {
                $progress->completed_at = now();
            }

            $progress->save();

            return ['last_step' => $progress->last_step, 'completed' => $progress->completed];
        }

        $all = (array) $request->session()->get('lessons.progress', []);
        $current = (array) ($all[$slug] ?? []);
        $state = [
            'last_step' => max((int) ($current['last_step'] ?? 0), $nextStep),
            'completed_steps' => max((int) ($current['completed_steps'] ?? 0), min($step + 1, $totalSteps)),
            'completed' => (bool) ($current['completed'] ?? false) || $completed,
        ];
        $all[$slug] = $state;
        $request->session()->put('lessons.progress', $all);

        return ['last_step' => $state['last_step'], 'completed' => $state['completed']];
    }

    /**
     * @return array<string, array<int, array{to: string, promotion: string|null}>>
     */
    private function legalMoves(Chess $chess): array
    {
        $moves = [];

        foreach ($chess->moves() as $move) {
            $moves[$move->from][] = [
                'to' => $move->to,
                'promotion' => $move->promotion,
            ];
        }

        return $moves;
    }

    private function applyUci(Chess $chess, string $uci): ?object
    {
        if (strlen($uci) < 4) {
            return null;
        }

        return $chess->move([
            'from' => substr($uci, 0, 2),
            'to' => substr($uci, 2, 2),
            'promotion' => strlen($uci) > 4 ? substr($uci, 4, 1) : null,
        ]);
    }
}
