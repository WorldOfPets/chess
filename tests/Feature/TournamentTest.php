<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TournamentStatus;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Chess\GamePlayService;
use App\Services\Tournaments\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class TournamentTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_create_tournament(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($user)->get(route('admin.tournaments.create'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.tournaments.store'), $this->payload())->assertForbidden();

        $this->actingAs($admin)
            ->post(route('admin.tournaments.store'), $this->payload())
            ->assertRedirect();

        $tournament = Tournament::query()->firstOrFail();
        $this->assertSame('Осенний кубок', $tournament->name);
        $this->assertSame(120, $tournament->max_players);
        $this->assertSame(300, $tournament->initial_seconds);
        $this->assertSame(3, $tournament->increment_seconds);
        $this->assertSame(TournamentStatus::Registration, $tournament->status);
    }

    public function test_admin_can_create_knockout_with_computed_six_rounds(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.tournaments.store'), $this->payload([
                'format' => 'knockout',
                'max_players' => 32,
                'rounds' => 3,
                'fill_with_bots' => '1',
                'third_place' => '1',
            ]))
            ->assertRedirect();

        $tournament = Tournament::query()->latest('id')->firstOrFail();

        $this->assertSame('knockout', $tournament->format->value);
        $this->assertSame(32, $tournament->max_players);
        $this->assertSame(6, $tournament->rounds);
        $this->assertTrue($tournament->fill_with_bots);
        $this->assertTrue($tournament->third_place);
    }

    public function test_admin_can_create_four_player_knockout_with_two_rounds(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.tournaments.store'), $this->payload([
                'format' => 'knockout',
                'max_players' => 4,
                'rounds' => 2,
                'fill_with_bots' => '1',
                'third_place' => '0',
            ]))
            ->assertRedirect();

        $tournament = Tournament::query()->latest('id')->firstOrFail();

        $this->assertSame('knockout', $tournament->format->value);
        $this->assertSame(4, $tournament->max_players);
        $this->assertSame(2, $tournament->rounds);
        $this->assertFalse($tournament->third_place);
    }

    public function test_admin_can_fill_swiss_with_bots_and_start_with_one_human(): void
    {
        $admin = User::factory()->admin()->create();
        $human = User::factory()->create();
        $tournament = $this->tournaments()->create($admin, [
            'name' => 'Швейцарка с ботами',
            'description' => null,
            'format' => 'swiss',
            'max_players' => 8,
            'rounds' => 3,
            'initial_seconds' => 300,
            'increment_seconds' => 0,
            'starts_at' => null,
        ]);
        $this->tournaments()->join($tournament, $human);

        $this->actingAs($admin)
            ->get(route('admin.tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Заполнить ботами (7) и начать');

        $this->actingAs($admin)
            ->post(route('admin.tournaments.start-with-bots', $tournament))
            ->assertRedirect(route('admin.tournaments.show', $tournament));

        $tournament->refresh();

        $this->assertSame(TournamentStatus::Running, $tournament->status);
        $this->assertSame(8, $tournament->participants()->count());
        $this->assertSame(7, User::query()->where('is_bot', true)->count());
        $this->assertCount(4, $tournament->pairings()->where('round', 1)->get());
        $this->assertSame(3, $tournament->games()->where('status', 'finished')->count());

        $humanGame = $tournament->games()
            ->where(fn ($query) => $query->where('white_user_id', $human->id)->orWhere('black_user_id', $human->id))
            ->firstOrFail();

        $this->assertTrue($humanGame->hasBotParticipant());
        $this->assertTrue($humanGame->isWaiting());

        $humanPairing = $tournament->pairings()->where('game_id', $humanGame->id)->firstOrFail();
        $this->confirmTournamentPairing($humanPairing);
        $this->assertTrue($humanGame->refresh()->isActive());
    }

    public function test_admin_can_fill_knockout_with_bots_even_when_option_is_disabled(): void
    {
        $admin = User::factory()->admin()->create();
        $human = User::factory()->create();
        $tournament = $this->tournaments()->create($admin, [
            'name' => 'Плей-офф с ботами',
            'description' => null,
            'format' => 'knockout',
            'max_players' => 8,
            'rounds' => 3,
            'fill_with_bots' => false,
            'third_place' => true,
            'initial_seconds' => 300,
            'increment_seconds' => 0,
            'starts_at' => null,
        ]);
        $this->tournaments()->join($tournament, $human);

        $this->actingAs($admin)
            ->post(route('admin.tournaments.start-with-bots', $tournament))
            ->assertRedirect(route('admin.tournaments.show', $tournament));

        $tournament->refresh();

        $this->assertSame(TournamentStatus::Running, $tournament->status);
        $this->assertTrue($tournament->fill_with_bots);
        $this->assertSame(8, $tournament->participants()->count());
        $this->assertCount(4, $tournament->pairings()->where('round', 1)->get());
        $this->assertSame(3, $tournament->games()->where('status', 'finished')->count());

        $humanGame = $tournament->games()
            ->where(fn ($query) => $query->where('white_user_id', $human->id)->orWhere('black_user_id', $human->id))
            ->firstOrFail();

        $this->assertTrue($humanGame->isWaiting());

        $humanPairing = $tournament->pairings()->where('game_id', $humanGame->id)->firstOrFail();
        $this->confirmTournamentPairing($humanPairing);
        $this->assertTrue($humanGame->refresh()->isActive());
    }

    public function test_fill_with_bots_requires_one_real_participant(): void
    {
        $admin = User::factory()->admin()->create();
        $tournament = $this->tournaments()->create($admin, [
            'name' => 'Пустая швейцарка',
            'description' => null,
            'format' => 'swiss',
            'max_players' => 4,
            'rounds' => 3,
            'initial_seconds' => 300,
            'increment_seconds' => 0,
            'starts_at' => null,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.tournaments.start-with-bots', $tournament))
            ->assertSessionHasErrors('tournament');

        $tournament->refresh();

        $this->assertSame(TournamentStatus::Registration, $tournament->status);
        $this->assertSame(0, $tournament->participants()->count());
        $this->assertSame(0, User::query()->where('is_bot', true)->count());
    }

    public function test_121_players_is_rejected_by_validation(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.tournaments.store'), $this->payload(['max_players' => 121]))
            ->assertSessionHasErrors('max_players');

        $this->assertSame(0, Tournament::query()->count());
    }

    public function test_capacity_is_enforced_server_side(): void
    {
        $admin = User::factory()->admin()->create();
        $users = User::factory()->count(3)->create();
        $tournament = $this->tournament($admin, maxPlayers: 2);

        $this->tournaments()->join($tournament, $users[0]);
        $this->tournaments()->join($tournament, $users[1]);

        $this->actingAs($users[2])
            ->post(route('tournaments.join', $tournament))
            ->assertSessionHasErrors('tournament');

        $this->assertSame(2, $tournament->participants()->count());
    }

    public function test_start_creates_pairings_games_and_bye_for_odd_count(): void
    {
        $admin = User::factory()->admin()->create();
        $users = User::factory()->count(5)->create();
        $tournament = $this->tournament($admin, maxPlayers: 120, rounds: 3);

        foreach ($users as $user) {
            $this->tournaments()->join($tournament, $user);
        }

        $tournament = $this->tournaments()->start($tournament);

        $this->assertSame(TournamentStatus::Running, $tournament->status);
        $this->assertSame(1, $tournament->current_round);
        $this->assertSame(3, $tournament->pairings()->count());
        $this->assertSame(2, $tournament->games()->count());

        $bye = $tournament->pairings()->where('is_bye', true)->firstOrFail();
        $this->assertNotNull($bye->white_user_id);
        $this->assertSame('1-0', $bye->result);

        $table = $this->tournaments()->standings($tournament);
        $this->assertCount(5, $table);
        $this->assertSame(1.0, $table->first()['score']);
    }

    public function test_tournament_game_waits_for_both_players_to_confirm_ready(): void
    {
        $admin = User::factory()->admin()->create();
        $white = User::factory()->create();
        $black = User::factory()->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);
        $this->tournaments()->join($tournament, $white);
        $this->tournaments()->join($tournament, $black);
        $tournament = $this->tournaments()->start($tournament);

        $pairing = $tournament->pairings()->where('round', 1)->firstOrFail();
        $game = $pairing->game()->firstOrFail();

        $this->assertTrue($game->isWaiting());
        $this->assertNull($game->started_at);
        $this->assertNull($pairing->white_ready_at);
        $this->assertNull($pairing->black_ready_at);

        $this->actingAs($white)
            ->get(route('games.show', $game))
            ->assertOk()
            ->assertSee('Я готов')
            ->assertSee('Партия ждёт игроков');

        $this->actingAs($white)
            ->postJson(route('games.ready', $game))
            ->assertOk()
            ->assertJsonPath('status', 'waiting')
            ->assertJsonPath('ready_for_you', true)
            ->assertJsonPath('opponent_ready', false);

        $this->assertTrue($game->refresh()->isWaiting());

        $this->actingAs($black)
            ->postJson(route('games.ready', $game))
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('ready_for_you', true)
            ->assertJsonPath('opponent_ready', true);

        $game->refresh();

        $this->assertTrue($game->isActive());
        $this->assertNotNull($game->started_at);
        $this->assertNotNull($game->last_move_at);
        $this->assertSame('w', $game->turn);
    }

    public function test_admin_can_block_participant_and_their_game_is_forfeited(): void
    {
        $admin = User::factory()->admin()->create();
        $white = User::factory()->create();
        $black = User::factory()->create();
        $tournament = $this->tournament($admin, maxPlayers: 2, rounds: 3);
        $this->tournaments()->join($tournament, $white);
        $this->tournaments()->join($tournament, $black);
        $tournament = $this->tournaments()->start($tournament);

        $pairing = $tournament->pairings()->firstOrFail();
        $this->confirmTournamentPairing($pairing);
        $game = $pairing->game()->firstOrFail();
        $loserId = (int) $game->white_user_id;
        $participant = $tournament->participants()->where('user_id', $loserId)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.tournaments.participants.block', [$tournament, $participant]))
            ->assertRedirect(route('admin.tournaments.show', $tournament));

        $participant->refresh();
        $game->refresh();
        $pairing->refresh();

        $this->assertSame('blocked', $participant->status);
        $this->assertNotNull($participant->blocked_at);
        $this->assertTrue($game->isFinished());
        $this->assertSame(Game::RESULT_BLACK, $game->result);
        $this->assertSame(Game::REASON_BLOCKED, $game->result_reason);
        $this->assertSame('0-1', $pairing->result);
        $this->assertCount(1, $this->tournaments()->standings($tournament));

        $this->actingAs($admin)
            ->post(route('admin.tournaments.participants.unblock', [$tournament, $participant]))
            ->assertRedirect(route('admin.tournaments.show', $tournament));

        $this->assertSame('active', $participant->refresh()->status);
        $this->assertNull($participant->blocked_at);
    }

    public function test_blocked_participant_cannot_rejoin_registration_tournament(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $tournament = $this->tournament($admin);
        $this->tournaments()->join($tournament, $user);
        $participant = $tournament->participants()->where('user_id', $user->id)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.tournaments.participants.block', [$tournament, $participant]))
            ->assertRedirect(route('admin.tournaments.show', $tournament));

        $this->actingAs($user)
            ->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Вы заблокированы в этом турнире');

        $this->actingAs($user)
            ->post(route('tournaments.join', $tournament))
            ->assertSessionHasErrors('tournament');

        $this->actingAs($user)
            ->delete(route('tournaments.leave', $tournament))
            ->assertSessionHasErrors('tournament');

        $this->assertSame('blocked', $participant->refresh()->status);
    }

    public function test_authenticated_user_can_watch_tournament_game_as_spectator(): void
    {
        $admin = User::factory()->admin()->create();
        $white = User::factory()->create();
        $black = User::factory()->create();
        $spectator = User::factory()->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);
        $this->tournaments()->join($tournament, $white);
        $this->tournaments()->join($tournament, $black);
        $tournament = $this->tournaments()->start($tournament);

        $pairing = $tournament->pairings()->where('round', 1)->firstOrFail();
        $this->confirmTournamentPairing($pairing);
        $game = $pairing->game()->firstOrFail();

        $this->actingAs($spectator)
            ->get(route('games.show', ['game' => $game, 'watch' => 1]))
            ->assertOk()
            ->assertSee('Режим зрителя');

        $this->actingAs($spectator)
            ->getJson(route('games.state', $game))
            ->assertOk()
            ->assertJsonPath('your_side', null)
            ->assertJsonPath('is_tournament', true)
            ->assertJsonPath('can_move', false);

        $this->actingAs($spectator)
            ->postJson(route('games.move', $game), ['from' => 'e2', 'to' => 'e4'])
            ->assertForbidden();
    }

    public function test_finished_game_updates_pairing_and_standings(): void
    {
        $admin = User::factory()->admin()->create();
        $white = User::factory()->create();
        $black = User::factory()->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);
        $this->tournaments()->join($tournament, $white);
        $this->tournaments()->join($tournament, $black);
        $tournament = $this->tournaments()->start($tournament);

        $pairing = $tournament->pairings()->firstOrFail();
        $this->confirmTournamentPairing($pairing);
        $game = $pairing->game()->firstOrFail();
        app(GamePlayService::class)->finish($game, Game::RESULT_WHITE, Game::REASON_RESIGN);
        $pairing->refresh();

        $this->assertSame('1-0', $pairing->result);

        $table = $this->tournaments()->standings($tournament);
        $this->assertSame(1.0, $table->first()['score']);
        $this->assertSame($game->white_user_id, $table->first()['user']->id);
    }

    public function test_next_round_waits_for_all_games_and_avoids_immediate_rematch(): void
    {
        $admin = User::factory()->admin()->create();
        $users = User::factory()->count(4)->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);

        foreach ($users as $user) {
            $this->tournaments()->join($tournament, $user);
        }

        $tournament = $this->tournaments()->start($tournament);

        try {
            $this->tournaments()->startNextRound($tournament);
            $this->fail('Ожидалась ошибка незавершённых партий.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Сначала завершите партии', $exception->getMessage());
        }

        foreach ($tournament->pairings()->with('game')->get() as $pairing) {
            $this->confirmTournamentPairing($pairing);
            app(GamePlayService::class)->finish($pairing->game, Game::RESULT_DRAW, Game::REASON_DRAW);
        }

        $tournament = $this->tournaments()->startNextRound($tournament);
        $tournament->refresh();

        $this->assertSame(2, $tournament->current_round);
        $this->assertSame(2, $tournament->pairings()->where('round', 2)->count());

        $roundOne = $tournament->pairings()->where('round', 1)->get()
            ->map(fn ($pairing) => $this->pairKey($pairing->white_user_id, $pairing->black_user_id))
            ->all();

        $roundTwo = $tournament->pairings()->where('round', 2)->get()
            ->map(fn ($pairing) => $this->pairKey($pairing->white_user_id, $pairing->black_user_id))
            ->all();

        $this->assertEmpty(array_intersect($roundOne, $roundTwo));
    }

    public function test_pending_round_error_does_not_roll_back_expired_game_result(): void
    {
        $admin = User::factory()->admin()->create();
        $users = User::factory()->count(4)->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);

        foreach ($users as $user) {
            $this->tournaments()->join($tournament, $user);
        }

        $tournament = $this->tournaments()->start($tournament);

        foreach ($tournament->pairings()->get() as $pairing) {
            $this->confirmTournamentPairing($pairing);
        }

        $games = $tournament->games()->orderBy('id')->get();
        $expired = $games[0];
        $expired->last_move_at = now()->subMinutes(6);
        $expired->last_move_at_ms = now()->subMinutes(6)->getTimestampMs();
        $expired->save();

        try {
            $this->tournaments()->startNextRound($tournament);
            $this->fail('Ожидалась ошибка из-за незавершённой второй партии.');
        } catch (ValidationException) {
            // Expected: the other game is still running.
        }

        $expired->refresh();
        $this->assertTrue($expired->isFinished());
        $this->assertSame(Game::REASON_TIMEOUT, $expired->result_reason);
        $this->assertNotNull($tournament->pairings()->where('game_id', $expired->id)->firstOrFail()->result);
        $this->assertTrue($games[1]->refresh()->isActive());
    }

    public function test_admin_can_advance_round_over_http(): void
    {
        $admin = User::factory()->admin()->create();
        $users = User::factory()->count(2)->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);

        foreach ($users as $user) {
            $this->tournaments()->join($tournament, $user);
        }

        $this->actingAs($admin)
            ->post(route('admin.tournaments.start', $tournament))
            ->assertRedirect(route('admin.tournaments.show', $tournament));

        $tournament->refresh();
        $this->assertSame(1, $tournament->current_round);

        foreach ($tournament->pairings()->with('game')->get() as $pairing) {
            $this->confirmTournamentPairing($pairing);
            app(GamePlayService::class)->finish($pairing->game, Game::RESULT_DRAW, Game::REASON_DRAW);
        }

        $this->actingAs($admin)
            ->post(route('admin.tournaments.next-round', $tournament))
            ->assertRedirect(route('admin.tournaments.show', $tournament));

        $tournament->refresh();
        $this->assertSame(2, $tournament->current_round);
    }

    public function test_finishing_tournament_aborts_open_games(): void
    {
        $admin = User::factory()->admin()->create();
        $users = User::factory()->count(2)->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);

        foreach ($users as $user) {
            $this->tournaments()->join($tournament, $user);
        }

        $tournament = $this->tournaments()->start($tournament);
        $game = $tournament->games()->firstOrFail();

        $this->tournaments()->finish($tournament);

        $tournament->refresh();
        $game->refresh();

        $this->assertSame(TournamentStatus::Finished, $tournament->status);
        $this->assertSame('aborted', $game->status->value);
        $this->assertSame(0, $this->tournaments()->pendingGamesCount($tournament));
        $this->assertNull($tournament->pairings()->firstOrFail()->result);

        $table = $this->tournaments()->standings($tournament);
        $this->assertSame(0, $table->first()['games']);
    }

    public function test_finish_scores_expired_game_before_aborting(): void
    {
        $admin = User::factory()->admin()->create();
        $users = User::factory()->count(2)->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);

        foreach ($users as $user) {
            $this->tournaments()->join($tournament, $user);
        }

        $tournament = $this->tournaments()->start($tournament);
        $pairing = $tournament->pairings()->firstOrFail();
        $this->confirmTournamentPairing($pairing);
        $game = $pairing->game()->firstOrFail();
        $game->last_move_at = now()->subMinutes(6);
        $game->last_move_at_ms = now()->subMinutes(6)->getTimestampMs();
        $game->save();

        $this->tournaments()->finish($tournament);

        $game->refresh();
        $this->assertTrue($game->isFinished());
        $this->assertSame(Game::REASON_TIMEOUT, $game->result_reason);
        $this->assertSame(Game::RESULT_BLACK, $game->result);
        $this->assertNotNull($tournament->pairings()->firstOrFail()->result);
    }

    public function test_registration_tournament_cannot_be_finished_as_running(): void
    {
        $admin = User::factory()->admin()->create();
        $tournament = $this->tournament($admin, maxPlayers: 8, rounds: 3);

        $this->expectException(ValidationException::class);
        $this->tournaments()->finish($tournament);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Осенний кубок',
            'description' => 'Швейцарка на вечер.',
            'max_players' => 120,
            'rounds' => 7,
            'initial_minutes' => 5,
            'increment' => 3,
            'starts_at' => '2026-12-10T19:00',
        ], $overrides);
    }

    private function tournament(User $admin, int $maxPlayers = 8, int $rounds = 3): Tournament
    {
        return $this->tournaments()->create($admin, [
            'name' => 'Тестовый турнир',
            'description' => null,
            'max_players' => $maxPlayers,
            'rounds' => $rounds,
            'initial_seconds' => 300,
            'increment_seconds' => 0,
            'starts_at' => null,
        ]);
    }

    private function tournaments(): TournamentService
    {
        return app(TournamentService::class);
    }

    private function pairKey(?int $a, ?int $b): string
    {
        $a ??= 0;
        $b ??= 0;

        return $a < $b ? $a.':'.$b : $b.':'.$a;
    }
}
