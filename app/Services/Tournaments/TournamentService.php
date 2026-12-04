<?php

declare(strict_types=1);

namespace App\Services\Tournaments;

use App\Enums\GameStatus;
use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Events\GameFinished;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\TournamentPairing;
use App\Models\TournamentParticipant;
use App\Models\User;
use App\Services\Chess\GamePlayService;
use App\Services\Chess\GameService;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PChess\Chess\Board;
use PChess\Chess\Chess;
use PChess\Chess\Piece;

final class TournamentService
{
    private static bool $advancingKnockout = false;

    public function __construct(
        private readonly GameService $games,
        private readonly GamePlayService $play,
        private readonly SwissPairingService $swiss,
        private readonly StandingsService $standings,
        private readonly KnockoutStandingsService $knockout,
        private readonly BotUserService $bots,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $admin, array $data): Tournament
    {
        $config = $this->configuration($data);

        return Tournament::query()->create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'status' => TournamentStatus::Registration,
            'format' => $config['format'],
            'max_players' => $config['max_players'],
            'rounds' => $config['rounds'],
            'fill_with_bots' => $config['fill_with_bots'],
            'third_place' => $config['third_place'],
            'initial_seconds' => (int) $data['initial_seconds'],
            'increment_seconds' => (int) $data['increment_seconds'],
            'starts_at' => $data['starts_at'] ?? null,
            'created_by' => $admin->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Tournament $tournament, array $data): Tournament
    {
        return DB::transaction(function () use ($tournament, $data): Tournament {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isRegistration() && ! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Настройки можно менять только до старта турнира.',
                ]);
            }

            $config = $this->configuration($data, $locked);

            if ($locked->participants()->count() > $config['max_players']) {
                throw ValidationException::withMessages([
                    'max_players' => 'Уже зарегистрировано больше участников, чем новый лимит.',
                ]);
            }

            $locked->fill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'format' => $config['format'],
                'max_players' => $config['max_players'],
                'rounds' => $config['rounds'],
                'fill_with_bots' => $config['fill_with_bots'],
                'third_place' => $config['third_place'],
                'initial_seconds' => (int) $data['initial_seconds'],
                'increment_seconds' => (int) $data['increment_seconds'],
                'starts_at' => $data['starts_at'] ?? null,
            ]);

            $locked->save();

            return $locked;
        });
    }

    public function join(Tournament $tournament, User $user): Tournament
    {
        return DB::transaction(function () use ($tournament, $user): Tournament {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isRegistration()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Регистрация на этот турнир закрыта.',
                ]);
            }

            $existing = $locked->participants()->where('user_id', $user->id)->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'tournament' => $existing->status === 'blocked'
                        ? 'Вы заблокированы в этом турнире. Обратитесь к организатору.'
                        : 'Вы уже зарегистрированы.',
                ]);
            }

            $limit = min($locked->max_players, (int) config('chess.max_tournament_players', 120));
            $activeCount = $locked->participants()->where('status', 'active')->count();

            if ($activeCount >= $limit) {
                throw ValidationException::withMessages([
                    'tournament' => 'Турнир заполнен: максимум '.$limit.' участников.',
                ]);
            }

            $participant = $locked->participants()->create([
                'user_id' => $user->id,
                'status' => 'active',
                'joined_at' => now(),
            ]);

            if ($locked->participants()->where('status', 'active')->count() > $limit) {
                $participant->delete();

                throw ValidationException::withMessages([
                    'tournament' => 'Турнир заполнен: максимум '.$limit.' участников.',
                ]);
            }

            Cache::forget($this->standingsCacheKey($locked));

            return $locked->refresh();
        });
    }

    public function leave(Tournament $tournament, User $user): void
    {
        DB::transaction(function () use ($tournament, $user): void {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isRegistration()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Покинуть турнир можно только до его старта.',
                ]);
            }

            $entry = $locked->participants()->where('user_id', $user->id)->first();

            if ($entry === null) {
                return;
            }

            if ($entry->status === 'blocked') {
                throw ValidationException::withMessages([
                    'tournament' => 'Вы заблокированы в этом турнире. Обратитесь к организатору.',
                ]);
            }

            $entry->delete();
            Cache::forget($this->standingsCacheKey($locked));
        });
    }

    public function blockParticipant(Tournament $tournament, TournamentParticipant $participant, User $admin): void
    {
        $blocked = DB::transaction(function () use ($tournament, $participant, $admin): ?Tournament {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();
            $entry = TournamentParticipant::query()
                ->whereKey($participant->id)
                ->where('tournament_id', $locked->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($entry->user?->is_bot) {
                throw ValidationException::withMessages([
                    'participant' => 'Ботов блокировать не нужно.',
                ]);
            }

            if ($entry->status === 'blocked') {
                return null;
            }

            $entry->status = 'blocked';
            $entry->blocked_at = now();
            $entry->blocked_by = $admin->id;
            $entry->save();

            Cache::forget($this->standingsCacheKey($locked));

            return $locked->refresh();
        });

        if ($blocked === null) {
            return;
        }

        $game = Game::query()
            ->where('tournament_id', $blocked->id)
            ->whereIn('status', [GameStatus::Waiting, GameStatus::Active])
            ->where(fn ($query) => $query
                ->where('white_user_id', $participant->user_id)
                ->orWhere('black_user_id', $participant->user_id))
            ->first();

        if ($game !== null) {
            $this->play->forfeit($game, $participant->user_id);
        }
    }

    public function unblockParticipant(Tournament $tournament, TournamentParticipant $participant): void
    {
        DB::transaction(function () use ($tournament, $participant): void {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();
            $entry = TournamentParticipant::query()
                ->whereKey($participant->id)
                ->where('tournament_id', $locked->id)
                ->lockForUpdate()
                ->firstOrFail();

            $entry->status = 'active';
            $entry->blocked_at = null;
            $entry->blocked_by = null;
            $entry->save();

            Cache::forget($this->standingsCacheKey($locked));
        });
    }

    public function start(Tournament $tournament): Tournament
    {
        if ($tournament->isKnockout()) {
            return $this->startKnockout($tournament);
        }

        $started = DB::transaction(function () use ($tournament): Tournament {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isRegistration()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Турнир уже стартовал.',
                ]);
            }

            $count = $locked->participants()->where('status', 'active')->count();

            if ($count < 2) {
                throw ValidationException::withMessages([
                    'tournament' => 'Для старта нужно хотя бы два участника.',
                ]);
            }

            if ($count > $locked->max_players || $count > (int) config('chess.max_tournament_players', 120)) {
                throw ValidationException::withMessages([
                    'tournament' => 'В турнире не может быть больше 120 участников.',
                ]);
            }

            $locked->status = TournamentStatus::Running;
            $locked->started_at = now();
            $locked->current_round = 1;
            $locked->save();

            $this->generateRound($locked, 1);

            return $locked->refresh();
        });

        if ($started->isSwiss()) {
            $this->autoPlayBotGames($started, (int) $started->current_round);
        }

        return $started->refresh();
    }

    public function startWithBots(Tournament $tournament): Tournament
    {
        DB::transaction(function () use ($tournament): void {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isRegistration()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Турнир уже стартовал.',
                ]);
            }

            $target = min(120, (int) $locked->max_players);

            if ($target < 2) {
                throw ValidationException::withMessages([
                    'max_players' => 'Для старта нужно хотя бы два места в турнире.',
                ]);
            }

            $humanCount = $locked->participants()
                ->where('status', 'active')
                ->whereHas('user', fn ($query) => $query->where('is_bot', false))
                ->count();

            if ($humanCount < 1) {
                throw ValidationException::withMessages([
                    'tournament' => 'Для старта нужен хотя бы один реальный участник.',
                ]);
            }

            $this->bots->fill($locked, $target);

            $count = $locked->participants()->where('status', 'active')->count();

            if ($count !== $target) {
                throw ValidationException::withMessages([
                    'tournament' => 'Не удалось заполнить свободные места ботами. Попробуйте ещё раз.',
                ]);
            }

            $locked->fill_with_bots = true;
            $locked->save();
        });

        return $this->start($tournament->refresh());
    }

    public function startNextRound(Tournament $tournament): Tournament
    {
        if ($tournament->isKnockout()) {
            throw ValidationException::withMessages([
                'tournament' => 'В плей-офф следующие туры формируются автоматически.',
            ]);
        }

        // Close expired clocks outside the round transaction so a "still pending"
        // error cannot roll back a legitimate timeout result.
        $tournament->refresh();

        if ($tournament->isRunning()) {
            $tournament->games()
                ->where('tournament_round', $tournament->current_round)
                ->where('status', 'active')
                ->get()
                ->each(fn (Game $game) => $this->play->syncClock($game));
        }

        $next = DB::transaction(function () use ($tournament): Tournament {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isRunning()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Турнир сейчас не идёт.',
                ]);
            }

            if ($locked->current_round >= $locked->rounds) {
                throw ValidationException::withMessages([
                    'tournament' => 'Все туры уже сыграны. Завершите турнир.',
                ]);
            }

            $pending = $locked->pairings()
                ->where('round', $locked->current_round)
                ->whereNull('result')
                ->count();

            if ($pending > 0) {
                throw ValidationException::withMessages([
                    'tournament' => 'Сначала завершите партии текущего тура: осталось '.$pending.'.',
                ]);
            }

            $locked->current_round++;
            $locked->save();

            $this->generateRound($locked, $locked->current_round);

            return $locked->refresh();
        });

        if ($next->isSwiss()) {
            $this->autoPlayBotGames($next, (int) $next->current_round);
        }

        return $next->refresh();
    }

    public function startKnockout(Tournament $tournament): Tournament
    {
        $locked = DB::transaction(function () use ($tournament): Tournament {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isRegistration()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Турнир уже стартовал.',
                ]);
            }

            $size = (int) $locked->max_players;

            if (! in_array($size, [4, 8, 16, 32, 64], true)) {
                throw ValidationException::withMessages([
                    'max_players' => 'Размер сетки должен быть 4, 8, 16, 32 или 64.',
                ]);
            }

            $humanCount = $locked->participants()->where('status', 'active')->count();

            if ($humanCount < 1) {
                throw ValidationException::withMessages([
                    'tournament' => 'Для старта нужен хотя бы один участник.',
                ]);
            }

            if ($humanCount > $size) {
                throw ValidationException::withMessages([
                    'tournament' => 'Участников больше, чем слотов в сетке.',
                ]);
            }

            if ($locked->fill_with_bots) {
                $needed = $size - $humanCount;

                if ($needed > 0) {
                    foreach ($this->bots->pool($needed, 1) as $bot) {
                        $locked->participants()->firstOrCreate(
                            ['user_id' => $bot->id],
                            ['status' => 'active', 'joined_at' => now()],
                        );
                    }
                }
            }

            $count = $locked->participants()->where('status', 'active')->count();

            if ($count !== $size) {
                throw ValidationException::withMessages([
                    'tournament' => $locked->fill_with_bots
                        ? 'Не удалось заполнить все слоты сетки. Попробуйте ещё раз.'
                        : 'Для старта нужно ровно '.$size.' участников. Включите заполнение ботами или дождитесь регистрации.',
                ]);
            }

            $locked->status = TournamentStatus::Running;
            $locked->started_at = now();
            $locked->current_round = 1;
            $locked->save();

            return $locked;
        });

        $players = $locked->participants()
            ->with('user')
            ->where('status', 'active')
            ->get()
            ->shuffle()
            ->values()
            ->pluck('user')
            ->filter()
            ->values();

        $matches = [];

        for ($i = 0; $i + 1 < $players->count(); $i += 2) {
            $matches[] = [$players[$i], $players[$i + 1]];
        }

        $this->createKnockoutRound($locked, 1, $matches);
        $this->autoAdvanceKnockout($locked);

        return $locked->refresh();
    }

    /**
     * @param  array<int, array{0: User|null, 1: User|null}>  $matches
     */
    private function createKnockoutRound(Tournament $tournament, int $round, array $matches): void
    {
        if ($tournament->pairings()->where('round', $round)->exists()) {
            return;
        }

        DB::transaction(function () use ($tournament, $round, $matches): void {
            $board = 1;

            foreach ($matches as $match) {
                [$white, $black] = $match;

                if ($white === null && $black === null) {
                    continue;
                }

                if ($white === null || $black === null) {
                    $winner = $white ?? $black;

                    TournamentPairing::query()->create([
                        'tournament_id' => $tournament->id,
                        'round' => $round,
                        'board' => $board,
                        'white_user_id' => $winner?->id,
                        'black_user_id' => null,
                        'game_id' => null,
                        'result' => '1-0',
                        'winner_user_id' => $winner?->id,
                        'is_bye' => true,
                    ]);

                    $board++;

                    continue;
                }

                $waitingForPlayers = ! ($white->is_bot && $black->is_bot);
                $game = $this->games->createTournamentGame($tournament, $round, $white, $black, $waitingForPlayers);

                TournamentPairing::query()->create([
                    'tournament_id' => $tournament->id,
                    'round' => $round,
                    'board' => $board,
                    'white_user_id' => $white->id,
                    'black_user_id' => $black->id,
                    'game_id' => $game->id,
                    'result' => null,
                    'winner_user_id' => null,
                    'is_bye' => false,
                    'white_ready_at' => $white->is_bot ? now() : null,
                    'black_ready_at' => $black->is_bot ? now() : null,
                ]);

                $board++;
            }
        });
    }

    public function autoAdvanceKnockout(Tournament $tournament): void
    {
        if (! $tournament->isKnockout() || ! $tournament->isRunning() || self::$advancingKnockout) {
            return;
        }

        self::$advancingKnockout = true;

        try {
            Cache::lock('tournament-knockout:'.$tournament->id, 30)->block(5, function () use ($tournament): void {
                for ($pass = 0; $pass < 12; $pass++) {
                    $current = Tournament::query()->find($tournament->id);

                    if ($current === null || ! $current->isRunning() || ! $current->isKnockout()) {
                        return;
                    }

                    $round = (int) $current->current_round;

                    $this->autoPlayBotGames($current, $round);

                    $pairings = $current->pairings()
                        ->where('round', $round)
                        ->orderBy('board')
                        ->get();

                    if ($pairings->isEmpty() || $pairings->contains(fn (TournamentPairing $pairing): bool => $pairing->result === null)) {
                        return;
                    }

                    $mainRounds = $current->knockoutMainRounds();

                    if ($round < $mainRounds) {
                        $winners = $this->winnerUsers($pairings);
                        $matches = [];

                        for ($i = 0; $i + 1 < $winners->count(); $i += 2) {
                            $matches[] = [$winners[$i], $winners[$i + 1]];
                        }

                        $this->createKnockoutRound($current, $round + 1, $matches);
                        $current->current_round = $round + 1;
                        $current->save();

                        continue;
                    }

                    if ($round === $mainRounds) {
                        if ($current->third_place) {
                            $semifinals = $current->pairings()
                                ->where('round', $mainRounds - 1)
                                ->orderBy('board')
                                ->get();
                            $losers = $this->loserUsers($semifinals);

                            if ($losers->count() >= 2) {
                                $this->createKnockoutRound($current, $mainRounds + 1, [[$losers[0], $losers[1]]]);
                                $current->current_round = $mainRounds + 1;
                                $current->save();

                                continue;
                            }
                        }

                        $this->finish($current);

                        return;
                    }

                    if ($round === $mainRounds + 1) {
                        $this->finish($current);

                        return;
                    }

                    return;
                }
            });
        } finally {
            self::$advancingKnockout = false;
        }

        $this->syncTable($tournament->refresh());
    }

    public function autoPlayBotGames(Tournament $tournament, ?int $round = null): int
    {
        $round ??= (int) $tournament->current_round;
        $maxPlies = $tournament->isSwiss() ? 60 : 140;
        $games = $tournament->games()
            ->where('tournament_round', $round)
            ->where('status', 'active')
            ->with(['white', 'black'])
            ->get();
        $played = 0;

        foreach ($games as $game) {
            if (! $game->sideIsBot('w') || ! $game->sideIsBot('b')) {
                continue;
            }

            $this->playRandomBotGame($game, $maxPlies);
            $played++;
        }

        return $played;
    }

    private function playRandomBotGame(Game $game, int $maxPlies = 140): void
    {
        $game->refresh();

        if (! $game->isActive()) {
            return;
        }

        $chess = new Chess($game->fen);
        $startPly = (int) $game->moves()->max('ply');
        $rows = [];
        $now = now();

        for ($index = 0; $index < $maxPlies; $index++) {
            $legalMoves = $chess->moves();

            if ($legalMoves === []) {
                break;
            }

            $candidate = $legalMoves[random_int(0, count($legalMoves) - 1)];
            $move = $chess->move([
                'from' => $candidate->from,
                'to' => $candidate->to,
                'promotion' => $candidate->promotion,
            ]);

            if ($move === null) {
                break;
            }

            $rows[] = [
                'game_id' => $game->id,
                'ply' => $startPly + count($rows) + 1,
                'side' => $move->turn,
                'from_square' => $move->from,
                'to_square' => $move->to,
                'promotion' => $move->promotion,
                'san' => (string) $move->san,
                'uci' => $move->from.$move->to.($move->promotion ?? ''),
                'fen' => $chess->fen(),
                'time_left_ms' => null,
                'created_at' => $now,
            ];
        }

        [$result, $reason] = $this->endResultFromChess($chess);

        if ($result === null) {
            $result = Game::RESULT_DRAW;
            $reason = Game::REASON_RULE;
        }

        DB::transaction(function () use ($game, $chess, $rows, $result, $reason, $now): void {
            // SQLite caps a statement at 999 bound variables; 50 rows × 11 columns stays below it.
            foreach (array_chunk($rows, 50) as $chunk) {
                DB::table('game_moves')->insert($chunk);
            }

            $game->update([
                'fen' => $chess->fen(),
                'turn' => $chess->turn,
                'status' => GameStatus::Finished,
                'result' => $result,
                'result_reason' => $reason,
                'draw_offer_by' => null,
                'last_move_at' => null,
                'last_move_at_ms' => null,
                'finished_at' => $now,
                'version' => (int) $game->version + 1,
            ]);
        }, 3);

        $game->refresh();
        event(new GameFinished($game));
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function endResultFromChess(Chess $chess): array
    {
        if ($chess->inCheckmate()) {
            return [$chess->turn === 'w' ? Game::RESULT_BLACK : Game::RESULT_WHITE, Game::REASON_CHECKMATE];
        }

        if ($chess->inStalemate()) {
            return [Game::RESULT_DRAW, Game::REASON_STALEMATE];
        }

        if ($chess->insufficientMaterial()) {
            return [Game::RESULT_DRAW, Game::REASON_INSUFFICIENT];
        }

        if ($chess->inThreefoldRepetition()) {
            return [Game::RESULT_DRAW, Game::REASON_THREEFOLD];
        }

        if ($chess->halfMovesExceeded()) {
            return [Game::RESULT_DRAW, Game::REASON_FIFTY];
        }

        if ($chess->inDraw()) {
            return [Game::RESULT_DRAW, Game::REASON_RULE];
        }

        return [null, null];
    }

    /**
     * @param  Collection<int, TournamentPairing>  $pairings
     * @return Collection<int, User>
     */
    private function winnerUsers($pairings)
    {
        $ids = $pairings->pluck('winner_user_id')->filter()->values();

        return User::query()->whereIn('id', $ids)->get()
            ->sortBy(fn (User $user): int => $ids->search($user->id))
            ->values();
    }

    /**
     * @param  Collection<int, TournamentPairing>  $pairings
     * @return Collection<int, User>
     */
    private function loserUsers($pairings)
    {
        $ids = $pairings->map(function (TournamentPairing $pairing): ?int {
            if ($pairing->winner_user_id === null) {
                return null;
            }

            return $pairing->winner_user_id === $pairing->white_user_id
                ? $pairing->black_user_id
                : $pairing->white_user_id;
        })->filter()->values();

        return User::query()->whereIn('id', $ids)->get()
            ->sortBy(fn (User $user): int => $ids->search($user->id))
            ->values();
    }

    private function knockoutWinnerId(Game $game): ?int
    {
        if ($game->white_user_id === null || $game->black_user_id === null) {
            return null;
        }

        if ($game->result === Game::RESULT_WHITE) {
            return $game->white_user_id;
        }

        if ($game->result === Game::RESULT_BLACK) {
            return $game->black_user_id;
        }

        if ($game->result !== Game::RESULT_DRAW) {
            return null;
        }

        if ($game->white_time_ms !== $game->black_time_ms) {
            return $game->white_time_ms > $game->black_time_ms
                ? $game->white_user_id
                : $game->black_user_id;
        }

        $chess = new Chess($game->fen);
        $material = [Piece::WHITE => 0, Piece::BLACK => 0];
        $values = [Piece::PAWN => 1, Piece::KNIGHT => 3, Piece::BISHOP => 3, Piece::ROOK => 5, Piece::QUEEN => 9];

        foreach (array_keys(Board::SQUARES) as $square) {
            $piece = $chess->get($square);

            if ($piece !== null && isset($values[$piece->getType()])) {
                $material[$piece->getColor()] += $values[$piece->getType()];
            }
        }

        if ($material[Piece::WHITE] !== $material[Piece::BLACK]) {
            return $material[Piece::WHITE] > $material[Piece::BLACK]
                ? $game->white_user_id
                : $game->black_user_id;
        }

        return min($game->white_user_id, $game->black_user_id);
    }

    private function syncTable(Tournament $tournament): void
    {
        $this->withStandingsLock($tournament, fn () => $tournament->isKnockout()
            ? $this->knockout->sync($tournament)
            : $this->standings->sync($tournament));

        Cache::forget($this->standingsCacheKey($tournament));
    }

    private function standingsCacheKey(Tournament $tournament): string
    {
        return 'tournament-standings-view:'.$tournament->id.':'.($tournament->format?->value ?? 'swiss');
    }

    public function generateRound(Tournament $tournament, int $round): void
    {
        if ($tournament->pairings()->where('round', $round)->exists()) {
            throw ValidationException::withMessages([
                'tournament' => 'Пары для этого тура уже сформированы.',
            ]);
        }

        $standings = $this->standings->table($tournament);
        $players = $standings->map(static fn (array $row): array => [
            'user_id' => $row['user']->id,
            'name' => $row['user']->name,
            'score' => $row['score'],
            'buchholz' => $row['buchholz'],
            'had_bye' => (bool) $row['participant']->had_bye,
        ])->values()->all();

        if (count($players) < 2) {
            throw ValidationException::withMessages([
                'tournament' => 'Для составления пар нужно минимум два участника.',
            ]);
        }

        $pairings = $this->swiss->pair(
            $players,
            $tournament->pairings()->get(),
            $round,
        );

        $users = $tournament->participants()->with('user')->get()
            ->mapWithKeys(static fn ($participant) => [$participant->user_id => $participant->user]);

        DB::transaction(function () use ($tournament, $round, $pairings, $users): void {
            foreach ($pairings as $pairing) {
                $white = $pairing['white_user_id'] !== null ? $users->get($pairing['white_user_id']) : null;
                $black = $pairing['black_user_id'] !== null ? $users->get($pairing['black_user_id']) : null;
                $gameId = null;
                $whiteReady = null;
                $blackReady = null;

                if (! $pairing['is_bye'] && $white !== null && $black !== null) {
                    $waitingForPlayers = ! ($white->is_bot && $black->is_bot);
                    $game = $this->games->createTournamentGame($tournament, $round, $white, $black, $waitingForPlayers);
                    $gameId = $game->id;
                    $whiteReady = $white->is_bot ? now() : null;
                    $blackReady = $black->is_bot ? now() : null;
                }

                TournamentPairing::query()->create([
                    'tournament_id' => $tournament->id,
                    'round' => $round,
                    'board' => $pairing['board'],
                    'white_user_id' => $pairing['white_user_id'],
                    'black_user_id' => $pairing['black_user_id'],
                    'game_id' => $gameId,
                    'result' => $pairing['is_bye'] ? '1-0' : null,
                    'is_bye' => $pairing['is_bye'],
                    'white_ready_at' => $whiteReady,
                    'black_ready_at' => $blackReady,
                ]);

                if ($pairing['is_bye'] && $white !== null) {
                    $tournament->participants()
                        ->where('user_id', $white->id)
                        ->update(['had_bye' => true]);
                }
            }

            $this->withStandingsLock($tournament, fn () => $this->standings->sync($tournament));
        });
    }

    public function recordGameResult(Game $game): void
    {
        if ($game->tournament_id === null || $game->result === null) {
            return;
        }

        $tournament = Tournament::query()->find($game->tournament_id);

        if ($tournament === null) {
            return;
        }

        $updated = TournamentPairing::query()
            ->where('game_id', $game->id)
            ->whereNull('result')
            ->update([
                'result' => $game->result,
                'winner_user_id' => $tournament->isKnockout() ? $this->knockoutWinnerId($game) : null,
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            return;
        }

        if ($tournament->isKnockout()) {
            if (self::$advancingKnockout) {
                return;
            }

            $this->autoAdvanceKnockout($tournament);

            return;
        }

        $this->syncTable($tournament);
    }

    public function finish(Tournament $tournament): Tournament
    {
        return DB::transaction(function () use ($tournament): Tournament {
            $locked = Tournament::query()->whereKey($tournament->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinished()) {
                return $locked;
            }

            if (! $locked->isRunning()) {
                throw ValidationException::withMessages([
                    'tournament' => 'Завершить можно только идущий турнир. Для записи удалите турнир без партий.',
                ]);
            }

            // Close expired clocks first so a game that already ran out of
            // time is scored, not silently aborted.
            $locked->games()
                ->where('status', 'active')
                ->get()
                ->each(fn (Game $game) => $this->play->syncClock($game));

            $locked->games()
                ->whereIn('status', ['waiting', 'active'])
                ->get()
                ->each(fn (Game $game) => $this->play->abort($game, Game::REASON_TOURNAMENT_END, true));

            $locked->status = TournamentStatus::Finished;
            $locked->finished_at = now();
            $locked->save();

            $this->syncTable($locked);

            return $locked->refresh();
        });
    }

    public function delete(Tournament $tournament): void
    {
        if ($tournament->games()->exists()) {
            throw ValidationException::withMessages([
                'tournament' => 'Нельзя удалить турнир, в котором уже есть партии.',
            ]);
        }

        $tournament->delete();
    }

    public function pendingGamesCount(Tournament $tournament): int
    {
        if ($tournament->isFinished()) {
            return 0;
        }

        return $tournament->pairings()
            ->where('round', $tournament->current_round)
            ->whereNull('result')
            ->count();
    }

    public function syncStandings(Tournament $tournament): void
    {
        $this->syncTable($tournament);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{format: string, max_players: int, rounds: int, fill_with_bots: bool, third_place: bool}
     */
    private function configuration(array $data, ?Tournament $existing = null): array
    {
        $rawFormat = $data['format'] ?? $existing?->format?->value ?? TournamentFormat::Swiss->value;
        $format = TournamentFormat::tryFrom((string) $rawFormat) ?? TournamentFormat::Swiss;
        $maxPlayers = min(120, (int) ($data['max_players'] ?? $existing?->max_players ?? 8));

        if ($format === TournamentFormat::Knockout) {
            if (! in_array($maxPlayers, [4, 8, 16, 32, 64], true)) {
                throw ValidationException::withMessages([
                    'max_players' => 'Для плей-офф выберите сетку на 4, 8, 16, 32 или 64 участника.',
                ]);
            }

            $fillWithBots = (bool) ($data['fill_with_bots'] ?? $existing?->fill_with_bots ?? false);
            $thirdPlace = (bool) ($data['third_place'] ?? $existing?->third_place ?? false);
            $rounds = (int) round(log($maxPlayers, 2)) + ($thirdPlace ? 1 : 0);

            return [
                'format' => $format->value,
                'max_players' => $maxPlayers,
                'rounds' => $rounds,
                'fill_with_bots' => $fillWithBots,
                'third_place' => $thirdPlace,
            ];
        }

        if ($maxPlayers < 2) {
            throw ValidationException::withMessages([
                'max_players' => 'В турнире должно быть хотя бы 2 участника.',
            ]);
        }

        $rounds = (int) ($data['rounds'] ?? $existing?->rounds ?? 7);

        if ($rounds < 3 || $rounds > 11) {
            throw ValidationException::withMessages([
                'rounds' => 'Количество туров — от 3 до 11.',
            ]);
        }

        return [
            'format' => $format->value,
            'max_players' => $maxPlayers,
            'rounds' => $rounds,
            'fill_with_bots' => false,
            'third_place' => false,
        ];
    }

    private function withStandingsLock(Tournament $tournament, Closure $callback): void
    {
        Cache::lock(
            'tournament-standings:'.$tournament->id,
            15
        )->block(5, $callback);
    }

    public function standings(Tournament $tournament)
    {
        return Cache::remember(
            $this->standingsCacheKey($tournament),
            now()->addSeconds(30),
            fn () => $tournament->isKnockout()
                ? $this->knockout->table($tournament)
                : $this->standings->table($tournament),
        );
    }
}
