<?php

declare(strict_types=1);

namespace App\Services\Chess;

use App\Models\Game;
use Illuminate\Http\Request;

final class SeatService
{
    public function seatFor(Request $request, Game $game): ?string
    {
        $user = $request->user();

        if ($user !== null) {
            $side = $game->sideOf($user);

            if ($side !== null) {
                return $side;
            }
        }

        $sessionSide = $request->session()->get($this->sessionKey($game));

        if (! in_array($sessionSide, ['w', 'b'], true)) {
            return null;
        }

        // A session seat must not impersonate a seat already claimed by a
        // different authenticated user (e.g. on a shared browser).
        $claimedBy = $game->userIdFor($sessionSide);

        if ($claimedBy !== null && $claimedBy !== $user?->id) {
            return null;
        }

        return $sessionSide;
    }

    public function remember(Request $request, Game $game, string $side): void
    {
        if (! in_array($side, ['w', 'b'], true)) {
            return;
        }

        $request->session()->put($this->sessionKey($game), $side);
    }

    public function forget(Request $request, Game $game): void
    {
        $request->session()->forget($this->sessionKey($game));
    }

    public function canPlay(Request $request, Game $game): bool
    {
        return $this->seatFor($request, $game) !== null;
    }

    public function canMove(Request $request, Game $game): bool
    {
        $seat = $this->seatFor($request, $game);

        return $seat !== null && $game->isActive() && $game->turn === $seat;
    }

    private function sessionKey(Game $game): string
    {
        return 'chess.seats.'.$game->id;
    }
}
