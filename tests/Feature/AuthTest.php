<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

final class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_offers_only_yandex_oauth(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('Войти через Яндекс', false);
        $response->assertDontSee('type="password"', false);
    }

    public function test_yandex_callback_creates_user_and_logs_in(): void
    {
        config([
            'services.yandex.client_id' => 'client-id',
            'services.yandex.client_secret' => 'secret',
            'services.yandex.redirect' => 'https://example.test/auth/yandex/callback',
        ]);

        $socialiteUser = SocialiteUser::fake([
            'id' => 'yandex-42',
            'nickname' => 'grandmaster',
            'name' => 'Иван Петров',
            'email' => 'ivan@example.test',
            'avatar' => 'https://avatars.example.test/ivan.jpg',
        ]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->once()->with('yandex')->andReturn($provider);

        $response = $this->get(route('auth.yandex.callback'));

        $response->assertRedirect(route('home'));
        $this->assertDatabaseHas('users', [
            'yandex_id' => 'yandex-42',
            'name' => 'Иван Петров',
            'email' => 'ivan@example.test',
            'avatar_url' => 'https://avatars.example.test/ivan.jpg',
        ]);
        $this->assertAuthenticated();
    }

    public function test_user_listed_in_admin_config_receives_admin_rights_on_login(): void
    {
        config([
            'services.yandex.client_id' => 'client-id',
            'services.yandex.client_secret' => 'secret',
            'services.yandex.redirect' => 'https://example.test/auth/yandex/callback',
            'chess.admin_yandex_ids' => ['yandex-admin'],
        ]);

        $socialiteUser = SocialiteUser::fake([
            'id' => 'yandex-admin',
            'name' => 'Админ',
        ]);

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($socialiteUser);

        Socialite::shouldReceive('driver')->with('yandex')->andReturn($provider);

        $this->get(route('auth.yandex.callback'))->assertRedirect(route('home'));

        $this->assertDatabaseHas('users', [
            'yandex_id' => 'yandex-admin',
            'is_admin' => true,
        ]);
    }

    public function test_guests_are_redirected_from_tournaments(): void
    {
        $this->get(route('tournaments.index'))
            ->assertRedirect(route('login'));
    }

    public function test_regular_user_cannot_open_admin_panel(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_admin_can_open_admin_panel(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Обзор');
    }

    public function test_logout_invalidates_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('home'));

        $this->assertGuest();
    }
}
