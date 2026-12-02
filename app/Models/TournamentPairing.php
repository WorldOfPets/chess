<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class TournamentPairing extends Model
{
    protected $fillable = [
        'tournament_id',
        'round',
        'board',
        'white_user_id',
        'black_user_id',
        'game_id',
        'result',
        'winner_user_id',
        'is_bye',
        'white_ready_at',
        'black_ready_at',
    ];

    protected function casts(): array
    {
        return [
            'round' => 'integer',
            'board' => 'integer',
            'is_bye' => 'boolean',
            'white_ready_at' => 'datetime',
            'black_ready_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function white(): BelongsTo
    {
        return $this->belongsTo(User::class, 'white_user_id');
    }

    public function black(): BelongsTo
    {
        return $this->belongsTo(User::class, 'black_user_id');
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'winner_user_id');
    }

    public function isFinished(): bool
    {
        return $this->result !== null;
    }

    public function readyAtFor(string $side): ?Carbon
    {
        return $side === 'w' ? $this->white_ready_at : $this->black_ready_at;
    }

    public function isReadyFor(string $side): bool
    {
        return $this->readyAtFor($side) !== null;
    }

    public function bothReady(): bool
    {
        return $this->white_ready_at !== null && $this->black_ready_at !== null;
    }
}
