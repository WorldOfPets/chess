<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameMove extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'game_id',
        'ply',
        'side',
        'from_square',
        'to_square',
        'promotion',
        'san',
        'uci',
        'fen',
        'time_left_ms',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'ply' => 'integer',
            'time_left_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
