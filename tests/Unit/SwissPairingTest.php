<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\TournamentPairing;
use App\Services\Tournaments\SwissPairingService;
use Illuminate\Support\Collection;
use Tests\TestCase;

final class SwissPairingTest extends TestCase
{
    public function test_all_players_are_paired_once_and_rematches_are_avoided(): void
    {
        $service = new SwissPairingService;
        $players = [
            ['user_id' => 1, 'name' => 'A', 'score' => 1.0, 'buchholz' => 0, 'had_bye' => false],
            ['user_id' => 2, 'name' => 'B', 'score' => 1.0, 'buchholz' => 0, 'had_bye' => false],
            ['user_id' => 3, 'name' => 'C', 'score' => 0.0, 'buchholz' => 0, 'had_bye' => false],
            ['user_id' => 4, 'name' => 'D', 'score' => 0.0, 'buchholz' => 0, 'had_bye' => false],
        ];

        $previous = collect([
            new TournamentPairing(['round' => 1, 'board' => 1, 'white_user_id' => 1, 'black_user_id' => 2]),
            new TournamentPairing(['round' => 1, 'board' => 2, 'white_user_id' => 3, 'black_user_id' => 4]),
        ]);

        $pairings = $service->pair($players, $previous, 2);

        $this->assertCount(2, $pairings);

        $participants = [];

        foreach ($pairings as $pairing) {
            $participants[] = $pairing['white_user_id'];
            $participants[] = $pairing['black_user_id'];
        }

        $this->assertSame([1, 2, 3, 4], collect($participants)->sort()->values()->all());
        $this->assertFalse($this->containsPair($pairings, 1, 2));
        $this->assertFalse($this->containsPair($pairings, 3, 4));
    }

    public function test_odd_player_count_creates_a_bye_and_pairs_everyone_else(): void
    {
        $service = new SwissPairingService;
        $players = [];

        foreach (range(1, 5) as $id) {
            $players[] = ['user_id' => $id, 'name' => 'P'.$id, 'score' => 0, 'buchholz' => 0, 'had_bye' => false];
        }

        $pairings = $service->pair($players, new Collection, 1);

        $this->assertCount(3, $pairings);
        $this->assertCount(1, array_filter($pairings, static fn (array $pairing): bool => $pairing['is_bye']));

        $participants = [];

        foreach ($pairings as $pairing) {
            $participants[] = $pairing['white_user_id'];

            if ($pairing['black_user_id'] !== null) {
                $participants[] = $pairing['black_user_id'];
            }
        }

        $this->assertSame([1, 2, 3, 4, 5], collect($participants)->sort()->values()->all());
    }

    /**
     * @param  array<int, array<string, mixed>>  $pairings
     */
    private function containsPair(array $pairings, int $a, int $b): bool
    {
        foreach ($pairings as $pairing) {
            $white = $pairing['white_user_id'];
            $black = $pairing['black_user_id'];

            if (($white === $a && $black === $b) || ($white === $b && $black === $a)) {
                return true;
            }
        }

        return false;
    }
}
