<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Game;
use App\Services\Chess\GameService;
use App\Services\Chess\SeatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class JoinController extends Controller
{
    public function __construct(
        private readonly GameService $games,
        private readonly SeatService $seats,
    ) {}

    public function show(Request $request): View
    {
        return view('games.join', [
            'code' => $request->query('code'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'code' => preg_replace('/[^a-zA-Z0-9]/', '', (string) $request->input('code')),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'between:6,8'],
            'player_name' => ['nullable', 'string', 'max:40'],
        ], [
            'code.required' => 'Введите код партии.',
            'code.between' => 'Код партии состоит из 6–8 символов.',
        ]);

        $code = strtoupper((string) $validated['code']);
        $game = Game::query()->where('code', $code)->first();

        if ($game === null) {
            return back()
                ->withInput()
                ->withErrors(['code' => 'Партия с таким кодом не найдена. Проверьте код у соперника.']);
        }

        if ($game->isTournament() && $request->user() === null) {
            return redirect()
                ->guest(route('login'))
                ->with('status', 'Для турнирной партии войдите через Яндекс.');
        }

        $seat = $this->seats->seatFor($request, $game);

        if ($seat !== null) {
            return redirect()->route('games.show', $game);
        }

        if (! $game->isOnline() || ! $game->isWaiting()) {
            return redirect()
                ->route('games.show', $game)
                ->with('status', 'Эта партия уже идёт — вы можете наблюдать за ней.');
        }

        try {
            $result = $this->games->joinOnlineGame(
                $game,
                $request->user(),
                trim((string) ($validated['player_name'] ?? '')) ?: 'Гость',
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('games.show', $game)
                ->withErrors($exception->errors());
        }

        $this->seats->remember($request, $result['game'], $result['side']);

        return redirect()
            ->route('games.show', $result['game'])
            ->with('status', 'Вы подключились к партии. Удачной игры');
    }
}
