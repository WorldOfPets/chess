<?php

namespace Tests;

use App\Models\TournamentPairing;
use App\Models\User;
use App\Services\Chess\GamePlayService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function confirmTournamentPairing(TournamentPairing $pairing): void
    {
        $pairing->refresh();
        $game = $pairing->game()->first();

        if ($game === null || ! $game->isWaiting()) {
            return;
        }

        $play = app(GamePlayService::class);

        foreach (['w', 'b'] as $side) {
            $userId = $side === 'w' ? $pairing->white_user_id : $pairing->black_user_id;

            if ($userId === null) {
                continue;
            }

            $user = User::query()->find($userId);

            if ($user === null || $user->is_bot) {
                continue;
            }

            $play->confirmTournamentReady($game, $user);
            $game->refresh();
        }

        $pairing->setRelation('game', $game->refresh());
    }
}
