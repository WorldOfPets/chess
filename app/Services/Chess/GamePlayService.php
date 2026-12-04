<?php

declare(strict_types=1);

namespace App\Services\Chess;

use App\Enums\GameStatus;
use App\Events\GameFinished;
use App\Models\Game;
use App\Models\GameMove;
use App\Models\GameReaction;
use App\Models\TournamentPairing;
use App\Models\User;
use App\Support\GameReactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PChess\Chess\Board;
use PChess\Chess\Chess;
use PChess\Chess\Move;
use PChess\Chess\Piece;

final class GamePlayService
{
    public function __construct(private readonly BotEngine $engine) {}

    /**
     * @return array<string, mixed>
     */
    public function state(Game $game, ?string $seat): array
    {
        $this->syncClock($game);

        return $this->buildState($game, $seat);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function stateIfChanged(Game $game, ?string $seat, ?string $since): ?array
    {
        $this->syncClock($game);
        $revision = $this->revision($game);

        if ($since !== null && $since !== '' && hash_equals($revision, $since)) {
            return null;
        }

        return $this->buildState($game, $seat, $revision);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildState(Game $game, ?string $seat, ?string $revision = null): array
    {
        $game->loadMissing([
            'white:id,name,avatar_url,is_bot,bot_level',
            'black:id,name,avatar_url,is_bot,bot_level',
            'pairing',
        ]);

        $moves = $game->moves()->get(['ply', 'san', 'from_square', 'to_square', 'uci']);
        $lastMove = $moves->last();
        $serverNow = now();
        $whiteTime = $game->white_time_ms;
        $blackTime = $game->black_time_ms;
        $anchor = $this->anchorMs($game);

        if ($game->isActive() && $anchor !== null) {
            $elapsed = max(0, $serverNow->getTimestampMs() - $anchor);

            if ($game->turn === 'w') {
                $whiteTime = max(0, $whiteTime - $elapsed);
            } else {
                $blackTime = max(0, $blackTime - $elapsed);
            }
        }

        $chess = null;
        $checkSquare = null;
        $legalMoves = [];

        if ($game->isActive()) {
            $chess = new Chess($game->fen);
            $checkSquare = $chess->inCheck() ? $this->findKingSquare($chess, $game->turn) : null;

            if ($seat !== null && $seat === $game->turn) {
                foreach ($chess->moves() as $move) {
                    $legalMoves[$move->from][] = [
                        'to' => $move->to,
                        'promotion' => $move->promotion,
                        'flags' => $move->flags,
                    ];
                }
            }
        }

        $resultForYou = null;
        $outcome = null;

        if ($game->result !== null) {
            $outcome = match (true) {
                $game->result === Game::RESULT_DRAW => 'draw',
                $seat === null => 'neutral',
                $game->winnerSide() === $seat => 'win',
                default => 'loss',
            };
        }

        if ($seat !== null && $game->result !== null) {
            $resultForYou = match (true) {
                $game->result === Game::RESULT_DRAW => 'Ничья',
                $game->winnerSide() === $seat => 'Вы победили',
                default => 'Вы проиграли',
            };
        }

        $pairing = $game->pairing;
        $readyWhite = $pairing?->white_ready_at !== null;
        $readyBlack = $pairing?->black_ready_at !== null;
        $readyForYou = $seat === 'w' ? $readyWhite : ($seat === 'b' ? $readyBlack : null);
        $captured = $this->capturedMaterial($game);
        $reactions = $game->reactions()
            ->latest('id')
            ->limit(8)
            ->get(['id', 'side', 'reaction', 'created_at'])
            ->reverse()
            ->values()
            ->map(static fn (GameReaction $reaction): array => [
                'id' => $reaction->id,
                'side' => $reaction->side,
                'key' => $reaction->reaction,
                'label' => GameReactions::label($reaction->reaction),
                'created_at' => $reaction->created_at?->toIso8601String(),
            ])
            ->all();
        $revision ??= $this->revision($game);

        return [
            'code' => $game->code,
            'type' => $game->type->value,
            'status' => $game->status->value,
            'status_label' => $game->status->label(),
            'turn' => $game->turn,
            'fen' => $game->fen,
            'move_count' => $moves->count(),
            'moves' => $moves->pluck('san')->all(),
            'last_move' => $lastMove === null ? null : [
                'from' => $lastMove->from_square,
                'to' => $lastMove->to_square,
                'uci' => $lastMove->uci,
                'san' => $lastMove->san,
            ],
            'white' => [
                'name' => $game->nameFor('w'),
                'user_id' => $game->white_user_id,
                'avatar' => $game->white?->avatar_url,
                'time_ms' => $whiteTime,
                'is_bot' => $game->sideIsBot('w'),
                'bot_level' => $game->botLevelForSide('w'),
            ],
            'black' => [
                'name' => $game->nameFor('b'),
                'user_id' => $game->black_user_id,
                'avatar' => $game->black?->avatar_url,
                'time_ms' => $blackTime,
                'is_bot' => $game->sideIsBot('b'),
                'bot_level' => $game->botLevelForSide('b'),
            ],
            'server_now' => $serverNow->toIso8601String(),
            'last_move_at' => $game->last_move_at?->toIso8601String(),
            'check_square' => $checkSquare,
            'draw_offer_by' => $game->isActive() ? $game->draw_offer_by : null,
            'your_side' => $seat,
            'is_tournament' => $game->isTournament(),
            'ready_white' => $readyWhite,
            'ready_black' => $readyBlack,
            'ready_for_you' => $readyForYou,
            'opponent_ready' => $seat === 'w' ? $readyBlack : ($seat === 'b' ? $readyWhite : null),
            'can_ready' => $game->isTournament() && $game->isWaiting() && $seat !== null && ! $readyForYou,
            'can_move' => $game->isActive() && $seat !== null && $game->turn === $seat,
            'can_offer_draw' => $game->isActive() && ! $game->hasBotParticipant() && $seat !== null && $game->draw_offer_by === null,
            'can_resign' => $game->isActive() && $seat !== null,
            'auto_bot_side' => $game->autoBotSide(),
            'auto_bot_level' => $game->autoBotSide() !== null ? $game->botLevelForSide($game->autoBotSide()) : null,
            'captured_by_white' => $captured['by_white'],
            'captured_by_black' => $captured['by_black'],
            'material_balance' => $captured['balance'],
            'reactions' => $reactions,
            'legal_moves' => $legalMoves,
            'result' => $game->result,
            'result_label' => $game->resultLabel(),
            'result_for_you' => $resultForYou,
            'outcome' => $outcome,
            'reason' => $game->result_reason,
            'reason_label' => $game->reasonLabel(),
            'tournament_id' => $game->tournament_id,
            'tournament_round' => $game->tournament_round,
            'revision' => $revision,
        ];
    }

    /**
     * @return array{by_white: array<string, int>, by_black: array<string, int>, balance: int}
     */
    private function capturedMaterial(Game $game): array
    {
        $initial = ['p' => 8, 'n' => 2, 'b' => 2, 'r' => 2, 'q' => 1];
        $current = [
            'w' => array_fill_keys(array_keys($initial), 0),
            'b' => array_fill_keys(array_keys($initial), 0),
        ];
        $position = explode(' ', $game->fen)[0] ?? '';

        foreach (explode('/', $position) as $row) {
            foreach (str_split($row) as $char) {
                if (! ctype_alpha($char)) {
                    continue;
                }

                $side = ctype_upper($char) ? 'w' : 'b';
                $type = strtolower($char);

                if (isset($current[$side][$type])) {
                    $current[$side][$type]++;
                }
            }
        }

        $byWhite = [];
        $byBlack = [];
        $values = ['p' => 1, 'n' => 3, 'b' => 3, 'r' => 5, 'q' => 9];

        foreach ($initial as $type => $count) {
            $byWhite[$type] = max(0, $count - $current['b'][$type]);
            $byBlack[$type] = max(0, $count - $current['w'][$type]);
        }

        $balance = 0;

        foreach ($values as $type => $value) {
            $balance += ($current['w'][$type] - $current['b'][$type]) * $value;
        }

        return ['by_white' => $byWhite, 'by_black' => $byBlack, 'balance' => $balance];
    }

    public function revisionChanged(Game $game, string $since): bool
    {
        $row = DB::table('games')
            ->where('id', $game->id)
            ->select('version', 'status')
            ->selectRaw('(select max(id) from game_reactions where game_id = games.id) as reaction_id')
            ->first();

        if ($row === null) {
            return true;
        }

        $revision = (int) $row->version.'-'.$row->status.'-'.(int) ($row->reaction_id ?? 0);

        return ! hash_equals($revision, $since);
    }

    private function revision(Game $game): string
    {
        $reactionId = (int) GameReaction::query()->where('game_id', $game->id)->max('id');

        return $game->version.'-'.$game->status->value.'-'.$reactionId;
    }

    public function confirmTournamentReady(Game $game, User $user): Game
    {
        return DB::transaction(function () use ($game, $user): Game {
            $locked = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isTournament() || ! $locked->isWaiting()) {
                return $locked->refresh()->loadMissing(['white', 'black', 'pairing']);
            }

            $pairing = TournamentPairing::query()
                ->where('game_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($pairing === null) {
                throw ValidationException::withMessages([
                    'ready' => 'Пара для этой партии не найдена.',
                ]);
            }

            $side = $locked->sideOf($user);

            if ($side === null) {
                throw ValidationException::withMessages([
                    'ready' => 'Вы не участник этой партии.',
                ]);
            }

            $field = $side === 'w' ? 'white_ready_at' : 'black_ready_at';
            $readyChanged = false;

            if ($pairing->{$field} === null) {
                $pairing->{$field} = now();
                $pairing->save();
                $readyChanged = true;
            }

            if ($pairing->bothReady()) {
                $now = now();

                Game::query()
                    ->whereKey($locked->id)
                    ->where('status', GameStatus::Waiting)
                    ->update([
                        'status' => GameStatus::Active,
                        'started_at' => $now,
                        'last_move_at' => $now,
                        'last_move_at_ms' => $now->getTimestampMs(),
                        'version' => (int) $locked->version + 1,
                        'updated_at' => $now,
                    ]);
            } elseif ($readyChanged) {
                Game::query()
                    ->whereKey($locked->id)
                    ->where('status', GameStatus::Waiting)
                    ->update([
                        'version' => (int) $locked->version + 1,
                        'updated_at' => now(),
                    ]);
            }

            return $locked->refresh()->loadMissing(['white', 'black', 'pairing']);
        });
    }

    public function syncClock(Game $game): void
    {
        // Reload from the database: the route-bound model may be stale by the
        // time a poll, a queued command or a bot search reaches this point.
        $current = Game::query()->find($game->id);
        $anchor = $current === null ? null : $this->anchorMs($current);

        if ($current === null || ! $current->isActive() || $anchor === null) {
            $game->refresh();

            return;
        }

        $now = now();
        $elapsed = max(0, $now->getTimestampMs() - $anchor);
        $remaining = $current->timeFor($current->turn);

        if ($elapsed < $remaining) {
            $game->refresh();

            return;
        }

        $flagged = $current->turn;
        $winner = $flagged === 'w' ? 'b' : 'w';

        if ($flagged === 'w') {
            $current->white_time_ms = 0;
        } else {
            $current->black_time_ms = 0;
        }

        if ($this->sideCanMate($current->fen, $winner)) {
            $result = $winner === 'w' ? Game::RESULT_WHITE : Game::RESULT_BLACK;
        } else {
            $result = Game::RESULT_DRAW;
        }

        $this->finish($current, $result, Game::REASON_TIMEOUT, (int) $current->version);
        $game->refresh();
    }

    public function applyMove(Game $game, string $side, string $from, string $to, ?string $promotion = null): Game
    {
        return DB::transaction(function () use ($game, $side, $from, $to, $promotion): Game {
            $locked = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages(['move' => 'Партия уже завершена.']);
            }

            if ($locked->turn !== $side) {
                throw ValidationException::withMessages(['move' => 'Сейчас не ваш ход.']);
            }

            $this->syncClock($locked);

            if (! $locked->isActive()) {
                // The timeout finish is already persisted; return it instead of
                // throwing and rolling the transaction (and the result) back.
                return $locked->refresh();
            }

            $chess = new Chess($locked->fen);
            $move = $chess->move([
                'from' => $from,
                'to' => $to,
                'promotion' => $promotion,
            ]);

            if (! $move instanceof Move) {
                throw ValidationException::withMessages(['move' => 'Недопустимый ход.']);
            }

            $now = now();
            $anchor = $this->anchorMs($locked);
            $elapsed = $anchor === null ? 0 : max(0, $now->getTimestampMs() - $anchor);
            $remaining = max(0, $locked->timeFor($side) - $elapsed);
            $timeLeft = $remaining + ($locked->increment_seconds * 1000);
            $ply = (int) $locked->moves()->max('ply') + 1;

            GameMove::query()->create([
                'game_id' => $locked->id,
                'ply' => $ply,
                'side' => $side,
                'from_square' => $move->from,
                'to_square' => $move->to,
                'promotion' => $move->promotion,
                'san' => (string) $move->san,
                'uci' => $move->from.$move->to.($move->promotion ?? ''),
                'fen' => $chess->fen(),
                'time_left_ms' => $timeLeft,
                'created_at' => $now,
            ]);

            $locked->fen = $chess->fen();
            $locked->turn = $chess->turn;
            $locked->{$side === 'w' ? 'white_time_ms' : 'black_time_ms'} = $timeLeft;
            $locked->last_move_at = $now;
            $locked->last_move_at_ms = $now->getTimestampMs();
            $locked->version = (int) $locked->version + 1;
            $locked->draw_offer_by = null;
            $locked->save();

            $end = $this->detectEnd($locked);

            if ($end !== null) {
                $this->finish($locked, $end['result'], $end['reason']);
            }

            return $locked->refresh();
        }, 3);
    }

    public function makeBotMove(Game $game): Game
    {
        $game->refresh();

        if (! $game->isBot() && ! $game->isTournament()) {
            return $game;
        }

        if (! $game->isActive()) {
            return $game;
        }

        $botSide = $game->autoBotSide();

        if ($botSide === null || $game->turn !== $botSide) {
            return $game;
        }

        $move = $this->engine->chooseMove($game->fen, (int) ($game->botLevelForSide($botSide) ?? 1));

        if ($move === null) {
            $end = $this->detectEnd($game);

            if ($end !== null) {
                $this->finish($game, $end['result'], $end['reason']);
            }

            return $game->refresh();
        }

        return $this->applyMove($game, $botSide, $move->from, $move->to, $move->promotion);
    }

    public function resign(Game $game, string $side): Game
    {
        return DB::transaction(function () use ($game, $side): Game {
            $locked = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isActive()) {
                throw ValidationException::withMessages(['game' => 'Партия уже завершена.']);
            }

            $this->syncClock($locked);

            if (! $locked->isActive()) {
                return $locked->refresh();
            }

            $result = $side === 'w' ? Game::RESULT_BLACK : Game::RESULT_WHITE;
            $this->finish($locked, $result, Game::REASON_RESIGN);

            return $locked->refresh();
        }, 3);
    }

    public function offerDraw(Game $game, string $side): Game
    {
        $this->syncClock($game);
        $game->refresh();

        if (! $game->isActive() || $game->isBot()) {
            throw ValidationException::withMessages(['draw' => 'Предложить ничью сейчас нельзя.']);
        }

        if ($game->draw_offer_by !== null) {
            throw ValidationException::withMessages(['draw' => 'Ничья уже предложена.']);
        }

        $now = now();
        $affected = Game::query()
            ->whereKey($game->id)
            ->where('status', GameStatus::Active)
            ->where('version', $game->version)
            ->whereNull('draw_offer_by')
            ->update([
                'draw_offer_by' => $side,
                'version' => (int) $game->version + 1,
                'updated_at' => $now,
            ]);

        $game->refresh();

        if ($affected !== 1) {
            throw ValidationException::withMessages(['draw' => 'Предложение ничьей уже нельзя сделать.']);
        }

        return $game;
    }

    public function respondDraw(Game $game, string $side, bool $accept): Game
    {
        $this->syncClock($game);
        $game->refresh();

        if (! $game->isActive() || $game->draw_offer_by === null) {
            throw ValidationException::withMessages(['draw' => 'Активного предложения ничьей нет.']);
        }

        if ($game->draw_offer_by === $side) {
            throw ValidationException::withMessages(['draw' => 'Вы не можете ответить на своё предложение.']);
        }

        if ($accept) {
            $this->finish($game, Game::RESULT_DRAW, Game::REASON_DRAW, (int) $game->version);

            return $game->refresh();
        }

        $offerBy = $game->draw_offer_by;
        $now = now();
        $affected = Game::query()
            ->whereKey($game->id)
            ->where('status', GameStatus::Active)
            ->where('version', $game->version)
            ->where('draw_offer_by', $offerBy)
            ->update([
                'draw_offer_by' => null,
                'version' => (int) $game->version + 1,
                'updated_at' => $now,
            ]);

        $game->refresh();

        if ($affected !== 1) {
            throw ValidationException::withMessages(['draw' => 'Предложение ничьей уже неактуально.']);
        }

        return $game;
    }

    public function abort(Game $game, string $reason = Game::REASON_CANCELLED, bool $force = false): bool
    {
        if ($game->isFinished() || $game->isAborted()) {
            return false;
        }

        $now = now();
        $query = Game::query()
            ->whereKey($game->id)
            ->whereIn('status', [GameStatus::Waiting, GameStatus::Active]);

        if (! $force) {
            $query->where('version', $game->version);
        }

        $affected = $query->update([
            'status' => GameStatus::Aborted,
            'result' => null,
            'result_reason' => $reason,
            'draw_offer_by' => null,
            'last_move_at' => null,
            'last_move_at_ms' => null,
            'finished_at' => $now,
            'version' => (int) $game->version + 1,
            'updated_at' => $now,
        ]);

        $game->refresh();

        return $affected === 1;
    }

    public function forfeit(Game $game, int $loserUserId): bool
    {
        return DB::transaction(function () use ($game, $loserUserId): bool {
            $locked = Game::query()->whereKey($game->id)->lockForUpdate()->firstOrFail();

            if ($locked->isFinished() || $locked->isAborted()) {
                return false;
            }

            $loserSide = $locked->white_user_id === $loserUserId
                ? 'w'
                : ($locked->black_user_id === $loserUserId ? 'b' : null);

            if ($loserSide === null) {
                return false;
            }

            $now = now();
            $result = $loserSide === 'w' ? Game::RESULT_BLACK : Game::RESULT_WHITE;

            $locked->update([
                'status' => GameStatus::Finished,
                'result' => $result,
                'result_reason' => Game::REASON_BLOCKED,
                'draw_offer_by' => null,
                'last_move_at' => null,
                'last_move_at_ms' => null,
                'finished_at' => $now,
                'version' => (int) $locked->version + 1,
            ]);

            event(new GameFinished($locked->refresh()));

            return true;
        });
    }

    public function finish(Game $game, string $result, string $reason, ?int $expectedVersion = null): bool
    {
        $version = $expectedVersion ?? (int) $game->version;

        return DB::transaction(function () use ($game, $result, $reason, $version): bool {
            $completedAt = now();
            [$whiteTime, $blackTime] = $this->finalClockSnapshot($game, $completedAt);
            $affected = Game::query()
                ->whereKey($game->id)
                ->where('status', GameStatus::Active)
                ->where('version', $version)
                ->update([
                    'status' => GameStatus::Finished,
                    'result' => $result,
                    'result_reason' => $reason,
                    'draw_offer_by' => null,
                    'last_move_at' => null,
                    'last_move_at_ms' => null,
                    'finished_at' => $completedAt,
                    'white_time_ms' => $whiteTime,
                    'black_time_ms' => $blackTime,
                    'version' => $version + 1,
                    'updated_at' => $completedAt,
                ]);

            $game->refresh();

            if ($affected !== 1) {
                return false;
            }

            event(new GameFinished($game));

            return true;
        });
    }

    /**
     * @return array{result: string, reason: string}|null
     */
    public function detectEnd(Game $game): ?array
    {
        $chess = new Chess($game->initial_fen);

        foreach ($game->moves()->orderBy('ply')->pluck('san') as $san) {
            if ($chess->move((string) $san) === null) {
                return null;
            }
        }

        if ($chess->inCheckmate()) {
            return [
                'result' => $chess->turn === 'w' ? Game::RESULT_BLACK : Game::RESULT_WHITE,
                'reason' => Game::REASON_CHECKMATE,
            ];
        }

        if ($chess->inStalemate()) {
            return ['result' => Game::RESULT_DRAW, 'reason' => Game::REASON_STALEMATE];
        }

        if ($chess->insufficientMaterial()) {
            return ['result' => Game::RESULT_DRAW, 'reason' => Game::REASON_INSUFFICIENT];
        }

        if ($chess->inThreefoldRepetition()) {
            return ['result' => Game::RESULT_DRAW, 'reason' => Game::REASON_THREEFOLD];
        }

        if ($chess->halfMovesExceeded()) {
            return ['result' => Game::RESULT_DRAW, 'reason' => Game::REASON_FIFTY];
        }

        if ($chess->inDraw()) {
            return ['result' => Game::RESULT_DRAW, 'reason' => Game::REASON_RULE];
        }

        return null;
    }

    public function pgn(Game $game): string
    {
        $moves = $game->moves()->orderBy('ply')->pluck('san');
        $date = ($game->started_at ?? $game->created_at)->format('Y.m.d');
        $result = $game->result ?? '*';
        $event = $game->isTournament()
            ? ($game->tournament?->name ?? 'Турнир')
            : 'Товарищеская партия';

        $headers = [
            'Event' => $event,
            'Site' => route('games.show', $game),
            'Date' => $date,
            'Round' => $game->tournament_round !== null ? (string) $game->tournament_round : '-',
            'White' => $game->nameFor('w'),
            'Black' => $game->nameFor('b'),
            'Result' => $result,
            'TimeControl' => $game->initial_seconds.'+'.$game->increment_seconds,
            'Termination' => $game->reasonLabel() ?? 'не завершена',
        ];

        $pgn = '';

        foreach ($headers as $key => $value) {
            $safeValue = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value) ?? '';
            $safeValue = str_replace('"', "'", $safeValue);
            $pgn .= '['.$key.' "'.$safeValue.'"]'."\n";
        }

        $pgn .= "\n";

        $line = '';

        foreach ($moves->values() as $index => $san) {
            if ($index % 2 === 0) {
                $line .= ($index / 2 + 1).'. ';
            }

            $line .= $san.' ';

            if (($index + 1) % 12 === 0) {
                $pgn .= trim($line)."\n";
                $line = '';
            }
        }

        $pgn .= trim($line);
        $pgn .= ($pgn !== '' ? ' ' : '').$result."\n";

        return $pgn;
    }

    private function anchorMs(Game $game): ?int
    {
        if ($game->last_move_at_ms !== null) {
            return (int) $game->last_move_at_ms;
        }

        return $game->last_move_at?->getTimestampMs();
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function finalClockSnapshot(Game $game, Carbon $now): array
    {
        $white = $game->white_time_ms;
        $black = $game->black_time_ms;
        $anchor = $this->anchorMs($game);

        if ($game->isActive() && $anchor !== null) {
            $elapsed = max(0, $now->getTimestampMs() - $anchor);
            $remaining = max(0, $game->timeFor($game->turn) - $elapsed);

            if ($game->turn === 'w') {
                $white = $remaining;
            } else {
                $black = $remaining;
            }
        }

        return [$white, $black];
    }

    private function sideCanMate(string $fen, string $side): bool
    {
        $chess = new Chess($fen);
        $minors = 0;
        $hasMajor = false;
        $hasBishop = false;
        $hasKnight = false;

        foreach (Board::SQUARES as $square => $index) {
            $piece = $chess->get($square);

            if ($piece === null || $piece->getColor() !== $side) {
                continue;
            }

            if (in_array($piece->getType(), [Piece::PAWN, Piece::ROOK, Piece::QUEEN], true)) {
                $hasMajor = true;
            }

            if ($piece->getType() === Piece::BISHOP) {
                $minors++;
                $hasBishop = true;
            }

            if ($piece->getType() === Piece::KNIGHT) {
                $minors++;
                $hasKnight = true;
            }
        }

        return $hasMajor || $minors >= 2 || ($hasBishop && $hasKnight);
    }

    private function findKingSquare(Chess $chess, string $color): ?string
    {
        foreach (Board::SQUARES as $square => $index) {
            $piece = $chess->get($square);

            if ($piece !== null && $piece->getType() === Piece::KING && $piece->getColor() === $color) {
                return $square;
            }
        }

        return null;
    }
}
