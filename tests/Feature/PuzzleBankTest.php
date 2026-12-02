<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Puzzles\PuzzleFactory;
use PChess\Chess\Chess;
use Tests\TestCase;

final class PuzzleBankTest extends TestCase
{
    public function test_the_bank_contains_one_hundred_valid_puzzles(): void
    {
        $path = resource_path('puzzles/bank.json');

        $this->assertFileExists($path);

        $bank = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($bank);
        $this->assertCount(100, $bank);
        $this->assertCount(100, array_unique(array_column($bank, 'id')));

        $categories = [];

        foreach ($bank as $puzzle) {
            $this->assertArrayHasKey('fen', $puzzle);
            $this->assertArrayHasKey('first_move', $puzzle);
            $this->assertNotEmpty($puzzle['solution']);
            $this->assertSame($puzzle['first_move'], $puzzle['solution'][0]);

            $chess = new Chess($puzzle['fen']);
            $this->assertSame($puzzle['side'], $chess->turn);

            $move = $chess->move([
                'from' => substr($puzzle['first_move'], 0, 2),
                'to' => substr($puzzle['first_move'], 2, 2),
                'promotion' => strlen($puzzle['first_move']) > 4 ? substr($puzzle['first_move'], 4, 1) : null,
            ]);

            $this->assertNotNull($move, 'Illegal first move in puzzle '.$puzzle['id']);

            $line = new Chess($puzzle['fen']);

            foreach ($puzzle['solution'] as $uci) {
                $lineMove = $line->move([
                    'from' => substr($uci, 0, 2),
                    'to' => substr($uci, 2, 2),
                    'promotion' => strlen($uci) > 4 ? substr($uci, 4, 1) : null,
                ]);

                $this->assertNotNull($lineMove, 'Illegal line move in puzzle '.$puzzle['id']);
            }

            $categories[$puzzle['category']] = true;
        }

        foreach (array_keys(PuzzleFactory::CATEGORY_LABELS) as $category) {
            $this->assertArrayHasKey($category, $categories);
        }
    }

    public function test_the_factory_classifies_motifs_and_mates(): void
    {
        $factory = new PuzzleFactory;

        $this->assertSame('defense', $factory->category(['defensiveMove', 'endgame'], 6));
        $this->assertSame('mate', $factory->category(['mateIn2', 'middlegame'], 20));
        $this->assertSame('tactics', $factory->category(['fork', 'middlegame'], 20));
        $this->assertSame('opening', $factory->category(['opening'], 30));
        $this->assertSame('endgame', $factory->category(['endgame'], 8));
        $this->assertSame('middlegame', $factory->category(['quietMove'], 20));
    }
}
