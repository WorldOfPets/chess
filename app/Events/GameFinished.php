<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Game;
use Illuminate\Foundation\Events\Dispatchable;

final class GameFinished
{
    use Dispatchable;

    public function __construct(public readonly Game $game) {}
}
