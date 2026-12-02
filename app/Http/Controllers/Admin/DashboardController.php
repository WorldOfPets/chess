<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\GameStatus;
use App\Enums\TournamentStatus;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'stats' => [
                'users' => User::query()->count(),
                'active_games' => Game::query()->where('status', GameStatus::Active)->count(),
                'registrations' => Tournament::query()->where('status', TournamentStatus::Registration)->count(),
                'running' => Tournament::query()->where('status', TournamentStatus::Running)->count(),
            ],
            'tournaments' => Tournament::query()
                ->withCount('participants')
                ->latest()
                ->limit(6)
                ->get(),
            'liveGames' => Game::query()
                ->where('status', GameStatus::Active)
                ->with(['white', 'black'])
                ->latest('updated_at')
                ->limit(8)
                ->get(),
        ]);
    }
}
