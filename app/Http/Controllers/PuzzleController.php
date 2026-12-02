<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Puzzles\PuzzleRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PChess\Chess\Chess;
use PChess\Chess\Move;

final class PuzzleController extends Controller
{
    public function __construct(private readonly PuzzleRepository $puzzles) {}

    public function index(Request $request): View
    {
        $categories = $this->puzzles->categories();
        $category = (string) $request->query('theme', '');

        if ($category !== '' && ! isset($categories[$category])) {
            $category = '';
        }

        $page = max(1, (int) $request->query('page', 1));
        $solved = $this->solvedIds($request);

        return view('puzzles.index', [
            'categories' => $categories,
            'category' => $category,
            'puzzles' => $this->puzzles->paginate($category === '' ? null : $category, 24, $page),
            'total' => $this->puzzles->total(),
            'solvedCount' => $this->puzzles->solvedCount($solved),
            'solved' => $solved,
            'random' => $this->puzzles->random(),
        ]);
    }

    public function show(Request $request, string $id): View
    {
        $puzzle = $this->puzzles->find($id);

        abort_if($puzzle === null, 404);

        $solved = in_array($id, $this->solvedIds($request), true);
        $next = $this->puzzles->next($id);
        $chess = new Chess((string) $puzzle['fen']);
        $legalMoves = $this->legalMoves($chess);

        return view('puzzles.show', [
            'puzzle' => $puzzle,
            'solved' => $solved,
            'next' => $next,
            'legalMoves' => $legalMoves,
            'state' => [
                'id' => $id,
                'side' => $puzzle['side'],
                'solved' => $solved,
                'hint' => $puzzle['hint'],
                'moveUrl' => route('puzzles.move', $id),
                'revealUrl' => route('puzzles.reveal', $id),
                'nextUrl' => $next === null ? null : route('puzzles.show', $next['id']),
                'catalogUrl' => route('puzzles.index'),
                'legalMoves' => $legalMoves,
            ],
        ]);
    }

    public function move(Request $request, string $id): JsonResponse
    {
        $puzzle = $this->puzzles->find($id);

        abort_if($puzzle === null, 404);

        $data = $request->validate([
            'from' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'to' => ['required', 'string', 'regex:/^[a-h][1-8]$/'],
            'promotion' => ['nullable', 'string', 'in:q,r,b,n'],
        ]);

        try {
            $chess = new Chess((string) $puzzle['fen']);
        } catch (\Throwable) {
            return response()->json(['message' => 'Позиция задачи недоступна.'], 422);
        }

        $move = $chess->move([
            'from' => $data['from'],
            'to' => $data['to'],
            'promotion' => $data['promotion'] ?? null,
        ]);

        if ($move === null) {
            return response()->json([
                'correct' => false,
                'message' => 'Такой ход невозможен. Проверьте правила фигуры.',
                'hint' => $puzzle['hint'],
            ], 422);
        }

        $expected = (string) $puzzle['first_move'];
        $uci = $move->from.$move->to.($move->promotion ?? '');
        $matches = strlen($expected) > 4
            ? $move->from.$move->to === substr($expected, 0, 4)
            : $uci === $expected;

        if (! $matches) {
            return response()->json([
                'correct' => false,
                'message' => 'Ход по правилам возможен, но здесь есть более сильный.',
                'hint' => $puzzle['hint'],
            ]);
        }

        $solved = $this->solvedIds($request);
        $solved[] = $id;
        $request->session()->put('puzzles.solved', array_values(array_unique($solved)));

        $next = $this->puzzles->next($id);

        return response()->json([
            'correct' => true,
            'message' => 'Верно: '.$puzzle['first_san'],
            'board_html' => $this->solvedBoardHtml($puzzle),
            'first' => $this->firstFrame($puzzle),
            'frames' => $this->continuationFrames($puzzle),
            'line' => $puzzle['line_san'],
            'next_url' => $next === null ? null : route('puzzles.show', $next['id']),
            'solved_count' => $this->puzzles->solvedCount($this->solvedIds($request)),
        ]);
    }

    public function reveal(Request $request, string $id): JsonResponse
    {
        $puzzle = $this->puzzles->find($id);

        abort_if($puzzle === null, 404);

        try {
            $chess = new Chess((string) $puzzle['fen']);
        } catch (\Throwable) {
            return response()->json(['message' => 'Позиция задачи недоступна.'], 422);
        }

        $move = $this->applyUci($chess, (string) $puzzle['first_move']);

        if ($move === null) {
            return response()->json(['message' => 'Решение задачи недоступно.'], 422);
        }

        return response()->json([
            'correct' => false,
            'revealed' => true,
            'message' => 'Ответ: '.$puzzle['first_san'],
            'board_html' => $this->solvedBoardHtml($puzzle),
            'first' => $this->firstFrame($puzzle),
            'frames' => $this->continuationFrames($puzzle),
            'line' => $puzzle['line_san'],
        ]);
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

    /**
     * @param  array<string, mixed>  $puzzle
     * @return array{from: string, to: string, san: string}
     */
    private function firstFrame(array $puzzle): array
    {
        $first = (string) $puzzle['first_move'];

        return [
            'from' => substr($first, 0, 2),
            'to' => substr($first, 2, 2),
            'san' => (string) $puzzle['first_san'],
        ];
    }

    /**
     * Server-rendered board frames for playing the continuation on the board.
     *
     * @param  array<string, mixed>  $puzzle
     * @return array<int, array{from: string, to: string, san: string, board_html: string}>
     */
    private function continuationFrames(array $puzzle): array
    {
        try {
            $chess = new Chess((string) $puzzle['fen']);
        } catch (\Throwable) {
            return [];
        }

        if ($this->applyUci($chess, (string) $puzzle['first_move']) === null) {
            return [];
        }

        $frames = [];

        foreach (array_slice((array) $puzzle['solution'], 1) as $uci) {
            $move = $this->applyUci($chess, (string) $uci);

            if ($move === null) {
                break;
            }

            $frames[] = [
                'from' => $move->from,
                'to' => $move->to,
                'san' => (string) $move->san,
                'board_html' => view('components.chess.board', [
                    'fen' => $chess->fen(),
                    'orientation' => $puzzle['side'],
                    'interactive' => false,
                    'lastMove' => ['from' => $move->from, 'to' => $move->to],
                    'checkSquare' => null,
                ])->render(),
            ];
        }

        return $frames;
    }

    /**
     * @param  array<string, mixed>  $puzzle
     */
    private function solvedBoardHtml(array $puzzle): string
    {
        try {
            $chess = new Chess((string) $puzzle['fen']);
        } catch (\Throwable) {
            return '';
        }

        $move = $this->applyUci($chess, (string) $puzzle['first_move']);

        return view('components.chess.board', [
            'fen' => $chess->fen(),
            'orientation' => $puzzle['side'],
            'interactive' => false,
            'lastMove' => $move === null ? null : ['from' => $move->from, 'to' => $move->to],
            'checkSquare' => null,
        ])->render();
    }

    private function applyUci(Chess $chess, string $uci): ?Move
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

    /**
     * @return array<int, string>
     */
    private function solvedIds(Request $request): array
    {
        return array_values(array_filter(
            array_map('strval', (array) $request->session()->get('puzzles.solved', [])),
        ));
    }
}
