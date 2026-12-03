<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\GameStatus;
use App\Enums\TournamentStatus;
use App\Models\Game;
use App\Models\Tournament;
use App\Services\Lessons\LessonRepository;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class HomeController extends Controller
{
    public function __invoke(Request $request, LessonRepository $lessons): View
    {
        $user = $request->user();

        $openTournaments = Tournament::query()
            ->where('status', TournamentStatus::Registration)
            ->withCount(['participants as participants_count' => fn ($query) => $query->where('status', 'active')])
            ->orderByRaw('starts_at IS NULL')
            ->orderBy('starts_at')
            ->limit(3)
            ->get();

        $myGames = $user === null
            ? collect()
            : Game::query()
                ->forUser($user)
                ->whereIn('status', [GameStatus::Active, GameStatus::Waiting])
                ->with(['white', 'black'])
                ->latest('updated_at')
                ->limit(3)
                ->get();

        return view('home', [
            'botLevels' => config('chess.bots'),
            'presets' => config('chess.time_presets'),
            'lessonsCount' => $lessons->totalLessons(),
            'openTournaments' => $openTournaments,
            'myGames' => $myGames,
            'myTournaments' => $user === null
                ? collect()
                : $user->tournamentParticipations()
                    ->with('tournament')
                    ->latest('joined_at')
                    ->limit(2)
                    ->get(),
        ]);
    }
}
