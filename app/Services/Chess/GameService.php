<?php

declare(strict_types=1);

namespace App\Services\Chess;

use App\Enums\GameStatus;
use App\Enums\GameType;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use App\Support\GameCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GameService
{
    public function createBotGame(
        ?User $user,
        string $playerName,
        int $level,
        string $side,
        int $initialSeconds,
        int $incrementSeconds,
    ): Game {
        $level = max(1, min(5, $level));
        $humanSide = $this->resolveSide($side);
        $botSide = $humanSide === 'w' ? 'b' : 'w';
        $settings = (array) config("chess.bots.$level");
        $playerName = $this->cleanName($playerName);
        $now = now();

        $game = new Game([
            'code' => $this->uniqueCode(),
            'type' => GameType::Bot,
            'status' => GameStatus::Active,
            'creator_id' => $user?->id,
            'creator_side' => $humanSide,
            'bot_level' => $level,
            'initial_seconds' => $initialSeconds,
            'increment_seconds' => $incrementSeconds,
            'white_time_ms' => $initialSeconds * 1000,
            'black_time_ms' => $initialSeconds * 1000,
            'initial_fen' => Game::INITIAL_FEN,
            'fen' => Game::INITIAL_FEN,
            'turn' => 'w',
            'version' => 1,
            'started_at' => $now,
            'last_move_at' => $now,
            'last_move_at_ms' => $now->getTimestampMs(),
        ]);

        $whiteIsHuman = $humanSide === 'w';
        $game->white_user_id = $whiteIsHuman ? $user?->id : null;
        $game->black_user_id = $whiteIsHuman ? null : $user?->id;
        $game->white_name = $whiteIsHuman ? $playerName : ($settings['title'] ?? 'Пешка');
        $game->black_name = $whiteIsHuman ? ($settings['title'] ?? 'Пешка') : $playerName;
        $game->save();

        return $game;
    }

    public function createOnlineGame(
        ?User $user,
        string $playerName,
        string $side,
        int $initialSeconds,
        int $incrementSeconds,
    ): Game {
        $creatorSide = $this->resolveSide($side);
        $playerName = $this->cleanName($playerName);

        $game = new Game([
            'code' => $this->uniqueCode(),
            'type' => GameType::Online,
            'status' => GameStatus::Waiting,
            'creator_id' => $user?->id,
            'creator_side' => $creatorSide,
            'initial_seconds' => $initialSeconds,
            'increment_seconds' => $incrementSeconds,
            'white_time_ms' => $initialSeconds * 1000,
            'black_time_ms' => $initialSeconds * 1000,
            'initial_fen' => Game::INITIAL_FEN,
            'fen' => Game::INITIAL_FEN,
            'turn' => 'w',
        ]);

        $game->white_user_id = $creatorSide === 'w' ? $user?->id : null;
        $game->black_user_id = $creatorSide === 'b' ? $user?->id : null;
        $game->white_name = $creatorSide === 'w' ? $playerName : null;
        $game->black_name = $creatorSide === 'b' ? $playerName : null;
        $game->save();

        return $game;
    }

    /**
     * @return array{game: Game, side: string}
     */
    public function joinOnlineGame(Game $game, ?User $user, string $playerName): array
    {
        return DB::transaction(function () use ($game, $user, $playerName): array {
            $locked = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOnline() || ! $locked->isWaiting()) {
                throw ValidationException::withMessages([
                    'code' => 'Эта партия уже началась или недоступна для подключения.',
                ]);
            }

            if ($user !== null && $locked->hasParticipant($user)) {
                throw ValidationException::withMessages([
                    'code' => 'Вы уже участвуете в этой партии.',
                ]);
            }

            $side = $locked->creator_side === 'w' ? 'b' : 'w';
            $openName = $side === 'w' ? $locked->white_name : $locked->black_name;

            if ($locked->userIdFor($side) !== null || $openName !== null) {
                throw ValidationException::withMessages([
                    'code' => 'Соперник уже подключился к этой партии.',
                ]);
            }

            $safeName = $this->cleanName($user?->name ?? $playerName);
            $now = now();
            $userIdColumn = $side === 'w' ? 'white_user_id' : 'black_user_id';
            $nameColumn = $side === 'w' ? 'white_name' : 'black_name';

            $affected = Game::query()
                ->whereKey($locked->id)
                ->where('status', GameStatus::Waiting)
                ->where('version', $locked->version)
                ->whereNull($userIdColumn)
                ->whereNull($nameColumn)
                ->update([
                    $userIdColumn => $user?->id,
                    $nameColumn => $safeName,
                    'status' => GameStatus::Active,
                    'started_at' => $now,
                    'last_move_at' => $now,
                    'last_move_at_ms' => $now->getTimestampMs(),
                    'version' => (int) $locked->version + 1,
                    'updated_at' => $now,
                ]);

            if ($affected !== 1) {
                throw ValidationException::withMessages([
                    'code' => 'Соперник уже подключился к этой партии.',
                ]);
            }

            $locked->refresh();

            return ['game' => $locked, 'side' => $side];
        });
    }

    public function createTournamentGame(
        Tournament $tournament,
        int $round,
        User $white,
        User $black,
        bool $waitingForPlayers = false,
    ): Game {
        $now = now();
        $game = new Game([
            'code' => $this->uniqueCode(),
            'type' => GameType::Tournament,
            'status' => $waitingForPlayers ? GameStatus::Waiting : GameStatus::Active,
            'creator_side' => null,
            'white_user_id' => $white->id,
            'black_user_id' => $black->id,
            'white_name' => $this->cleanName($white->name, 60),
            'black_name' => $this->cleanName($black->name, 60),
            'initial_seconds' => $tournament->initial_seconds,
            'increment_seconds' => $tournament->increment_seconds,
            'white_time_ms' => $tournament->initial_seconds * 1000,
            'black_time_ms' => $tournament->initial_seconds * 1000,
            'initial_fen' => Game::INITIAL_FEN,
            'fen' => Game::INITIAL_FEN,
            'turn' => 'w',
            'version' => 1,
            'tournament_id' => $tournament->id,
            'tournament_round' => $round,
            'started_at' => $waitingForPlayers ? null : $now,
            'last_move_at' => $waitingForPlayers ? null : $now,
            'last_move_at_ms' => $waitingForPlayers ? null : $now->getTimestampMs(),
        ]);

        $game->save();

        return $game;
    }

    public function cancelWaiting(Game $game): void
    {
        $now = now();
        $affected = Game::query()
            ->whereKey($game->id)
            ->where('status', GameStatus::Waiting)
            ->where('version', $game->version)
            ->update([
                'status' => GameStatus::Aborted,
                'result' => null,
                'result_reason' => Game::REASON_CANCELLED,
                'finished_at' => $now,
                'last_move_at' => null,
                'last_move_at_ms' => null,
                'draw_offer_by' => null,
                'version' => (int) $game->version + 1,
                'updated_at' => $now,
            ]);

        $game->refresh();

        if ($affected !== 1) {
            throw ValidationException::withMessages([
                'game' => 'Эту партию уже нельзя отменить.',
            ]);
        }
    }

    private function uniqueCode(): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = GameCode::generate();

            if (! Game::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('Не удалось сгенерировать уникальный код партии.');
    }

    private function resolveSide(string $side): string
    {
        if ($side === 'w' || $side === 'b') {
            return $side;
        }

        return random_int(0, 1) === 0 ? 'w' : 'b';
    }

    private function cleanName(string $name, int $max = 40): string
    {
        $name = strip_tags($name);
        $name = preg_replace('/[<>\x00-\x1F\x7F]+/u', ' ', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        if ($name === '') {
            $name = 'Гость';
        }

        return mb_substr($name, 0, $max);
    }
}
