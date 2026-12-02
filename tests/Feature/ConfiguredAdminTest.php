<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ConfiguredAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_configured_yandex_id_promotes_existing_user_on_next_request(): void
    {
        config(['chess.admin_yandex_ids' => ['1458571178']]);

        $user = User::factory()->create([
            'yandex_id' => '1458571178',
            'is_admin' => false,
        ]);

        $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertTrue($user->refresh()->is_admin);
    }
}
