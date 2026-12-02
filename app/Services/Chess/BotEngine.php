<?php

declare(strict_types=1);

namespace App\Services\Chess;

use PChess\Chess\Move;
use PChess\Chess\Piece;

/**
 * Pure-PHP chess engine used for the five bot levels.
 *
 * The legality of every move comes from p-chess/chess. This class only adds
 * negamax search, alpha-beta pruning, quiescence and a simple evaluation.
 * It never shells out, so it works on ordinary shared hosting.
 */
final class BotEngine
{
    private const INF = 1_000_000;

    private const MATE = 100_000;

    private const MAX_NODES = 400_000;

    private const MATERIAL = [
        Piece::PAWN => 100,
        Piece::KNIGHT => 320,
        Piece::BISHOP => 330,
        Piece::ROOK => 500,
        Piece::QUEEN => 900,
        Piece::KING => 20_000,
    ];

    /** Piece-square tables are written from White's point of view, rank 8 first. */
    private const PST = [
        Piece::PAWN => [
            0, 0, 0, 0, 0, 0, 0, 0,
            50, 50, 50, 50, 50, 50, 50, 50,
            10, 10, 20, 30, 30, 20, 10, 10,
            5, 5, 10, 25, 25, 10, 5, 5,
            0, 0, 0, 20, 20, 0, 0, 0,
            5, -5, -10, 0, 0, -10, -5, 5,
            5, 10, 10, -20, -20, 10, 10, 5,
            0, 0, 0, 0, 0, 0, 0, 0,
        ],
        Piece::KNIGHT => [
            -50, -40, -30, -30, -30, -30, -40, -50,
            -40, -20, 0, 0, 0, 0, -20, -40,
            -30, 0, 10, 15, 15, 10, 0, -30,
            -30, 5, 15, 20, 20, 15, 5, -30,
            -30, 0, 15, 20, 20, 15, 0, -30,
            -30, 5, 10, 15, 15, 10, 5, -30,
            -40, -20, 0, 5, 5, 0, -20, -40,
            -50, -40, -30, -30, -30, -30, -40, -50,
        ],
        Piece::BISHOP => [
            -20, -10, -10, -10, -10, -10, -10, -20,
            -10, 0, 0, 0, 0, 0, 0, -10,
            -10, 0, 5, 10, 10, 5, 0, -10,
            -10, 5, 5, 10, 10, 5, 5, -10,
            -10, 0, 10, 10, 10, 10, 0, -10,
            -10, 10, 10, 10, 10, 10, 10, -10,
            -10, 5, 0, 0, 0, 0, 5, -10,
            -20, -10, -10, -10, -10, -10, -10, -20,
        ],
        Piece::ROOK => [
            0, 0, 0, 0, 0, 0, 0, 0,
            5, 10, 10, 10, 10, 10, 10, 5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            0, 0, 0, 5, 5, 0, 0, 0,
        ],
        Piece::QUEEN => [
            -20, -10, -10, -5, -5, -10, -10, -20,
            -10, 0, 0, 0, 0, 0, 0, -10,
            -10, 0, 5, 5, 5, 5, 0, -10,
            -5, 0, 5, 5, 5, 5, 0, -5,
            0, 0, 5, 5, 5, 5, 0, -5,
            -10, 5, 5, 5, 5, 5, 0, -10,
            -10, 0, 5, 0, 0, 0, 0, -10,
            -20, -10, -10, -5, -5, -10, -10, -20,
        ],
        Piece::KING => [
            -30, -40, -40, -50, -50, -40, -40, -30,
            -30, -40, -40, -50, -50, -40, -40, -30,
            -30, -40, -40, -50, -50, -40, -40, -30,
            -30, -40, -40, -50, -50, -40, -40, -30,
            -20, -30, -30, -40, -40, -30, -30, -20,
            -10, -20, -20, -20, -20, -20, -20, -10,
            20, 20, 0, 0, 0, 0, 20, 20,
            20, 30, 10, 0, 0, 10, 30, 20,
        ],
    ];

    private const KING_ENDGAME = [
        -50, -40, -30, -20, -20, -30, -40, -50,
        -30, -20, -10, 0, 0, -10, -20, -30,
        -30, -10, 20, 30, 30, 20, -10, -30,
        -30, -10, 30, 40, 40, 30, -10, -30,
        -30, -10, 30, 40, 40, 30, -10, -30,
        -30, -10, 20, 30, 30, 20, -10, -30,
        -30, -30, 0, 0, 0, 0, -30, -30,
        -50, -30, -30, -30, -30, -30, -30, -50,
    ];

    private int $nodes = 0;

    private float $deadline = 0.0;

    private int $maxDepth = 1;

    private bool $quiescence = true;

    public function chooseMove(string $fen, int $level): ?Move
    {
        $level = max(1, min(5, $level));
        $settings = config("chess.bots.$level");

        try {
            $chess = new SearchableChess($fen);
        } catch (\InvalidArgumentException) {
            return null;
        }

        $moves = $chess->legalMoves();

        if ($moves === []) {
            return null;
        }

        if (count($moves) === 1) {
            return $moves[0];
        }

        $this->nodes = 0;
        $this->maxDepth = (int) ($settings['depth'] ?? 1);
        $this->quiescence = (bool) ($settings['quiescence'] ?? false);
        $this->deadline = microtime(true) + ((int) ($settings['time_ms'] ?? 500)) / 1000;

        $this->orderMoves($moves);
        $bestMove = $moves[0];
        $bestScore = -self::INF;

        for ($depth = 1; $depth <= $this->maxDepth; $depth++) {
            try {
                $result = $this->searchRoot($chess, $depth, $level);
            } catch (SearchTimeout) {
                break;
            }

            $bestMove = $result['move'];
            $bestScore = $result['score'];

            if (abs($bestScore) >= self::MATE - 1000) {
                break;
            }

            if (microtime(true) >= $this->deadline) {
                break;
            }
        }

        // Weaker levels occasionally make a human-like blunder.
        $blunderPromille = match ($level) {
            1 => 120,
            2 => 45,
            3 => 10,
            4 => 2,
            default => 0,
        };

        if ($blunderPromille > 0 && random_int(1, 1000) <= $blunderPromille) {
            return $moves[random_int(0, count($moves) - 1)];
        }

        return $bestMove;
    }

    /**
     * Deterministic position analysis for the move-review feature.
     *
     * @return array{move: Move, score: int, moves: array<string, int>}|null
     */
    public function analyze(string $fen, int $level = 3): ?array
    {
        $level = max(1, min(5, $level));
        $settings = config("chess.bots.$level");

        try {
            $chess = new SearchableChess($fen);
        } catch (\InvalidArgumentException) {
            return null;
        }

        $moves = $chess->legalMoves();

        if ($moves === []) {
            return null;
        }

        $this->nodes = 0;
        $this->maxDepth = max(1, (int) ($settings['depth'] ?? 2));
        $this->quiescence = (bool) ($settings['quiescence'] ?? false);
        $this->deadline = microtime(true) + ((int) ($settings['time_ms'] ?? 500)) / 1000;
        $this->orderMoves($moves);

        $scores = [];
        $bestMove = $moves[0];
        $bestScore = -self::INF;

        try {
            foreach ($moves as $move) {
                $this->checkTime();
                $chess->apply($move);

                try {
                    $score = -$this->search($chess, $this->maxDepth - 1, -self::INF, self::INF, 1);
                } finally {
                    $chess->unapply();
                }

                $uci = $move->from.$move->to.($move->promotion ?? '');
                $scores[$uci] = $score;

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestMove = $move;
                }
            }
        } catch (SearchTimeout) {
            // Return the portion of the position that was analyzed in time.
        }

        if ($scores === []) {
            return null;
        }

        return [
            'move' => $bestMove,
            'score' => $bestScore,
            'moves' => $scores,
        ];
    }

    /**
     * @return array{move: Move, score: int}
     */
    private function searchRoot(SearchableChess $chess, int $depth, int $level): array
    {
        $moves = $chess->legalMoves();
        $this->orderMoves($moves);

        $noise = (int) (config("chess.bots.$level.noise", 0));
        $usePruning = $noise < 20;
        $alpha = -self::INF;
        $beta = self::INF;
        $bestScore = -self::INF;
        $bestMove = $moves[0];
        $scored = [];

        foreach ($moves as $move) {
            $this->checkTime();
            $chess->apply($move);

            try {
                $windowAlpha = $usePruning ? $alpha : -self::INF;
                $score = -$this->search($chess, $depth - 1, -$beta, -$windowAlpha, 1);
            } finally {
                $chess->unapply();
            }

            $scored[] = ['move' => $move, 'score' => $score];

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMove = $move;
            }

            if ($usePruning && $score > $alpha) {
                $alpha = $score;
            }
        }

        if ($noise > 0) {
            $threshold = $bestScore - $noise;
            $candidates = array_values(array_filter(
                $scored,
                static fn (array $item): bool => $item['score'] >= $threshold,
            ));

            $totalWeight = 0;
            $weights = [];

            foreach ($candidates as $index => $candidate) {
                $distance = max(0, $bestScore - $candidate['score']);
                $weight = max(1, $noise + 1 - $distance);
                $weights[$index] = $weight;
                $totalWeight += $weight;
            }

            if ($totalWeight > 0) {
                $roll = random_int(1, $totalWeight);

                foreach ($candidates as $index => $candidate) {
                    $roll -= $weights[$index];

                    if ($roll <= 0) {
                        $bestMove = $candidate['move'];
                        break;
                    }
                }
            }
        }

        return ['move' => $bestMove, 'score' => $bestScore];
    }

    private function search(SearchableChess $chess, int $depth, int $alpha, int $beta, int $ply): int
    {
        $this->visitNode();

        if ($depth <= 0) {
            return $this->quiescence ? $this->quiescence($chess, $alpha, $beta, $ply, 4) : $this->evaluateForSide($chess);
        }

        $moves = $chess->legalMoves();

        if ($moves === []) {
            return $chess->inCheck() ? -self::MATE + $ply : 0;
        }

        $this->orderMoves($moves);
        $best = -self::INF;

        foreach ($moves as $move) {
            $chess->apply($move);
            $score = -$this->search($chess, $depth - 1, -$beta, -$alpha, $ply + 1);
            $chess->unapply();

            if ($score > $best) {
                $best = $score;
            }

            if ($score > $alpha) {
                $alpha = $score;
            }

            if ($alpha >= $beta) {
                break;
            }
        }

        return $best;
    }

    private function quiescence(SearchableChess $chess, int $alpha, int $beta, int $ply, int $depth): int
    {
        $this->visitNode();

        $standPat = $this->evaluateForSide($chess);

        if ($depth <= 0) {
            return $standPat;
        }

        if ($standPat >= $beta) {
            return $beta;
        }

        if ($standPat > $alpha) {
            $alpha = $standPat;
        }

        $inCheck = $chess->inCheck();
        $moves = $chess->legalMoves();

        if ($moves === []) {
            return $inCheck ? -self::MATE + $ply : 0;
        }

        $tactical = $inCheck
            ? $moves
            : array_values(array_filter($moves, static fn (Move $move): bool => $move->captured !== null || $move->promotion !== null));

        if ($tactical === []) {
            return $standPat;
        }

        $this->orderMoves($tactical);

        foreach ($tactical as $move) {
            $chess->apply($move);
            $score = -$this->quiescence($chess, -$beta, -$alpha, $ply + 1, $depth - 1);
            $chess->unapply();

            if ($score >= $beta) {
                return $beta;
            }

            if ($score > $alpha) {
                $alpha = $score;
            }
        }

        return $alpha;
    }

    private function evaluateForSide(SearchableChess $chess): int
    {
        $score = $this->evaluate($chess);

        return $chess->turn === Piece::WHITE ? $score : -$score;
    }

    private function evaluate(SearchableChess $chess): int
    {
        $score = 0;
        $bishops = [Piece::WHITE => 0, Piece::BLACK => 0];
        $pawns = [Piece::WHITE => [0, 0, 0, 0, 0, 0, 0, 0], Piece::BLACK => [0, 0, 0, 0, 0, 0, 0, 0]];
        $rooks = [];
        $heavyMaterial = 0;

        for ($row = 0; $row < 8; $row++) {
            for ($file = 0; $file < 8; $file++) {
                $square = $row * 16 + $file;
                $piece = $chess->board[$square];

                if ($piece === null) {
                    continue;
                }

                $type = $piece->getType();
                $color = $piece->getColor();
                $sign = $color === Piece::WHITE ? 1 : -1;
                $mirroredRow = $color === Piece::WHITE ? $row : 7 - $row;
                $table = self::PST[$type];
                $value = self::MATERIAL[$type] + $table[$mirroredRow * 8 + $file];
                $score += $sign * $value;

                if ($type === Piece::BISHOP) {
                    $bishops[$color]++;
                } elseif ($type === Piece::PAWN) {
                    $pawns[$color][$file]++;
                } elseif ($type === Piece::ROOK) {
                    $rooks[] = ['color' => $color, 'file' => $file];
                }

                if ($type !== Piece::PAWN && $type !== Piece::KING) {
                    $heavyMaterial += self::MATERIAL[$type];
                }
            }
        }

        if ($bishops[Piece::WHITE] >= 2) {
            $score += 25;
        }

        if ($bishops[Piece::BLACK] >= 2) {
            $score -= 25;
        }

        for ($file = 0; $file < 8; $file++) {
            $whitePawns = $pawns[Piece::WHITE][$file];
            $blackPawns = $pawns[Piece::BLACK][$file];

            if ($whitePawns > 1) {
                $score -= 12 * ($whitePawns - 1);
            }

            if ($blackPawns > 1) {
                $score += 12 * ($blackPawns - 1);
            }

            $whiteNeighbours = 0;
            $blackNeighbours = 0;

            if ($file > 0) {
                $whiteNeighbours += $pawns[Piece::WHITE][$file - 1];
                $blackNeighbours += $pawns[Piece::BLACK][$file - 1];
            }

            if ($file < 7) {
                $whiteNeighbours += $pawns[Piece::WHITE][$file + 1];
                $blackNeighbours += $pawns[Piece::BLACK][$file + 1];
            }

            if ($whitePawns > 0 && $whiteNeighbours === 0) {
                $score -= 12;
            }

            if ($blackPawns > 0 && $blackNeighbours === 0) {
                $score += 12;
            }

            foreach ($rooks as $rook) {
                if ($rook['file'] !== $file) {
                    continue;
                }

                $ownPawns = $rook['color'] === Piece::WHITE ? $whitePawns : $blackPawns;
                $enemyPawns = $rook['color'] === Piece::WHITE ? $blackPawns : $whitePawns;

                if ($ownPawns === 0) {
                    $score += $rook['color'] === Piece::WHITE ? ($enemyPawns === 0 ? 20 : 10) : -($enemyPawns === 0 ? 20 : 10);
                }
            }
        }

        if ($heavyMaterial < 1800) {
            $whiteKing = $this->kingSquare($chess, Piece::WHITE);
            $blackKing = $this->kingSquare($chess, Piece::BLACK);

            if ($whiteKing !== null) {
                $row = intdiv($whiteKing, 16);
                $file = $whiteKing & 15;
                $score += self::KING_ENDGAME[$row * 8 + $file] - self::PST[Piece::KING][$row * 8 + $file];
            }

            if ($blackKing !== null) {
                $row = intdiv($blackKing, 16);
                $file = $blackKing & 15;
                $score -= self::KING_ENDGAME[(7 - $row) * 8 + $file] - self::PST[Piece::KING][(7 - $row) * 8 + $file];
            }
        }

        $score += $chess->turn === Piece::WHITE ? 10 : -10;

        return $score;
    }

    private function kingSquare(SearchableChess $chess, string $color): ?int
    {
        for ($row = 0; $row < 8; $row++) {
            for ($file = 0; $file < 8; $file++) {
                $square = $row * 16 + $file;
                $piece = $chess->board[$square];

                if ($piece !== null && $piece->getType() === Piece::KING && $piece->getColor() === $color) {
                    return $square;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, Move>  $moves
     */
    private function orderMoves(array &$moves): void
    {
        usort($moves, static function (Move $a, Move $b): int {
            $scoreA = self::movePriority($a);
            $scoreB = self::movePriority($b);

            return $scoreB <=> $scoreA;
        });
    }

    private static function movePriority(Move $move): int
    {
        $score = 0;

        if ($move->captured !== null) {
            $score += 1000 + (self::MATERIAL[$move->captured] ?? 0) - intdiv(self::MATERIAL[$move->piece->getType()] ?? 0, 10);
        }

        if ($move->promotion !== null) {
            $score += 900 + (self::MATERIAL[$move->promotion] ?? 0);
        }

        if (($move->flags & Move::BITS['KSIDE_CASTLE']) > 0 || ($move->flags & Move::BITS['QSIDE_CASTLE']) > 0) {
            $score += 60;
        }

        return $score;
    }

    private function visitNode(): void
    {
        $this->nodes++;

        if (($this->nodes & 127) === 0) {
            $this->checkTime();
        }
    }

    private function checkTime(): void
    {
        if (microtime(true) >= $this->deadline || $this->nodes >= self::MAX_NODES) {
            throw new SearchTimeout('Bot search budget exhausted.');
        }
    }
}
