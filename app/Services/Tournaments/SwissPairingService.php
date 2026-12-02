<?php

declare(strict_types=1);

namespace App\Services\Tournaments;

use App\Models\TournamentPairing;
use Illuminate\Support\Collection;

final class SwissPairingService
{
    /**
     * @param  array<int, array{user_id: int, name: string, score: float, buchholz: float, had_bye: bool}>  $players
     * @param  Collection<int, TournamentPairing>  $previousPairings
     * @return array<int, array{white_user_id: int|null, black_user_id: int|null, is_bye: bool, board: int}>
     */
    public function pair(array $players, Collection $previousPairings, int $round): array
    {
        if ($players === []) {
            return [];
        }

        $history = $this->history($previousPairings);
        $colors = $this->colorHistory($previousPairings);
        $byes = $this->byeHistory($previousPairings);

        $unpaired = array_values($players);
        $pairings = [];
        $board = 1;

        if (count($unpaired) % 2 === 1) {
            $byeIndex = $this->chooseBye($unpaired, $byes);
            $bye = $unpaired[$byeIndex];
            unset($unpaired[$byeIndex]);
            $unpaired = array_values($unpaired);

            $pairings[] = [
                'white_user_id' => $bye['user_id'],
                'black_user_id' => null,
                'is_bye' => true,
                'board' => 0,
            ];
        }

        while ($unpaired !== []) {
            $first = array_shift($unpaired);
            $candidateIndex = $this->pickOpponent($first, $unpaired, $history, $colors);
            $second = $unpaired[$candidateIndex];
            unset($unpaired[$candidateIndex]);
            $unpaired = array_values($unpaired);

            [$white, $black] = $this->assignColors($first, $second, $colors, $board);

            $pairings[] = [
                'white_user_id' => $white['user_id'],
                'black_user_id' => $black['user_id'],
                'is_bye' => false,
                'board' => $board,
            ];

            $board++;
        }

        // The bye always occupies the final board.
        if (isset($pairings[0]) && $pairings[0]['is_bye']) {
            $bye = array_shift($pairings);
            $pairings[] = $bye;
        }

        foreach ($pairings as $index => $pairing) {
            if (! $pairing['is_bye']) {
                $pairings[$index]['board'] = $index + 1;
            }
        }

        $last = count($pairings);

        foreach ($pairings as $index => $pairing) {
            if ($pairing['is_bye']) {
                $pairings[$index]['board'] = $last;
            }
        }

        return $pairings;
    }

    /**
     * @param  array<int, array{user_id: int, name: string, score: float, buchholz: float, had_bye: bool}>  $players
     * @param  array<int, bool>  $byes
     */
    private function chooseBye(array $players, array $byes): int
    {
        $fallback = count($players) - 1;

        for ($i = count($players) - 1; $i >= 0; $i--) {
            if (! ($byes[$players[$i]['user_id']] ?? false)) {
                return $i;
            }
        }

        return $fallback;
    }

    /**
     * @param  array{user_id: int, name: string, score: float, buchholz: float, had_bye: bool}  $first
     * @param  array<int, array{user_id: int, name: string, score: float, buchholz: float, had_bye: bool}>  $candidates
     * @param  array<string, bool>  $history
     * @param  array<int, array{white: int, black: int, last: array<int, string>}>  $colors
     */
    private function pickOpponent(array $first, array $candidates, array $history, array $colors): int
    {
        $bestIndex = 0;
        $bestCost = PHP_INT_MAX;

        foreach ($candidates as $index => $candidate) {
            $played = isset($history[$this->pairKey($first['user_id'], $candidate['user_id'])]);
            $scoreDistance = (int) round(abs($first['score'] - $candidate['score']) * 10);
            $colorPenalty = $this->colorPenalty($first['user_id'], $candidate['user_id'], $colors);
            $cost = ($played ? 100_000 : 0) + ($scoreDistance * 10) + $colorPenalty;

            if ($cost < $bestCost) {
                $bestCost = $cost;
                $bestIndex = $index;
            }
        }

        return $bestIndex;
    }

    /**
     * @param  array{user_id: int, name: string, score: float, buchholz: float, had_bye: bool}  $first
     * @param  array{user_id: int, name: string, score: float, buchholz: float, had_bye: bool}  $second
     * @param  array<int, array{white: int, black: int, last: array<int, string>}>  $colors
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function assignColors(array $first, array $second, array $colors, int $board): array
    {
        $firstDesire = $this->whiteDesire($first['user_id'], $colors);
        $secondDesire = $this->whiteDesire($second['user_id'], $colors);

        if ($firstDesire === $secondDesire) {
            // Round one (and perfectly balanced colours): alternate by board.
            $firstGetsWhite = $board % 2 === 1;
        } else {
            $firstGetsWhite = $firstDesire > $secondDesire;
        }

        return $firstGetsWhite ? [$first, $second] : [$second, $first];
    }

    /**
     * Positive means the player would prefer White.
     *
     * @param  array<int, array{white: int, black: int, last: array<int, string>}>  $colors
     */
    private function whiteDesire(int $userId, array $colors): int
    {
        $stats = $colors[$userId] ?? ['white' => 0, 'black' => 0, 'last' => []];
        $desire = ($stats['black'] - $stats['white']) * 2;

        $last = $stats['last'];

        if (count($last) >= 2 && $last[count($last) - 1] === 'w' && $last[count($last) - 2] === 'w') {
            $desire -= 4;
        }

        if (count($last) >= 2 && $last[count($last) - 1] === 'b' && $last[count($last) - 2] === 'b') {
            $desire += 4;
        }

        return $desire;
    }

    /**
     * @param  array<int, array{white: int, black: int, last: array<int, string>}>  $colors
     */
    private function colorPenalty(int $first, int $second, array $colors): int
    {
        $firstDesire = $this->whiteDesire($first, $colors);
        $secondDesire = $this->whiteDesire($second, $colors);

        // Same strong colour preference is harder to satisfy.
        return $firstDesire * $secondDesire > 0 ? 4 : 0;
    }

    /**
     * @param  Collection<int, TournamentPairing>  $pairings
     * @return array<string, bool>
     */
    private function history(Collection $pairings): array
    {
        $history = [];

        foreach ($pairings as $pairing) {
            if ($pairing->is_bye || $pairing->white_user_id === null || $pairing->black_user_id === null) {
                continue;
            }

            $history[$this->pairKey($pairing->white_user_id, $pairing->black_user_id)] = true;
        }

        return $history;
    }

    /**
     * @param  Collection<int, TournamentPairing>  $pairings
     * @return array<int, array{white: int, black: int, last: array<int, string>}>
     */
    private function colorHistory(Collection $pairings): array
    {
        $colors = [];

        foreach ($pairings as $pairing) {
            if ($pairing->is_bye) {
                continue;
            }

            if ($pairing->white_user_id !== null) {
                $colors[$pairing->white_user_id] ??= ['white' => 0, 'black' => 0, 'last' => []];
                $colors[$pairing->white_user_id]['white']++;
                $colors[$pairing->white_user_id]['last'][] = 'w';
            }

            if ($pairing->black_user_id !== null) {
                $colors[$pairing->black_user_id] ??= ['white' => 0, 'black' => 0, 'last' => []];
                $colors[$pairing->black_user_id]['black']++;
                $colors[$pairing->black_user_id]['last'][] = 'b';
            }
        }

        return $colors;
    }

    /**
     * @param  Collection<int, TournamentPairing>  $pairings
     * @return array<int, bool>
     */
    private function byeHistory(Collection $pairings): array
    {
        $byes = [];

        foreach ($pairings as $pairing) {
            if ($pairing->is_bye && $pairing->white_user_id !== null) {
                $byes[$pairing->white_user_id] = true;
            }
        }

        return $byes;
    }

    private function pairKey(int $a, int $b): string
    {
        return $a < $b ? $a.':'.$b : $b.':'.$a;
    }
}
