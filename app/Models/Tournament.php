<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tournament extends Model
{
    protected $fillable = [
        'name',
        'description',
        'status',
        'max_players',
        'rounds',
        'current_round',
        'initial_seconds',
        'increment_seconds',
        'starts_at',
        'started_at',
        'finished_at',
        'created_by',
        'format',
        'fill_with_bots',
        'third_place',
    ];

    protected function casts(): array
    {
        return [
            'status' => TournamentStatus::class,
            'format' => TournamentFormat::class,
            'fill_with_bots' => 'boolean',
            'third_place' => 'boolean',
            'max_players' => 'integer',
            'rounds' => 'integer',
            'current_round' => 'integer',
            'initial_seconds' => 'integer',
            'increment_seconds' => 'integer',
            'starts_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(TournamentParticipant::class);
    }

    public function activeParticipants(): HasMany
    {
        return $this->participants()->where('status', 'active');
    }

    public function pairings(): HasMany
    {
        return $this->hasMany(TournamentPairing::class)->orderBy('round')->orderBy('board');
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function scopeOpenForRegistration(Builder $query): Builder
    {
        return $query->where('status', TournamentStatus::Registration);
    }

    public function isRegistration(): bool
    {
        return $this->status === TournamentStatus::Registration;
    }

    public function isSwiss(): bool
    {
        return $this->format === TournamentFormat::Swiss;
    }

    public function isKnockout(): bool
    {
        return $this->format === TournamentFormat::Knockout;
    }

    public function knockoutMainRounds(): int
    {
        $size = max(2, (int) $this->max_players);

        return (int) round(log($size, 2));
    }

    public function knockoutRoundLabel(int $round): string
    {
        if ($this->third_place && $round === $this->knockoutMainRounds() + 1) {
            return 'Матч за 3-е место';
        }

        $matches = max(1, (int) ($this->max_players / (2 ** max(1, $round))));

        return match (true) {
            $matches === 1 => 'Финал',
            $matches === 2 => 'Полуфинал',
            $matches === 4 => 'Четвертьфинал',
            $matches === 8 => '1/8 финала',
            $matches === 16 => '1/16 финала',
            $matches === 32 => '1/32 финала',
            default => 'Тур '.$round,
        };
    }

    public function roundLabel(int $round): string
    {
        return $this->isKnockout() ? $this->knockoutRoundLabel($round) : 'Тур '.$round;
    }

    public function isDraft(): bool
    {
        return $this->status === TournamentStatus::Draft;
    }

    public function isRunning(): bool
    {
        return $this->status === TournamentStatus::Running;
    }

    public function isFinished(): bool
    {
        return $this->status === TournamentStatus::Finished;
    }

    public function timeControlLabel(): string
    {
        $minutes = intdiv($this->initial_seconds, 60);
        $rest = $this->initial_seconds % 60;
        $base = $rest === 0 ? (string) $minutes : sprintf('%d:%02d', $minutes, $rest);

        return $base.' + '.$this->increment_seconds;
    }

    public function roundsLabel(): string
    {
        if ($this->isKnockout()) {
            return $this->isRunning()
                ? 'Раунд '.$this->current_round.' из '.$this->rounds
                : 'Раундов: '.$this->rounds;
        }

        return $this->isRunning()
            ? 'Тур '.$this->current_round.' из '.$this->rounds
            : $this->rounds.' '.$this->pluralTours($this->rounds);
    }

    public function pluralTours(int $count): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;

        if ($mod10 === 1 && $mod100 !== 11) {
            return 'тур';
        }

        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return 'тура';
        }

        return 'туров';
    }

    public function pluralBoards(int $count): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;

        if ($mod10 === 1 && $mod100 !== 11) {
            return 'доска';
        }

        if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
            return 'доски';
        }

        return 'досок';
    }

    public function hasParticipant(User $user): bool
    {
        return $this->participants()->where('user_id', $user->id)->exists();
    }
}
