<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameMoveAnalysis extends Model
{
    public const BEST = 'best';

    public const GOOD = 'good';

    public const INACCURACY = 'inaccuracy';

    public const MISTAKE = 'mistake';

    public const BLUNDER = 'blunder';

    public const UNRATED = 'unrated';

    protected $fillable = [
        'game_id',
        'ply',
        'side',
        'san',
        'uci',
        'classification',
        'eval_before',
        'eval_after',
        'centipawn_loss',
        'best_move_uci',
        'best_move_san',
        'depth',
    ];

    protected function casts(): array
    {
        return [
            'ply' => 'integer',
            'eval_before' => 'integer',
            'eval_after' => 'integer',
            'centipawn_loss' => 'integer',
            'depth' => 'integer',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function label(): string
    {
        return match ($this->classification) {
            self::BEST => 'Лучший ход',
            self::GOOD => 'Хороший ход',
            self::INACCURACY => 'Неточность',
            self::MISTAKE => 'Ошибка',
            self::BLUNDER => 'Зевок',
            default => 'Без оценки',
        };
    }

    public function tone(): string
    {
        return match ($this->classification) {
            self::BEST, self::GOOD => 'good',
            self::INACCURACY => 'warn',
            self::MISTAKE, self::BLUNDER => 'bad',
            default => 'neutral',
        };
    }

    public function evalLabel(): string
    {
        if ($this->eval_after === null) {
            return '—';
        }

        if (abs($this->eval_after) >= 1900) {
            return $this->eval_after > 0 ? '#' : '−#';
        }

        $pawns = $this->eval_after / 100;

        return ($pawns > 0 ? '+' : '').number_format($pawns, 2, '.', '');
    }

    public function comment(): string
    {
        if ($this->classification === self::BEST) {
            return 'Лучший ход. Сохраняет оценку и не даёт сопернику контригры.';
        }

        if ($this->classification === self::GOOD) {
            return 'Хороший ход. Небольшая потеря, позиция остаётся стабильной.';
        }

        if ($this->centipawn_loss === null) {
            return 'Оценка для этого хода недоступна.';
        }

        $pawns = number_format($this->centipawn_loss / 100, 1, ',', '');
        $best = $this->best_move_san !== null && $this->best_move_san !== '' && $this->best_move_san !== $this->san
            ? ' Лучше было '.$this->best_move_san.'.'
            : '';

        return match ($this->classification) {
            self::INACCURACY => 'Неточность: потеря '.$pawns.' пешки.'.$best,
            self::MISTAKE => 'Ошибка: потеря '.$pawns.' пешки.'.$best,
            self::BLUNDER => 'Зевок: потеря '.$pawns.' пешки.'.$best,
            default => 'Ход без точной оценки.',
        };
    }
}
