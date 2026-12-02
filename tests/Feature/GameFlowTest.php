<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\GameStatus;
use App\Models\Game;
use App\Models\GameMove;
use App\Models\GameMoveAnalysis;
use App\Models\User;
use App\Services\Chess\GamePlayService;
use App\Services\Chess\GameService;
use App\Services\Chess\MoveAnalysisService;
use App\Services\Tournaments\TournamentService;
use App\Support\GameCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class GameFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_bot_game_accepts_only_legal_moves_and_bot_replies(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('games.bot.store'), [
            'level' => 1,
            'side' => 'w',
            'initial_minutes' => 5,
            'increment' => 0,
        ])->assertRedirect();

        $game = Game::query()->firstOrFail();
        $this->assertTrue($game->isBot());
        $this->assertSame(GameStatus::Active, $game->status);
        $this->assertSame('w', $game->turn);

        $this->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e4'])
            ->assertOk()
            ->assertJsonPath('move_count', 1)
            ->assertJsonPath('moves.0', 'e4')
            ->assertJsonPath('turn', 'b');

        $this->postJson(route('games.move', $game), ['from' => 'e7', 'to' => 'e5'])
            ->assertStatus(422);

        $this->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e5'])
            ->assertStatus(422);

        $this->postJson(route('games.bot-move', $game))
            ->assertOk()
            ->assertJsonPath('move_count', 2)
            ->assertJsonPath('turn', 'w');
    }

    public function test_state_reports_clear_outcome_for_win_loss_and_draw(): void
    {
        $user = User::factory()->create();
        $games = app(GameService::class);
        $play = app(GamePlayService::class);

        $winGame = $games->createBotGame($user, 'Игрок', 1, 'w', 300, 0);
        $this->assertNull($play->state($winGame, 'w')['outcome']);

        $play->finish($winGame, Game::RESULT_WHITE, Game::REASON_RESIGN);
        $this->assertSame('win', $play->state($winGame, 'w')['outcome']);
        $this->assertSame('loss', $play->state($winGame, 'b')['outcome']);
        $this->assertSame('neutral', $play->state($winGame, null)['outcome']);

        $drawGame = $games->createBotGame($user, 'Игрок', 1, 'w', 300, 0);
        $play->finish($drawGame, Game::RESULT_DRAW, Game::REASON_DRAW);

        $this->assertSame('draw', $play->state($drawGame, 'w')['outcome']);
        $this->assertSame('draw', $play->state($drawGame, 'b')['outcome']);
    }

    public function test_finished_game_page_renders_clear_outcome_overlay(): void
    {
        $user = User::factory()->create();
        $games = app(GameService::class);
        $play = app(GamePlayService::class);

        $winGame = $games->createBotGame($user, 'Игрок', 1, 'w', 300, 0);
        $play->finish($winGame, Game::RESULT_WHITE, Game::REASON_CHECKMATE);

        $this->actingAs($user)
            ->get(route('games.show', $winGame))
            ->assertOk()
            ->assertSee('class="result-overlay is-win"', false)
            ->assertSee('Победа')
            ->assertSee('Мат');

        $drawGame = $games->createBotGame($user, 'Игрок', 1, 'w', 300, 0);
        $play->finish($drawGame, Game::RESULT_DRAW, Game::REASON_DRAW);

        $this->actingAs($user)
            ->get(route('games.show', $drawGame))
            ->assertOk()
            ->assertSee('class="result-overlay is-draw"', false)
            ->assertSee('Ничья')
            ->assertSee('½–½');
    }

    public function test_move_analysis_saves_and_classifies_each_move(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, 'Игрок', 1, 'w', 300, 0);
        $play = app(GamePlayService::class);

        $game = $play->applyMove($game, 'w', 'e2', 'e4');
        $game = $play->applyMove($game, 'b', 'e7', 'e5');
        $game = $play->applyMove($game, 'w', 'g1', 'f3');
        $game = $play->applyMove($game, 'b', 'b8', 'c6');

        $rows = app(MoveAnalysisService::class)->analyze($game, 1);

        $this->assertCount(4, $rows);
        $this->assertSame(4, GameMoveAnalysis::query()->where('game_id', $game->id)->count());
        $this->assertContains($rows->first()->classification, [
            GameMoveAnalysis::BEST,
            GameMoveAnalysis::GOOD,
            GameMoveAnalysis::INACCURACY,
            GameMoveAnalysis::MISTAKE,
            GameMoveAnalysis::BLUNDER,
            GameMoveAnalysis::UNRATED,
        ]);
    }

    public function test_finished_game_can_be_analyzed_from_game_page(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, 'Игрок', 1, 'w', 300, 0);
        $play = app(GamePlayService::class);

        $game = $play->applyMove($game, 'w', 'e2', 'e4');
        $game = $play->applyMove($game, 'b', 'e7', 'e5');
        $play->finish($game, Game::RESULT_DRAW, Game::REASON_DRAW);

        $this->actingAs($user)
            ->get(route('games.show', $game))
            ->assertOk()
            ->assertSee('Разобрать партию');

        $this->actingAs($user)
            ->post(route('games.analysis', $game))
            ->assertRedirect();

        $this->assertDatabaseCount('game_move_analyses', 2);
        $this->assertSame(2, GameMoveAnalysis::query()->where('game_id', $game->id)->count());

        $this->actingAs($user)
            ->get(route('games.show', $game))
            ->assertOk()
            ->assertSee('Средняя потеря')
            ->assertSee('Анализ')
            ->assertSee('data-review-prev', false)
            ->assertSee('data-analysis-comment', false);
    }

    public function test_active_game_cannot_be_analyzed(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, 'Игрок', 1, 'w', 300, 0);

        $this->actingAs($user)
            ->post(route('games.analysis', $game))
            ->assertSessionHasErrors('analysis');

        $this->assertDatabaseCount('game_move_analyses', 0);
    }

    public function test_guest_can_create_online_game_and_receives_a_session_seat(): void
    {
        $response = $this->post(route('games.online.store'), [
            'player_name' => 'Гость',
            'side' => 'w',
            'initial_minutes' => 5,
            'increment' => 2,
        ])->assertRedirect();

        $game = Game::query()->firstOrFail();
        $this->assertTrue($game->isWaiting());
        $this->assertSame('w', $game->creator_side);
        $this->assertSame('w', session('chess.seats.'.$game->id));

        $response->assertSessionHas('status');

        $this->get(route('games.show', $game))
            ->assertOk()
            ->assertSee($game->code)
            ->assertSee('qr-card', false);
    }

    public function test_second_guest_joins_by_code_and_becomes_opponent(): void
    {
        $game = app(GameService::class)->createOnlineGame(null, 'Создатель', 'w', 300, 0);

        $this->post(route('games.join', $game), ['player_name' => 'Соперник'])
            ->assertRedirect(route('games.show', $game));

        $game->refresh();

        $this->assertTrue($game->isActive());
        $this->assertSame('Соперник', $game->black_name);
        $this->assertSame('b', session('chess.seats.'.$game->id));
    }

    public function test_guest_can_join_by_displayed_code_with_space(): void
    {
        $game = app(GameService::class)->createOnlineGame(null, 'Создатель', 'w', 300, 0);
        $display = GameCode::display($game->code);
        $this->assertStringContainsString(' ', $display);

        $this->post(route('join.store'), [
            'code' => $display,
            'player_name' => 'Второй',
        ])->assertRedirect(route('games.show', $game->refresh()));

        $this->assertTrue($game->isActive());
        $this->assertSame('Второй', $game->black_name);
    }

    public function test_guest_without_seat_cannot_move_but_can_spectate(): void
    {
        $game = app(GameService::class)->createOnlineGame(null, 'Создатель', 'w', 300, 0);
        app(GameService::class)->joinOnlineGame($game, null, 'Соперник');
        $game->refresh();

        $this->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e4'])
            ->assertForbidden();

        $this->getJson(route('games.state', $game))
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('your_side', null);
    }

    public function test_turn_order_and_resignation(): void
    {
        $white = User::factory()->create();
        $black = User::factory()->create();

        $game = app(GameService::class)->createOnlineGame($white, $white->name, 'w', 300, 0);
        app(GameService::class)->joinOnlineGame($game, $black, $black->name);
        $game->refresh();

        $this->actingAs($black)
            ->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e4'])
            ->assertStatus(422);

        $this->actingAs($white)
            ->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e4'])
            ->assertOk();

        $this->actingAs($black)
            ->postJson(route('games.resign', $game))
            ->assertOk()
            ->assertJsonPath('status', 'finished')
            ->assertJsonPath('result', Game::RESULT_WHITE)
            ->assertJsonPath('reason', Game::REASON_RESIGN);
    }

    public function test_fools_mate_is_detected_automatically(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, $user->name, 1, 'w', 300, 0);
        $play = app(GamePlayService::class);

        $game = $play->applyMove($game, 'w', 'f2', 'f3');
        $game = $play->applyMove($game, 'b', 'e7', 'e5');
        $game = $play->applyMove($game, 'w', 'g2', 'g4');
        $game = $play->applyMove($game, 'b', 'd8', 'h4');

        $this->assertTrue($game->isFinished());
        $this->assertSame(Game::RESULT_BLACK, $game->result);
        $this->assertSame(Game::REASON_CHECKMATE, $game->result_reason);
        $this->assertSame('Qh4#', GameMove::query()->orderByDesc('ply')->first()->san);
    }

    public function test_timeout_finishes_game_for_opponent(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, $user->name, 1, 'w', 60, 0);
        $game->last_move_at = now()->subSeconds(61);
        $game->last_move_at_ms = now()->subSeconds(61)->getTimestampMs();
        $game->save();

        app(GamePlayService::class)->syncClock($game);

        $game->refresh();
        $this->assertTrue($game->isFinished());
        $this->assertSame(Game::RESULT_BLACK, $game->result);
        $this->assertSame(Game::REASON_TIMEOUT, $game->result_reason);
        $this->assertSame(0, $game->white_time_ms);
    }

    public function test_move_after_timeout_returns_finished_game_without_rolling_back_result(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, $user->name, 1, 'w', 60, 0);
        $game->last_move_at = now()->subSeconds(61);
        $game->last_move_at_ms = now()->subSeconds(61)->getTimestampMs();
        $game->save();

        $this->actingAs($user)
            ->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e4'])
            ->assertOk()
            ->assertJsonPath('status', 'finished')
            ->assertJsonPath('reason', Game::REASON_TIMEOUT)
            ->assertJsonPath('result', Game::RESULT_BLACK);

        $game->refresh();
        $this->assertTrue($game->isFinished());
        $this->assertSame(Game::REASON_TIMEOUT, $game->result_reason);
        $this->assertSame(0, $game->moves()->count());
    }

    public function test_stale_clock_sync_cannot_overwrite_a_new_move(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, $user->name, 1, 'w', 60, 0);
        $stale = Game::query()->findOrFail($game->id);
        $game = app(GamePlayService::class)->applyMove($game, 'w', 'e2', 'e4');

        $stale->last_move_at = now()->subMinutes(10);
        $stale->last_move_at_ms = now()->subMinutes(10)->getTimestampMs();

        app(GamePlayService::class)->syncClock($stale);

        $game->refresh();
        $this->assertTrue($game->isActive());
        $this->assertSame(1, $game->moves()->count());
        $this->assertSame('b', $game->turn);
        $this->assertNotNull($game->last_move_at_ms);
    }

    public function test_draw_cannot_be_offered_after_flag_falls(): void
    {
        $white = User::factory()->create();
        $black = User::factory()->create();
        $game = app(GameService::class)->createOnlineGame($white, $white->name, 'w', 60, 0);
        app(GameService::class)->joinOnlineGame($game, $black, $black->name);
        $game->refresh();
        $game->last_move_at = now()->subSeconds(61);
        $game->last_move_at_ms = now()->subSeconds(61)->getTimestampMs();
        $game->save();

        try {
            app(GamePlayService::class)->offerDraw($game, 'w');
            $this->fail('Ожидалась ошибка: время истекло.');
        } catch (ValidationException) {
            // Expected.
        }

        $game->refresh();
        $this->assertTrue($game->isFinished());
        $this->assertSame(Game::REASON_TIMEOUT, $game->result_reason);
    }

    public function test_player_names_in_meta_tags_are_escaped(): void
    {
        $game = app(GameService::class)->createOnlineGame(null, 'Организатор', 'w', 300, 0);
        $game->white_name = '"><svg onload=alert(1)>';
        $game->save();

        $this->get(route('games.show', $game))
            ->assertOk()
            ->assertDontSee('<svg onload=alert', false)
            ->assertSee('&lt;svg onload=alert', false);
    }

    public function test_draw_offer_can_be_accepted(): void
    {
        $white = User::factory()->create();
        $black = User::factory()->create();
        $game = app(GameService::class)->createOnlineGame($white, $white->name, 'w', 300, 0);
        app(GameService::class)->joinOnlineGame($game, $black, $black->name);
        $game->refresh();

        $play = app(GamePlayService::class);
        $game = $play->offerDraw($game, 'w');
        $this->assertSame('w', $game->draw_offer_by);

        $game = $play->respondDraw($game, 'b', true);

        $this->assertTrue($game->isFinished());
        $this->assertSame(Game::RESULT_DRAW, $game->result);
        $this->assertSame(Game::REASON_DRAW, $game->result_reason);
    }

    public function test_pgn_export_contains_headers_and_moves(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, $user->name, 1, 'w', 300, 0);
        $play = app(GamePlayService::class);
        $game = $play->applyMove($game, 'w', 'e2', 'e4');
        $game = $play->applyMove($game, 'b', 'e7', 'e5');

        $this->actingAs($user)
            ->get(route('games.pgn', $game))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/x-chess-pgn; charset=UTF-8')
            ->assertSee('[White "'.$game->white_name.'"]', false)
            ->assertSee('1. e4 e5', false);
    }

    public function test_array_move_payload_returns_validation_error_not_500(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, $user->name, 1, 'w', 300, 0);

        $this->actingAs($user)
            ->postJson(route('games.move', $game), ['from' => ['e2'], 'to' => ['e4']])
            ->assertStatus(422);
    }

    public function test_invalid_promotion_payload_is_rejected(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, $user->name, 1, 'w', 300, 0);
        $game->fen = '8/P6k/8/8/8/8/8/K7 w - - 0 1';
        $game->turn = 'w';
        $game->save();

        $this->actingAs($user)
            ->postJson(route('games.move', $game), ['from' => 'a7', 'to' => 'a8', 'promotion' => 'x'])
            ->assertStatus(422);
    }

    public function test_state_endpoint_requires_auth_for_tournament_game(): void
    {
        $admin = User::factory()->admin()->create();
        $white = User::factory()->create();
        $black = User::factory()->create();

        $tournament = app(TournamentService::class)->create($admin, [
            'name' => 'Закрытый турнир',
            'description' => null,
            'max_players' => 8,
            'rounds' => 3,
            'initial_seconds' => 300,
            'increment_seconds' => 0,
            'starts_at' => null,
        ]);
        app(TournamentService::class)->join($tournament, $white);
        app(TournamentService::class)->join($tournament, $black);
        app(TournamentService::class)->start($tournament);

        $game = $tournament->games()->firstOrFail();

        $this->getJson(route('games.state', $game))->assertUnauthorized();
    }

    public function test_white_can_castle_kingside_and_rook_moves_to_f1(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, 'Тест', 1, 'w', 300, 0);
        $fen = 'r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1';

        $game->update(['fen' => $fen, 'initial_fen' => $fen, 'turn' => 'w']);

        $this->actingAs($user)
            ->postJson(route('games.move', $game), ['from' => 'e1', 'to' => 'g1'])
            ->assertOk()
            ->assertJsonPath('moves.0', 'O-O')
            ->assertJsonPath('turn', 'b');

        $game->refresh();

        $this->assertStringContainsString('R4RK1 b kq', $game->fen);
        $this->assertSame('O-O', $game->moves()->firstOrFail()->san);
    }

    public function test_black_can_castle_queenside_and_rook_moves_to_d8(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, 'Тест', 1, 'b', 300, 0);
        $fen = 'r3k2r/8/8/8/8/8/8/R3K2R b KQkq - 0 1';

        $game->update(['fen' => $fen, 'initial_fen' => $fen, 'turn' => 'b']);

        $this->actingAs($user)
            ->postJson(route('games.move', $game), ['from' => 'e8', 'to' => 'c8'])
            ->assertOk()
            ->assertJsonPath('moves.0', 'O-O-O')
            ->assertJsonPath('turn', 'w');

        $game->refresh();

        $this->assertSame('2kr3r/8/8/8/8/8/8/R3K2R w KQ - 1 2', $game->fen);
        $this->assertSame('O-O-O', $game->moves()->firstOrFail()->san);
    }

    public function test_state_long_poll_returns_304_after_timeout(): void
    {
        config([
            'chess.long_poll.max_wait' => 1,
            'chess.long_poll.interval_ms' => 150,
            'chess.long_poll.max_slots' => 2,
        ]);
        Cache::flush();

        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, 'Тест', 1, 'w', 300, 0);
        $initial = $this->actingAs($user)->getJson(route('games.state', $game))->assertOk()->json();
        $startedAt = microtime(true);

        $this->actingAs($user)
            ->getJson(route('games.state', [
                'game' => $game,
                'since' => $initial['revision'],
                'wait' => 1,
            ]))
            ->assertStatus(304)
            ->assertHeader('X-Long-Poll', 'timeout');

        $this->assertGreaterThanOrEqual(0.8, microtime(true) - $startedAt);
    }

    public function test_state_poll_returns_304_until_the_game_revision_changes(): void
    {
        $user = User::factory()->create();
        $game = app(GameService::class)->createBotGame($user, 'Тест', 1, 'w', 300, 0);
        $initial = $this->actingAs($user)->getJson(route('games.state', $game))->assertOk()->json();

        $this->actingAs($user)
            ->getJson(route('games.state', ['game' => $game, 'since' => $initial['revision']]))
            ->assertStatus(304);

        $this->actingAs($user)
            ->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e4'])
            ->assertOk();

        $this->actingAs($user)
            ->getJson(route('games.state', ['game' => $game, 'since' => $initial['revision']]))
            ->assertOk()
            ->assertJsonPath('move_count', 1)
            ->assertJsonPath('moves.0', 'e4');
    }

    public function test_validation_errors_are_returned_for_invalid_setup(): void
    {
        $this->post(route('games.bot.store'), [
            'level' => 6,
            'side' => 'q',
            'initial_minutes' => 0,
            'increment' => 99,
        ])->assertSessionHasErrors(['level', 'side', 'initial_minutes', 'increment']);

        $this->assertSame(0, Game::query()->count());
    }
}
