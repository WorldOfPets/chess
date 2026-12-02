<?php

declare(strict_types=1);

namespace App\Services\Tournaments;

use App\Models\Tournament;
use App\Models\TournamentPairing;
use App\Models\TournamentParticipant;
use Illuminate\Support\Collection;

final class KnockoutStandingsService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function table(Tournament $tournament): Collection
    {
        $participants = $tournament->participants()
            ->with('user')
            ->where('status', 'active')
            ->get();

        $pairings = $tournament->pairings()
            ->whereNotNull('result')
            ->orderBy('round')
            ->orderBy('board')
            ->get();

        $wins = [];
        $draws = [];
        $losses = [];
        $games = [];
        $eliminated = [];

        foreach ($participants as $participant) {
            $id = $participant->user_id;
            $wins[$id] = 0;
            $draws[$id] = 0;
            $losses[$id] = 0;
            $games[$id] = 0;
        }

        $mainRounds = $tournament->knockoutMainRounds();
        $final = $pairings->first(fn ($pairing) => $pairing->round === $mainRounds && $pairing->board === 1);
        $third = $pairings->first(fn ($pairing) => $pairing->round === $mainRounds + 1 && $pairing->board === 1);

        foreach ($pairings as $pairing) {
            if ($pairing->is_bye) {
                $winner = $pairing->white_user_id;

                if ($winner !== null && isset($wins[$winner])) {
                    $wins[$winner]++;
                    $games[$winner]++;
                }

                continue;
            }

            $whiteId = $pairing->white_user_id;
            $blackId = $pairing->black_user_id;

            if ($whiteId === null || $blackId === null || ! isset($wins[$whiteId], $wins[$blackId])) {
                continue;
            }

            $games[$whiteId]++;
            $games[$blackId]++;

            if ($pairing->result === '1/2-1/2') {
                $draws[$whiteId]++;
                $draws[$blackId]++;
            }

            $winner = $pairing->winner_user_id;

            if ($winner === null) {
                $winner = match ($pairing->result) {
                    '1-0' => $whiteId,
                    '0-1' => $blackId,
                    default => null,
                };
            }

            if ($winner === null) {
                continue;
            }

            $loser = $winner === $whiteId ? $blackId : $whiteId;

            if ($pairing->result === '1-0' || $pairing->result === '0-1') {
                $wins[$winner]++;
            }

            $losses[$loser] = ($losses[$loser] ?? 0) + 1;
            $eliminated[$loser] = max($eliminated[$loser] ?? 0, $pairing->round);
        }

        $places = [];
        $labels = [];
        $finalWinner = $final?->winner_user_id;
        $finalLoser = $this->loserOf($final, $finalWinner);
        $thirdWinner = $third?->winner_user_id;
        $thirdLoser = $this->loserOf($third, $thirdWinner);

        if ($finalWinner !== null) {
            $places[$finalWinner] = 1;
            $labels[$finalWinner] = 'Чемпион';
        }

        if ($finalLoser !== null) {
            $places[$finalLoser] = 2;
            $labels[$finalLoser] = 'Финалист';
        }

        if ($thirdWinner !== null) {
            $places[$thirdWinner] = 3;
            $labels[$thirdWinner] = '3-е место';
        }

        if ($thirdLoser !== null) {
            $places[$thirdLoser] = 4;
            $labels[$thirdLoser] = '4-е место';
        }

        $rows = $participants->map(function (TournamentParticipant $participant) use (
            $wins,
            $draws,
            $losses,
            $games,
            $eliminated,
            $places,
            $labels,
            $tournament
        ): array {
            $id = $participant->user_id;
            $placeLabel = $labels[$id] ?? null;

            if ($placeLabel === null) {
                $placeLabel = isset($eliminated[$id])
                    ? $tournament->roundLabel($eliminated[$id])
                    : 'В игре';
            }

            return [
                'participant' => $participant,
                'user' => $participant->user,
                'id' => $id,
                'score' => $wins[$id],
                'buchholz' => 0.0,
                'sonneborn' => 0.0,
                'wins' => $wins[$id],
                'draws' => $draws[$id] ?? 0,
                'losses' => $losses[$id] ?? 0,
                'byes' => 0,
                'games' => $games[$id] ?? 0,
                'eliminated_round' => $eliminated[$id] ?? null,
                'active' => ! isset($eliminated[$id]),
                'fixed_place' => $places[$id] ?? null,
                'place_label' => $placeLabel,
            ];
        })->sort(function (array $a, array $b): int {
            $placeA = $a['fixed_place'] ?? PHP_INT_MAX;
            $placeB = $b['fixed_place'] ?? PHP_INT_MAX;

            if ($placeA !== $placeB) {
                return $placeA <=> $placeB;
            }

            if ($a['active'] !== $b['active']) {
                return $a['active'] ? -1 : 1;
            }

            return ($b['eliminated_round'] ?? 0) <=> ($a['eliminated_round'] ?? 0)
                ?: $b['wins'] <=> $a['wins']
                ?: strcasecmp($a['user']?->name ?? '', $b['user']?->name ?? '');
        })->values();

        $nextPlace = 1;

        return $rows->map(function (array $row) use (&$nextPlace): array {
            $row['rank'] = $row['fixed_place'] ?? $nextPlace;
            $nextPlace = max($nextPlace + 1, $row['rank'] + 1);

            return $row;
        });
    }

    public function sync(Tournament $tournament): void
    {
        foreach ($this->table($tournament) as $row) {
            /** @var TournamentParticipant $participant */
            $participant = $row['participant'];
            $participant->score = $row['score'];
            $participant->buchholz = 0;
            $participant->rank = $row['rank'];

            if ($participant->isDirty()) {
                $participant->save();
            }
        }
    }

    private function loserOf(?TournamentPairing $pairing, ?int $winnerId): ?int
    {
        if ($pairing === null || $winnerId === null) {
            return null;
        }

        return $winnerId === $pairing->white_user_id
            ? $pairing->black_user_id
            : $pairing->white_user_id;
    }
}
