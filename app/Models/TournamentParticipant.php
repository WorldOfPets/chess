<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TournamentParticipant extends Model
{
    protected $fillable = [
        'tournament_id',
        'user_id',
        'score',
        'buchholz',
        'rank',
        'had_bye',
        'status',
        'joined_at',
        'blocked_at',
        'blocked_by',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'float',
            'buchholz' => 'float',
            'rank' => 'integer',
            'had_bye' => 'boolean',
            'joined_at' => 'datetime',
            'blocked_at' => 'datetime',
        ];
    }

    public function tournament(): BelongsTo
    {
        return $this->belongsTo(Tournament::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }
}
