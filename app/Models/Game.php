<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GameStatus;
use App\Enums\GameType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Game extends Model
{
    public const RESULT_WHITE = '1-0';

    public const RESULT_BLACK = '0-1';

    public const RESULT_DRAW = '1/2-1/2';

    public const REASON_CHECKMATE = 'checkmate';

    public const REASON_STALEMATE = 'stalemate';

    public const REASON_TIMEOUT = 'timeout';

    public const REASON_RESIGN = 'resign';

    public const REASON_DRAW = 'agreement';

    public const REASON_THREEFOLD = 'threefold';

    public const REASON_INSUFFICIENT = 'insufficient';

    public const REASON_FIFTY = 'fifty-move';

    public const REASON_RULE = 'draw-rule';

    public const REASON_CANCELLED = 'cancelled';

    public const REASON_TOURNAMENT_END = 'tournament-finished';

    public const REASON_EXPIRED = 'expired';

    public const REASON_BLOCKED = 'blocked';

    public const INITIAL_FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    protected $fillable = [
        'code',
        'type',
        'status',
        'creator_id',
        'creator_side',
        'white_user_id',
        'black_user_id',
        'white_name',
        'black_name',
        'bot_level',
        'initial_seconds',
        'increment_seconds',
        'white_time_ms',
        'black_time_ms',
        'last_move_at',
        'last_move_at_ms',
        'version',
        'initial_fen',
        'fen',
        'turn',
        'result',
        'result_reason',
        'draw_offer_by',
        'tournament_id',
        'tournament_round',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => GameType::class,
            'status' => GameStatus::class,
            'bot_level' => 'integer',
            'initial_seconds' => 'integer',
            'increment_seconds' => 'integer',
            'white_time_ms' => 'integer',
            'black_time_ms' => 'integer',
            'last_move_at' => 'datetime',
            'last_move_at_ms' => 'integer',
            'version' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'tournament_round' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function white(): BelongsTo
    {
        return $this->belongsTo(User::class, 'white_user_id');
    }

    public function black(): BelongsTo
    {
        return $this->belongsTo(User::class, 'black_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(GameMove::class)->orderBy('ply');
    }

    public function moveAnalyses(): HasMany
    {
        return $this->hasMany(GameMoveAnalysis::class)->orderBy('ply');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(GameReaction::class);
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function pairing(): HasOne
    {
        return $this->hasOne(TournamentPairing::class);
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('white_user_id', $user->id)
            ->orWhere('black_user_id', $user->id)
            ->orWhere('creator_id', $user->id));
    }

    public function scopePlayable(Builder $query): Builder
    {
        return $query->where('status', GameStatus::Active);
    }

    public function isBot(): bool
    {
        return $this->type === GameType::Bot;
    }

    public function isOnline(): bool
    {
        return $this->type === GameType::Online;
    }

    public function isTournament(): bool
    {
        return $this->type === GameType::Tournament;
    }

    public function isWaiting(): bool
    {
        return $this->status === GameStatus::Waiting;
    }

    public function isActive(): bool
    {
        return $this->status === GameStatus::Active;
    }

    public function isFinished(): bool
    {
        return $this->status === GameStatus::Finished;
    }

    public function isAborted(): bool
    {
        return $this->status === GameStatus::Aborted;
    }

    public function sideOf(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        if ($this->white_user_id === $user->id) {
            return 'w';
        }

        if ($this->black_user_id === $user->id) {
            return 'b';
        }

        return null;
    }

    public function hasParticipant(User $user): bool
    {
        return $this->sideOf($user) !== null;
    }

    public function sideLabel(string $side): string
    {
        return $side === 'w' ? 'Белые' : 'Чёрные';
    }

    public function timeFor(string $side): int
    {
        return $side === 'w' ? $this->white_time_ms : $this->black_time_ms;
    }

    public function nameFor(string $side): string
    {
        $name = $side === 'w' ? $this->white_name : $this->black_name;

        return $name ?: 'Ожидаем соперника';
    }

    public function userIdFor(string $side): ?int
    {
        return $side === 'w' ? $this->white_user_id : $this->black_user_id;
    }

    public function avatarFor(string $side): ?string
    {
        return $this->userIdFor($side) !== null
            ? $this->{$side === 'w' ? 'white' : 'black'}?->avatar_url
            : null;
    }

    public function opponentOf(string $side): string
    {
        return $side === 'w' ? 'b' : 'w';
    }

    public function botSide(): ?string
    {
        if (! $this->isBot() || ! in_array($this->creator_side, ['w', 'b'], true)) {
            return null;
        }

        return $this->opponentOf($this->creator_side);
    }

    public function sideIsBot(string $side): bool
    {
        if ($this->isBot()) {
            return $this->botSide() === $side;
        }

        $player = $side === 'w' ? $this->white : $this->black;

        return (bool) $player?->is_bot;
    }

    public function hasBotParticipant(): bool
    {
        return $this->sideIsBot('w') || $this->sideIsBot('b');
    }

    /**
     * The bot side for client-triggered play. A game with two bots is
     * simulated server-side and returns null here.
     */
    public function autoBotSide(): ?string
    {
        if ($this->isBot()) {
            return $this->botSide();
        }

        $botSides = array_values(array_filter(
            ['w', 'b'],
            fn (string $side): bool => $this->sideIsBot($side),
        ));

        return count($botSides) === 1 ? $botSides[0] : null;
    }

    public function botLevelForSide(string $side): ?int
    {
        if (! $this->sideIsBot($side)) {
            return null;
        }

        if ($this->isBot()) {
            return $this->bot_level;
        }

        $player = $side === 'w' ? $this->white : $this->black;

        return $player?->bot_level ?? 1;
    }

    public function humanSide(): ?string
    {
        if (! $this->isBot()) {
            return null;
        }

        return in_array($this->creator_side, ['w', 'b'], true) ? $this->creator_side : null;
    }

    public function resultLabel(): string
    {
        if ($this->result === null) {
            return '—';
        }

        return match ($this->result) {
            self::RESULT_WHITE => 'Победа белых',
            self::RESULT_BLACK => 'Победа чёрных',
            self::RESULT_DRAW => 'Ничья',
            default => $this->result,
        };
    }

    public function resultLabelFor(?User $user): string
    {
        if ($this->result === null || $user === null) {
            return $this->resultLabel();
        }

        $side = $this->sideOf($user);

        if ($side === null || $this->result === self::RESULT_DRAW) {
            return $this->resultLabel();
        }

        return $this->winnerSide() === $side ? 'Вы победили' : 'Вы проиграли';
    }

    public function reasonLabel(): ?string
    {
        return match ($this->result_reason) {
            self::REASON_CHECKMATE => 'Мат',
            self::REASON_STALEMATE => 'Пат',
            self::REASON_TIMEOUT => 'Время истекло',
            self::REASON_RESIGN => 'Сдача',
            self::REASON_DRAW => 'По соглашению',
            self::REASON_THREEFOLD => 'Троекратное повторение',
            self::REASON_INSUFFICIENT => 'Недостаточно материала',
            self::REASON_FIFTY => 'Правило 50 ходов',
            self::REASON_RULE => 'Ничья по правилам',
            self::REASON_CANCELLED => 'Партия отменена',
            self::REASON_TOURNAMENT_END => 'Турнир завершён',
            self::REASON_EXPIRED => 'Ожидание истекло',
            self::REASON_BLOCKED => 'Участник заблокирован',
            null => null,
            default => $this->result_reason,
        };
    }

    public function winnerSide(): ?string
    {
        return match ($this->result) {
            self::RESULT_WHITE => 'w',
            self::RESULT_BLACK => 'b',
            default => null,
        };
    }
}
