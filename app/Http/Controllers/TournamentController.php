<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tournament;
use App\Services\Tournaments\TournamentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class TournamentController extends Controller
{
    public function __construct(private readonly TournamentService $tournaments) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');
        $allowed = ['registration', 'running', 'finished'];

        $tournaments = Tournament::query()
            ->withCount(['participants as participants_count' => fn ($query) => $query->where('status', 'active')])
            ->with('creator')
            ->when(in_array($status, $allowed, true), fn ($query) => $query->where('status', $status))
            ->orderByRaw("CASE status WHEN 'running' THEN 0 WHEN 'registration' THEN 1 ELSE 2 END")
            ->orderByDesc('starts_at')
            ->paginate(12)
            ->withQueryString();

        return view('tournaments.index', [
            'tournaments' => $tournaments,
            'status' => $status,
        ]);
    }

    public function show(Request $request, Tournament $tournament): View
    {
        $tournament->load([
            'creator:id,name',
            'participants.user:id,name,avatar_url,is_bot,bot_level',
            'pairings.white:id,name,is_bot,bot_level',
            'pairings.black:id,name,is_bot,bot_level',
            'pairings.winner:id,name',
            'pairings.game:id,code,status',
        ]);

        $user = $request->user();
        $participantEntry = $tournament->participants->firstWhere('user_id', $user->id);
        $blocked = $participantEntry?->status === 'blocked';
        $participant = $participantEntry?->status === 'active' ? $participantEntry : null;
        $limit = min($tournament->max_players, (int) config('chess.max_tournament_players', 120));
        $activeCount = $tournament->participants->where('status', 'active')->count();
        $standings = $this->tournaments->standings($tournament);
        $pairingsByRound = $tournament->pairings->groupBy('round')->sortKeys();
        $currentPairings = $pairingsByRound->get($tournament->current_round, collect());
        $pending = $user->isAdmin() ? $currentPairings->whereNull('result')->count() : 0;

        return view('tournaments.show', [
            'tournament' => $tournament,
            'standings' => $standings,
            'participant' => $participant,
            'blocked' => $blocked,
            'pairingsByRound' => $pairingsByRound,
            'currentPairings' => $currentPairings,
            'canJoin' => $tournament->isRegistration()
                && $participant === null
                && ! $blocked
                && $activeCount < $limit,
            'isFull' => $activeCount >= $limit,
            'limit' => $limit,
            'pending' => $pending,
            'myUserId' => $user->id,
        ]);
    }

    public function join(Request $request, Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->join($tournament, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('tournaments.show', $tournament)
            ->with('status', 'Вы зарегистрированы в турнире. Удачи');
    }

    public function leave(Request $request, Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->leave($tournament, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('tournaments.show', $tournament)
            ->with('status', 'Вы покинули турнир.');
    }
}
