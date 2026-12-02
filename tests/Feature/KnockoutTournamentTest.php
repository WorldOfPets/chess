<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TournamentFormat;
use App\Enums\TournamentStatus;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use App\Services\Chess\GamePlayService;
use App\Services\Chess\GameService;
use App\Services\Tournaments\TournamentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class KnockoutTournamentTest extends TestCase
{
    use RefreshDatabase;

    public function test_knockout_finishes_automatically_and_creates_third_place_match(): void
    {
        $admin = User::factory()->admin()->create();
        $players = User::factory()->count(4)->create();
        $tournament = $this->createKnockout($admin, 4, true);

        foreach ($players as $player) {
            app(TournamentService::class)->join($tournament, $player);
        }

        $tournament = app(TournamentService::class)->start($tournament);
        $this->assertSame(3, $tournament->rounds);
        $this->assertSame(1, $tournament->current_round);

        $semifinals = $tournament->pairings()->where('round', 1)->orderBy('board')->get();
        $this->assertCount(2, $semifinals);

        $play = app(GamePlayService::class);

        foreach ($semifinals as $pairing) {
            $this->confirmTournamentPairing($pairing);
            $play->finish($pairing->game, Game::RESULT_WHITE, Game::REASON_RESIGN);
        }

        $tournament->refresh();
        $this->assertSame(2, $tournament->current_round);
        $this->assertCount(1, $tournament->pairings()->where('round', 2)->get());

        $final = $tournament->pairings()->where('round', 2)->firstOrFail();
        $finalists = [$final->white_user_id, $final->black_user_id];
        $this->assertEqualsCanonicalizing(
            [$semifinals[0]->white_user_id, $semifinals[1]->white_user_id],
            $finalists,
        );

        $this->confirmTournamentPairing($final);
        $play->finish($final->game, Game::RESULT_WHITE, Game::REASON_RESIGN);
        $tournament->refresh();

        $this->assertSame(3, $tournament->current_round);
        $thirdPlace = $tournament->pairings()->where('round', 3)->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$semifinals[0]->black_user_id, $semifinals[1]->black_user_id],
            [$thirdPlace->white_user_id, $thirdPlace->black_user_id],
        );

        $this->confirmTournamentPairing($thirdPlace);
        $play->finish($thirdPlace->game, Game::RESULT_WHITE, Game::REASON_RESIGN);
        $tournament->refresh();

        $this->assertSame(TournamentStatus::Finished, $tournament->status);

        $standings = app(TournamentService::class)->standings($tournament);
        $this->assertCount(4, $standings);
        $this->assertSame('Чемпион', $standings->first()['place_label']);
        $this->assertSame('3-е место', $standings->firstWhere('rank', 3)['place_label']);
    }

    public function test_draw_in_knockout_is_resolved_by_remaining_clock(): void
    {
        $admin = User::factory()->admin()->create();
        $players = User::factory()->count(4)->create();
        $tournament = $this->createKnockout($admin, 4, true);

        foreach ($players as $player) {
            app(TournamentService::class)->join($tournament, $player);
        }

        $tournament = app(TournamentService::class)->start($tournament);
        $play = app(GamePlayService::class);
        $semifinals = $tournament->pairings()->where('round', 1)->orderBy('board')->get();

        foreach ($semifinals as $pairing) {
            $this->confirmTournamentPairing($pairing);
            $pairing->game->update(['white_time_ms' => 120000, 'black_time_ms' => 90000]);
            $play->finish($pairing->game, Game::RESULT_DRAW, Game::REASON_DRAW);
        }

        foreach ($semifinals as $pairing) {
            $pairing->refresh();
            $this->assertSame($pairing->white_user_id, $pairing->winner_user_id);
        }

        $tournament->refresh();
        $final = $tournament->pairings()->where('round', 2)->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$semifinals[0]->white_user_id, $semifinals[1]->white_user_id],
            [$final->white_user_id, $final->black_user_id],
        );

        $this->confirmTournamentPairing($final);
        $final->game->update(['white_time_ms' => 80000, 'black_time_ms' => 110000]);
        $play->finish($final->game, Game::RESULT_DRAW, Game::REASON_DRAW);

        $tournament->refresh();
        $final->refresh();
        $this->assertSame($final->black_user_id, $final->winner_user_id);

        $thirdPlace = $tournament->pairings()->where('round', 3)->firstOrFail();
        $this->confirmTournamentPairing($thirdPlace);
        $play->finish($thirdPlace->game, Game::RESULT_WHITE, Game::REASON_RESIGN);

        $tournament->refresh();
        $this->assertSame(TournamentStatus::Finished, $tournament->status);
        $this->assertSame($final->black_user_id, app(TournamentService::class)->standings($tournament)->first()['id']);
    }

    public function test_32_player_bracket_fills_empty_slots_with_easiest_bots(): void
    {
        $admin = User::factory()->admin()->create();
        $human = User::factory()->create();
        $tournament = $this->createKnockout($admin, 32, true);

        app(TournamentService::class)->join($tournament, $human);

        $tournament = app(TournamentService::class)->start($tournament);
        $tournament->refresh();

        $this->assertSame(6, $tournament->rounds);
        $this->assertSame(1, $tournament->current_round);
        $this->assertSame(31, User::query()->where('is_bot', true)->count());
        $this->assertSame(0, User::query()->where('is_bot', true)->where('bot_level', '!=', 1)->count());
        $this->assertCount(16, $tournament->pairings()->where('round', 1)->get());
        $this->assertCount(16, $tournament->games()->get());

        $humanGame = $tournament->games()
            ->where(fn ($query) => $query->where('white_user_id', $human->id)->orWhere('black_user_id', $human->id))
            ->firstOrFail();

        $this->assertTrue($humanGame->hasBotParticipant());
        $this->assertNotNull($humanGame->autoBotSide());
        $this->assertSame(15, $tournament->games()->where('status', 'finished')->count());
        $this->assertTrue($humanGame->isWaiting());

        $humanPairing = $tournament->pairings()->where('game_id', $humanGame->id)->firstOrFail();
        $this->confirmTournamentPairing($humanPairing);
        $humanGame->refresh();
        $this->assertTrue($humanGame->isActive());

        $this->actingAs($human)
            ->get(route('tournaments.show', $tournament))
            ->assertOk()
            ->assertSee('Сетка плей-офф');

        $humanWins = $humanGame->white_user_id === $human->id ? Game::RESULT_WHITE : Game::RESULT_BLACK;
        app(GamePlayService::class)->finish($humanGame, $humanWins, Game::REASON_RESIGN);

        $tournament->refresh();
        $this->assertSame(2, $tournament->current_round);
        $this->assertCount(8, $tournament->pairings()->where('round', 2)->get());
        $this->assertSame(7, $tournament->games()->where('tournament_round', 2)->where('status', 'finished')->count());
    }

    public function test_scheduled_command_makes_fallback_bot_move_in_knockout_game(): void
    {
        $admin = User::factory()->admin()->create();
        $human = User::factory()->create();
        $bot = User::factory()->create(['is_bot' => true, 'bot_level' => 1]);
        $tournament = Tournament::query()->create([
            'name' => 'Плей-офф — резервный ход',
            'description' => null,
            'status' => TournamentStatus::Running,
            'format' => TournamentFormat::Knockout,
            'max_players' => 4,
            'rounds' => 3,
            'current_round' => 1,
            'fill_with_bots' => true,
            'third_place' => true,
            'initial_seconds' => 300,
            'increment_seconds' => 0,
            'started_at' => now(),
            'created_by' => $admin->id,
        ]);
        $game = app(GameService::class)->createTournamentGame($tournament, 1, $bot, $human);
        $stale = now()->subSeconds(20);
        $game->update([
            'last_move_at' => $stale,
            'last_move_at_ms' => $stale->getTimestampMs(),
        ]);

        $this->artisan('chess:sync-clocks')->assertSuccessful();

        $game->refresh();
        $this->assertSame(1, $game->moves()->count());
        $this->assertSame('b', $game->turn);
        $this->assertNotSame(Game::INITIAL_FEN, $game->fen);
        $this->assertTrue($game->white_user_id === $bot->id);
    }

    private function createKnockout(User $admin, int $size, bool $thirdPlace): Tournament
    {
        return app(TournamentService::class)->create($admin, [
            'name' => 'Плей-офф '.$size,
            'description' => null,
            'format' => TournamentFormat::Knockout->value,
            'max_players' => $size,
            'rounds' => 3,
            'fill_with_bots' => true,
            'third_place' => $thirdPlace,
            'initial_seconds' => 300,
            'increment_seconds' => 0,
            'starts_at' => null,
        ]);
    }
}
