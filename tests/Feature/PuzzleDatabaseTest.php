<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Puzzle;
use App\Services\Puzzles\PuzzleFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PuzzleDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_repository_and_player_use_the_imported_table(): void
    {
        $factory = app(PuzzleFactory::class);
        $fen = 'r6k/pp2r2p/4Rp1Q/3p4/8/1N1P2R1/PqP2bPP/7K b - - 0 24';
        $themes = 'crushing hangingPiece long middlegame';
        $meta = $factory->metadata($fen, $themes, 1866);

        Puzzle::query()->create([
            'puzzle_id' => '00008',
            'fen' => $fen,
            'setup_move' => 'f2g3',
            'solution' => 'e6e7 b2b1 b3c1 b1c1 h6c1',
            'rating' => 1866,
            'themes' => $themes,
            'category' => $meta['category'],
            'category_order' => 2,
            'title' => $meta['title'],
            'difficulty' => $meta['difficulty'],
            'hint' => $meta['hint'],
            'side' => 'w',
            'source' => 'https://lichess.org/training/00008',
            'game_url' => 'https://lichess.org/game/787zsVup/black#48',
        ]);

        $this->get(route('puzzles.index'))
            ->assertOk()
            ->assertSee($meta['title'])
            ->assertSee('задач');

        $this->get(route('puzzles.show', '00008'))
            ->assertOk()
            ->assertSee('Найдите лучший ход');

        $response = $this->postJson(route('puzzles.move', '00008'), [
            'from' => 'e6',
            'to' => 'e7',
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('solved_count', 1)
            ->assertJsonStructure(['first' => ['from', 'to', 'san'], 'frames']);
    }
}
