<?php

declare(strict_types=1);

namespace Tests\Feature;

use PChess\Chess\Chess;
use Tests\TestCase;

final class PuzzleFlowTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bank = json_decode((string) file_get_contents(resource_path('puzzles/bank.json')), true);
    }

    public function test_the_catalog_and_a_puzzle_page_are_available(): void
    {
        $puzzle = $this->bank[0];

        $this->get(route('puzzles.index'))
            ->assertOk()
            ->assertSee('Задачки')
            ->assertSee('Дебют');

        $this->get(route('puzzles.show', $puzzle['id']))
            ->assertOk()
            ->assertSee($puzzle['title'])
            ->assertSee('Найдите лучший ход')
            ->assertSee('Показать ответ');
    }

    public function test_a_correct_move_solves_the_puzzle_and_stores_progress(): void
    {
        $puzzle = $this->bank[0];
        $from = substr($puzzle['first_move'], 0, 2);
        $to = substr($puzzle['first_move'], 2, 2);

        $response = $this->postJson(route('puzzles.move', $puzzle['id']), [
            'from' => $from,
            'to' => $to,
            'promotion' => strlen($puzzle['first_move']) > 4 ? substr($puzzle['first_move'], 4, 1) : null,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('correct', true)
            ->assertJsonPath('solved_count', 1)
            ->assertJsonStructure([
                'message',
                'board_html',
                'first' => ['from', 'to', 'san'],
                'frames',
                'line',
                'next_url',
            ])
            ->assertJsonPath('first.san', $puzzle['first_san']);

        $this->assertContains($puzzle['id'], (array) session('puzzles.solved', []));
    }

    public function test_a_legal_but_wrong_move_is_rejected_without_progress(): void
    {
        $puzzle = $this->bank[0];
        $chess = new Chess($puzzle['fen']);
        $wrong = null;

        foreach ($chess->moves() as $move) {
            $uci = $move->from.$move->to.($move->promotion ?? '');

            if ($uci !== $puzzle['first_move']) {
                $wrong = $move;
                break;
            }
        }

        $this->assertNotNull($wrong);

        $response = $this->postJson(route('puzzles.move', $puzzle['id']), [
            'from' => $wrong->from,
            'to' => $wrong->to,
            'promotion' => $wrong->promotion,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('correct', false)
            ->assertJsonStructure(['message', 'hint']);

        $this->assertNotContains($puzzle['id'], (array) session('puzzles.solved', []));
    }

    public function test_reveal_shows_the_answer_without_marking_the_puzzle_solved(): void
    {
        $puzzle = $this->bank[4];

        $response = $this->postJson(route('puzzles.reveal', $puzzle['id']));

        $response
            ->assertOk()
            ->assertJsonPath('correct', false)
            ->assertJsonPath('revealed', true)
            ->assertJsonStructure(['message', 'board_html', 'first', 'frames', 'line']);

        $this->assertNotContains($puzzle['id'], (array) session('puzzles.solved', []));
    }
}
