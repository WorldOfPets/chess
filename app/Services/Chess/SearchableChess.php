<?php

declare(strict_types=1);

namespace App\Services\Chess;

use PChess\Chess\Chess;
use PChess\Chess\Move;

/**
 * Exposes the protected move/undo primitives of p-chess for the search.
 * We deliberately mutate and undo one instance instead of cloning it:
 * Board is an object and a shallow clone would share state.
 */
final class SearchableChess extends Chess
{
    public function apply(Move $move): void
    {
        $this->makeMove($move);
    }

    public function unapply(): ?Move
    {
        return $this->undoMove();
    }

    /**
     * @return array<int, Move>
     */
    public function legalMoves(?int $square = null): array
    {
        return $this->generateMoves($square);
    }
}
