<?php

declare(strict_types=1);

namespace App\Services\Tournaments;

use App\Models\Tournament;
use App\Models\TournamentParticipant;
use Illuminate\Support\Collection;

final class StandingsService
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
            ->with(['game' => static fn ($query) => $query->select('id', 'result')])
            ->get();

        $scores = [];
        $wins = [];
        $draws = [];
        $losses = [];
        $byes = [];
        $games = [];
        $opponents = [];
        $sonneborn = [];

        foreach ($participants as $participant) {
            $id = $participant->user_id;
            $scores[$id] = 0.0;
            $wins[$id] = 0;
            $draws[$id] = 0;
            $losses[$id] = 0;
            $byes[$id] = 0;
            $games[$id] = 0;
            $opponents[$id] = [];
            $sonneborn[$id] = 0.0;
        }

        foreach ($pairings as $pairing) {
            $whiteId = $pairing->white_user_id;
            $blackId = $pairing->black_user_id;

            if ($pairing->is_bye) {
                if ($whiteId !== null && isset($scores[$whiteId])) {
                    $scores[$whiteId] += 1;
                    $wins[$whiteId]++;
                    $byes[$whiteId]++;
                    $games[$whiteId]++;
                    $opponents[$whiteId][] = null;
                    $sonneborn[$whiteId] += 1;
                }

                continue;
            }

            if ($whiteId === null || $blackId === null) {
                continue;
            }

            if (! isset($scores[$whiteId], $scores[$blackId])) {
                continue;
            }

            $result = $pairing->result ?? $pairing->game?->result;

            // Aborted/unplayed pairings must not count as games, opponents
            // or tie-break material.
            if ($result === null) {
                continue;
            }

            $opponents[$whiteId][] = $blackId;
            $opponents[$blackId][] = $whiteId;
            $games[$whiteId]++;
            $games[$blackId]++;

            if ($result === '1-0') {
                $scores[$whiteId] += 1;
                $wins[$whiteId]++;
                $losses[$blackId]++;
            } elseif ($result === '0-1') {
                $scores[$blackId] += 1;
                $wins[$blackId]++;
                $losses[$whiteId]++;
            } elseif ($result === '1/2-1/2') {
                $scores[$whiteId] += 0.5;
                $scores[$blackId] += 0.5;
                $draws[$whiteId]++;
                $draws[$blackId]++;
            }
        }

        // Buchholz and Sonneborn-Berger need the primary scores first.
        $buchholz = [];

        foreach ($participants as $participant) {
            $id = $participant->user_id;
            $buchholz[$id] = 0.0;

            foreach ($opponents[$id] as $opponentId) {
                $buchholz[$id] += $opponentId === null ? 1.0 : ($scores[$opponentId] ?? 0.0);
            }
        }

        foreach ($pairings as $pairing) {
            if ($pairing->is_bye) {
                continue;
            }

            $whiteId = $pairing->white_user_id;
            $blackId = $pairing->black_user_id;

            if ($whiteId === null || $blackId === null || ! isset($scores[$whiteId], $scores[$blackId])) {
                continue;
            }

            $result = $pairing->result ?? $pairing->game?->result;

            if ($result === '1-0') {
                $sonneborn[$whiteId] += $scores[$blackId] ?? 0;
            } elseif ($result === '0-1') {
                $sonneborn[$blackId] += $scores[$whiteId] ?? 0;
            } elseif ($result === '1/2-1/2') {
                $sonneborn[$whiteId] += ($scores[$blackId] ?? 0) / 2;
                $sonneborn[$blackId] += ($scores[$whiteId] ?? 0) / 2;
            }
        }

        $rows = $participants->map(function ($participant) use (
            $scores,
            $buchholz,
            $sonneborn,
            $wins,
            $draws,
            $losses,
            $byes,
            $games
        ): array {
            $id = $participant->user_id;

            return [
                'participant' => $participant,
                'user' => $participant->user,
                'score' => $scores[$id],
                'buchholz' => $buchholz[$id],
                'sonneborn' => $sonneborn[$id],
                'wins' => $wins[$id],
                'draws' => $draws[$id],
                'losses' => $losses[$id],
                'byes' => $byes[$id],
                'games' => $games[$id],
            ];
        })->sort(function (array $a, array $b): int {
            return $b['score'] <=> $a['score']
                ?: $b['buchholz'] <=> $a['buchholz']
                ?: $b['sonneborn'] <=> $a['sonneborn']
                ?: $b['wins'] <=> $a['wins']
                ?: strcasecmp($a['user']?->name ?? '', $b['user']?->name ?? '');
        })->values();

        $rank = 0;

        return $rows->map(function (array $row) use (&$rank): array {
            $row['rank'] = ++$rank;

            return $row;
        });
    }

    public function sync(Tournament $tournament): void
    {
        $rows = $this->table($tournament);

        if ($rows->isEmpty()) {
            return;
        }

        $now = now();
        $updates = $rows->map(static function (array $row) use ($now, $tournament): array {
            /** @var TournamentParticipant $participant */
            $participant = $row['participant'];

            // Include every NOT NULL insert column so SQLite accepts the
            // statement even though the conflict target is the primary key.
            return [
                'id' => $participant->id,
                'tournament_id' => $tournament->id,
                'user_id' => $participant->user_id,
                'status' => $participant->status,
                'had_bye' => $participant->had_bye,
                'joined_at' => $participant->joined_at,
                'score' => $row['score'],
                'buchholz' => $row['buchholz'],
                'rank' => $row['rank'],
                'created_at' => $participant->created_at ?? $now,
                'updated_at' => $now,
            ];
        })->all();

        TournamentParticipant::query()->upsert(
            $updates,
            ['id'],
            ['score', 'buchholz', 'rank', 'updated_at'],
        );
    }
}
