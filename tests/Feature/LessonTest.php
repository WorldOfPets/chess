<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LessonProgress;
use App\Models\User;
use App\Services\Lessons\LessonRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PChess\Chess\Chess;
use Tests\TestCase;

final class LessonTest extends TestCase
{
    use RefreshDatabase;

    public function test_lessons_catalog_and_first_lesson_render(): void
    {
        $this->get(route('lessons.index'))
            ->assertOk()
            ->assertSee('Уроки шахмат')
            ->assertSee('Старт: доска и фигуры');

        $this->get(route('lessons.show', 'board-coordinates'))
            ->assertOk()
            ->assertSee('Доска и координаты')
            ->assertSee('data-lesson-state', false)
            ->assertSee('data-lesson-board', false);
    }

    public function test_guest_correct_lesson_move_returns_success_and_saves_session_progress(): void
    {
        $this->postJson(route('lessons.move', 'board-coordinates'), [
            'step' => 1,
            'from' => 'e2',
            'to' => 'e4',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('move.san', 'e4');

        $this->assertNotNull(session('lessons.progress.board-coordinates'));
    }

    public function test_wrong_lesson_move_returns_feedback_without_advancing(): void
    {
        $this->postJson(route('lessons.move', 'board-coordinates'), [
            'step' => 1,
            'from' => 'e2',
            'to' => 'e3',
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Ход по правилам возможен, но в этом уроке нужен другой. Подумайте о цели задания.');
    }

    public function test_authenticated_lesson_progress_is_saved(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('lessons.progress', 'board-coordinates'), ['step' => 1])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(
            2,
            LessonProgress::query()
                ->where('user_id', $user->id)
                ->where('lesson_slug', 'board-coordinates')
                ->value('last_step'),
        );
    }

    public function test_all_lesson_exercises_have_legal_positions_and_moves(): void
    {
        $repository = app(LessonRepository::class);
        $lessons = $repository->allLessons();

        $this->assertGreaterThanOrEqual(100, count($lessons));

        foreach ($lessons as $entry) {
            $lesson = $entry['lesson'];
            $this->assertNotEmpty($lesson['benefit'] ?? null, $lesson['slug']);
            $this->assertSame('Что это даёт', $lesson['steps'][array_key_last($lesson['steps'])]['title'] ?? null, $lesson['slug']);
            $this->assertTrue(
                collect($lesson['steps'])->contains(fn (array $step): bool => $step['type'] === 'demo'),
                $lesson['slug'].' has demo',
            );

            foreach ($lesson['steps'] as $step) {
                $chess = new Chess($step['fen']);

                if ($step['type'] === 'demo') {
                    $probe = new Chess($step['fen']);

                    foreach ($step['line'] as $ply) {
                        $move = $probe->move([
                            'from' => substr($ply['uci'], 0, 2),
                            'to' => substr($ply['uci'], 2, 2),
                            'promotion' => strlen($ply['uci']) > 4 ? substr($ply['uci'], 4, 1) : null,
                        ]);

                        $this->assertNotNull($move, $lesson['slug'].' demo / '.$ply['uci']);
                    }

                    continue;
                }

                if ($step['type'] !== 'move') {
                    continue;
                }

                $this->assertNotEmpty($step['expected'], $lesson['slug']);

                foreach ($step['expected'] as $uci) {
                    $probe = new Chess($step['fen']);
                    $move = $probe->move([
                        'from' => substr($uci, 0, 2),
                        'to' => substr($uci, 2, 2),
                        'promotion' => strlen($uci) > 4 ? substr($uci, 4, 1) : null,
                    ]);

                    $this->assertNotNull($move, $lesson['slug'].' / '.$uci);
                }
            }
        }
    }
}
