<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_render(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('Играть');
        $this->get(route('login'))->assertOk()->assertSee('Вход в клуб');
        $this->get(route('games.bot.create'))->assertOk()->assertSee('Сыграйте с ботом');
        $this->get(route('games.online.create'))->assertOk()->assertSee('Партия с другом');
        $this->get(route('join.show'))->assertOk()->assertSee('Введите код');
    }

    public function test_authenticated_pages_render_without_data(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('games.index'))->assertOk()->assertSee('Пока ни одной партии');
        $this->actingAs($user)->get(route('profile.show'))->assertOk()->assertSee($user->name);
        $this->actingAs($user)->get(route('tournaments.index'))->assertOk()->assertSee('Турниры');
    }

    public function test_unknown_game_code_returns_404(): void
    {
        $this->get('/g/ZZZZZZ')->assertNotFound();
    }
}
