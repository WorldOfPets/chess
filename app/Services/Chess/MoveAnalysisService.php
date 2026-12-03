<?php

declare(strict_types=1);

namespace App\Services\Chess;

use App\Models\Game;
use App\Models\GameMoveAnalysis;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PChess\Chess\Chess;

final class MoveAnalysisService
{
    public function __construct(private readonly BotEngine $engine) {}

    /**
     * @return Collection<int, GameMoveAnalysis>
     */
    public function analyze(Game $game, int $level = 2): Collection
    {
        $level = max(1, min(5, $level));
        $moves = $game->moves()->orderBy('ply')->get();
        $chess = new Chess($game->initial_fen);
        $now = now();
        $rows = [];

        foreach ($moves as $move) {
            $fen = $chess->fen();
            $analysis = $this->engine->analyze($fen, $level);
            $actual = $chess->move([
                'from' => $move->from_square,
                'to' => $move->to_square,
                'promotion' => $move->promotion,
            ]);

            if ($actual === null) {
                break;
            }

            $actualUci = $move->from_square.$move->to_square.($move->promotion ?? '');
            $bestScore = $this->normaliseScore($analysis['score'] ?? null);
            $actualScore = $this->normaliseScore($analysis['moves'][$actualUci] ?? null);
            $loss = $bestScore !== null && $actualScore !== null
                ? min(2000, max(0, $bestScore - $actualScore))
                : null;

            $rows[] = [
                'game_id' => $game->id,
                'ply' => $move->ply,
                'side' => $move->side,
                'san' => $move->san,
                'uci' => $actualUci,
                'classification' => $this->classify($loss),
                'eval_before' => $bestScore === null
                    ? null
                    : ($move->side === 'w' ? $bestScore : -$bestScore),
                'eval_after' => $actualScore === null
                    ? null
                    : ($move->side === 'w' ? $actualScore : -$actualScore),
                'centipawn_loss' => $loss,
                'best_move_uci' => $analysis === null
                    ? null
                    : $analysis['move']->from.$analysis['move']->to.($analysis['move']->promotion ?? ''),
                'best_move_san' => $analysis === null ? null : (string) $analysis['move']->san,
                'depth' => (int) (config("chess.bots.$level.depth") ?? 2),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($game, $rows): void {
            GameMoveAnalysis::query()->where('game_id', $game->id)->delete();

            if ($rows !== []) {
                // SQLite caps a statement at 999 bound variables; 50 rows × 14 columns stays well below it.
                foreach (array_chunk($rows, 50) as $chunk) {
                    GameMoveAnalysis::query()->insert($chunk);
                }
            }
        });

        return GameMoveAnalysis::query()
            ->where('game_id', $game->id)
            ->orderBy('ply')
            ->get();
    }

    /**
     * @return array<int, array{before: string, after: string}>
     */
    public function positions(Game $game): array
    {
        $chess = new Chess($game->initial_fen);
        $positions = [];

        foreach ($game->moves()->orderBy('ply')->get(['ply', 'from_square', 'to_square', 'promotion']) as $move) {
            $before = $chess->fen();
            $applied = $chess->move([
                'from' => $move->from_square,
                'to' => $move->to_square,
                'promotion' => $move->promotion,
            ]);

            if ($applied === null) {
                break;
            }

            $positions[(int) $move->ply] = [
                'before' => $before,
                'after' => $chess->fen(),
            ];
        }

        return $positions;
    }

    private function classify(?int $loss): string
    {
        if ($loss === null) {
            return GameMoveAnalysis::UNRATED;
        }

        return match (true) {
            $loss <= 10 => GameMoveAnalysis::BEST,
            $loss <= 40 => GameMoveAnalysis::GOOD,
            $loss <= 90 => GameMoveAnalysis::INACCURACY,
            $loss <= 180 => GameMoveAnalysis::MISTAKE,
            default => GameMoveAnalysis::BLUNDER,
        };
    }

    private function normaliseScore(?int $score): ?int
    {
        if ($score === null) {
            return null;
        }

        return max(-2000, min(2000, $score));
    }
}
