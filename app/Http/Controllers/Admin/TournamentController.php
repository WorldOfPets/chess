<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\TournamentFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTournamentRequest;
use App\Http\Requests\UpdateTournamentRequest;
use App\Models\Tournament;
use App\Models\TournamentParticipant;
use App\Services\Tournaments\TournamentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class TournamentController extends Controller
{
    public function __construct(private readonly TournamentService $tournaments) {}

    public function index(): View
    {
        return view('admin.tournaments.index', [
            'tournaments' => Tournament::query()
                ->withCount(['participants as participants_count' => fn ($query) => $query->where('status', 'active')])
                ->latest()
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('admin.tournaments.create', [
            'tournament' => new Tournament([
                'format' => TournamentFormat::Swiss,
                'max_players' => 120,
                'rounds' => 7,
                'fill_with_bots' => true,
                'third_place' => true,
                'initial_seconds' => 300,
                'increment_seconds' => 0,
            ]),
            'presets' => config('chess.time_presets'),
        ]);
    }

    public function store(StoreTournamentRequest $request): RedirectResponse
    {
        $tournament = $this->tournaments->create($request->user(), $this->payload($request));

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Турнир создан. Регистрация открыта.');
    }

    public function show(Request $request, Tournament $tournament): View
    {
        $tournament->load([
            'participants.user:id,name,avatar_url,is_bot,bot_level',
            'pairings.white:id,name,is_bot,bot_level',
            'pairings.black:id,name,is_bot,bot_level',
            'pairings.winner:id,name',
            'pairings.game:id,code,status',
        ]);
        $standings = $this->tournaments->standings($tournament);
        $pending = $this->tournaments->pendingGamesCount($tournament);
        $rounds = $tournament->pairings->groupBy('round')->sortKeys();

        return view('admin.tournaments.show', [
            'tournament' => $tournament,
            'standings' => $standings,
            'pending' => $pending,
            'rounds' => $rounds,
            'limit' => min($tournament->max_players, (int) config('chess.max_tournament_players', 120)),
        ]);
    }

    public function edit(Tournament $tournament): View
    {
        return view('admin.tournaments.edit', [
            'tournament' => $tournament,
            'presets' => config('chess.time_presets'),
        ]);
    }

    public function update(UpdateTournamentRequest $request, Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->update($tournament, $this->payload($request));
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Настройки турнира обновлены.');
    }

    public function start(Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->start($tournament);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Турнир начался. Пары первого тура сформированы.');
    }

    public function startWithBots(Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->startWithBots($tournament);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Свободные места заполнены ботами. Турнир начался.');
    }

    public function nextRound(Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->startNextRound($tournament);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Пары следующего тура сформированы.');
    }

    public function blockParticipant(Request $request, Tournament $tournament, TournamentParticipant $participant): RedirectResponse
    {
        if ($participant->tournament_id !== $tournament->id) {
            abort(404);
        }

        try {
            $this->tournaments->blockParticipant($tournament, $participant, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Участник заблокирован в турнире.');
    }

    public function unblockParticipant(Tournament $tournament, TournamentParticipant $participant): RedirectResponse
    {
        if ($participant->tournament_id !== $tournament->id) {
            abort(404);
        }

        $this->tournaments->unblockParticipant($tournament, $participant);

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Участник разблокирован.');
    }

    public function finish(Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->finish($tournament);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('admin.tournaments.show', $tournament)
            ->with('status', 'Турнир завершён. Итоговая таблица сохранена.');
    }

    public function destroy(Tournament $tournament): RedirectResponse
    {
        try {
            $this->tournaments->delete($tournament);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('admin.tournaments.index')
            ->with('status', 'Турнир удалён.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $data = $request->validated();
        $data['format'] = $data['format'] ?? 'swiss';
        $data['fill_with_bots'] = $request->boolean('fill_with_bots');
        $data['third_place'] = $request->boolean('third_place');
        $data['initial_seconds'] = (int) $data['initial_minutes'] * 60;
        $data['increment_seconds'] = (int) $data['increment'];
        unset($data['initial_minutes'], $data['increment']);
        $data['starts_at'] = filled($data['starts_at'] ?? null)
            ? Carbon::parse($data['starts_at'])
            : null;

        return $data;
    }
}
