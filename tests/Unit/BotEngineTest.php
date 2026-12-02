<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Chess\BotEngine;
use PChess\Chess\Chess;
use Tests\TestCase;

final class BotEngineTest extends TestCase
{
    public function test_all_five_levels_return_a_legal_move(): void
    {
        $engine = new BotEngine;
        $fen = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

        foreach ([1, 2, 3, 4, 5] as $level) {
            $move = $engine->chooseMove($fen, $level);

            $this->assertNotNull($move, 'Уровень '.$level.' не вернул ход.');

            $chess = new Chess($fen);
            $applied = $chess->move([
                'from' => $move->from,
                'to' => $move->to,
                'promotion' => $move->promotion,
            ]);

            $this->assertNotNull($applied, 'Уровень '.$level.' вернул недопустимый ход.');
        }
    }

    public function test_engine_finds_mate_in_one(): void
    {
        $engine = new BotEngine;
        $move = $engine->chooseMove('6k1/5ppp/8/8/8/8/5PPP/R5K1 w - - 0 1', 4);

        $this->assertNotNull($move);
        $this->assertSame('a1a8', $move->from.$move->to);
    }

    public function test_engine_returns_null_without_legal_moves(): void
    {
        $engine = new BotEngine;

        $this->assertNull($engine->chooseMove('7k/5Q2/6K1/8/8/8/8/8 b - - 0 1', 5));
    }
}
