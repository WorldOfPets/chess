<?php

declare(strict_types=1);

namespace App\Providers;

use App\Events\GameFinished;
use App\Listeners\RecordTournamentResult;
use App\Models\Game;
use App\Support\GameCode;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Yandex\YandexExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Event::listen(
            SocialiteWasCalled::class,
            YandexExtendSocialite::class.'@handle',
        );

        Event::listen(GameFinished::class, RecordTournamentResult::class);

        Paginator::defaultView('pagination.gambit');
        Paginator::defaultSimpleView('pagination.simple');

        Route::bind('game', static function (string $value): Game {
            return Game::query()
                ->where('code', GameCode::normalize($value))
                ->firstOrFail();
        });
    }
}
