<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\GameMoveAnalysis;
use PHPUnit\Framework\TestCase;

final class GameMoveAnalysisTest extends TestCase
{
    public function test_comment_explains_a_blunder_and_names_the_better_move(): void
    {
        $row = new GameMoveAnalysis([
            'classification' => GameMoveAnalysis::BLUNDER,
            'centipawn_loss' => 340,
            'san' => 'Qh5',
            'best_move_san' => 'Nf3',
        ]);

        $this->assertSame('Зевок: потеря 3,4 пешки. Лучше было Nf3.', $row->comment());
    }

    public function test_comment_for_a_best_move_does_not_mention_a_loss(): void
    {
        $row = new GameMoveAnalysis([
            'classification' => GameMoveAnalysis::BEST,
            'centipawn_loss' => 0,
            'san' => 'Nf3',
            'best_move_san' => 'Nf3',
        ]);

        $this->assertStringContainsString('Лучший ход', $row->comment());
        $this->assertStringNotContainsString('Лучше было', $row->comment());
    }
}
