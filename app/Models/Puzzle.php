<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class Puzzle extends Model
{
    protected $table = 'puzzles';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'category_order' => 'integer',
        ];
    }
}
