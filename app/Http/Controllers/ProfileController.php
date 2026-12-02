<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('profile.show', [
            'user' => $user,
            'games' => Game::query()
                ->forUser($user)
                ->with(['white', 'black', 'tournament'])
                ->latest('updated_at')
                ->paginate(10),
            'tournaments' => $user->tournamentParticipations()
                ->with(['tournament' => fn ($query) => $query->withCount('participants')])
                ->latest('joined_at')
                ->limit(10)
                ->get(),
        ]);
    }
}
