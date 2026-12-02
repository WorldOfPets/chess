<?php

declare(strict_types=1);

namespace App\Services\Tournaments;

use App\Models\Tournament;
use App\Models\User;
use Illuminate\Support\Collection;

final class BotUserService
{
    /**
     * @return Collection<int, User>
     */
    public function pool(int $count, int $level = 1): Collection
    {
        $level = max(1, min(5, $level));
        $title = (string) (config("chess.bots.$level.title") ?? 'Пешка');
        $bots = collect();

        for ($i = 1; $i <= $count; $i++) {
            $name = sprintf('Бот %02d · %s', $i, $title);

            $bots->push(User::query()->firstOrCreate(
                ['name' => $name, 'is_bot' => true],
                ['bot_level' => $level, 'is_admin' => false],
            ));
        }

        return $bots;
    }

    public function fill(Tournament $tournament, int $target, int $level = 1): int
    {
        $level = max(1, min(5, $level));
        $target = max(0, $target);
        $title = (string) (config("chess.bots.$level.title") ?? 'Пешка');
        $participantIds = $tournament->participants()->where('status', 'active')->pluck('user_id')->all();
        $participants = array_fill_keys($participantIds, true);
        $count = count($participants);
        $added = 0;

        for ($i = 1; $count < $target && $i <= $target + 50; $i++) {
            $name = sprintf('Бот %02d · %s', $i, $title);
            $bot = User::query()->firstOrCreate(
                ['name' => $name, 'is_bot' => true],
                ['bot_level' => $level, 'is_admin' => false],
            );

            if (isset($participants[$bot->id])) {
                continue;
            }

            $tournament->participants()->create([
                'user_id' => $bot->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            $participants[$bot->id] = true;
            $count++;
            $added++;
        }

        return $added;
    }
}
