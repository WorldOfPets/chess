<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\JoinOnlineGameRequest;
use App\Http\Requests\MoveRequest;
use App\Http\Requests\StoreBotGameRequest;
use App\Http\Requests\StoreOnlineGameRequest;
use App\Models\Game;
use App\Models\GameReaction;
use App\Services\Chess\GamePlayService;
use App\Services\Chess\GameService;
use App\Services\Chess\MoveAnalysisService;
use App\Services\Chess\SeatService;
use App\Support\GameReactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class GameController extends Controller
{
    public function __construct(
        private readonly GameService $games,
        private readonly GamePlayService $play,
        private readonly SeatService $seats,
    ) {}

    public function index(Request $request): View
    {
        $games = Game::query()
            ->forUser($request->user())
            ->with(['white', 'black', 'tournament'])
            ->latest('updated_at')
            ->paginate(12);

        return view('games.index', ['games' => $games]);
    }

    public function createBot(): View
    {
        return view('games.create-bot', [
            'botLevels' => config('chess.bots'),
            'presets' => config('chess.time_presets'),
        ]);
    }

    public function storeBot(StoreBotGameRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $game = $this->games->createBotGame(
            $request->user(),
            $request->playerName(),
            (int) $data['level'],
            (string) $data['side'],
            (int) $data['initial_minutes'] * 60,
            (int) $data['increment'],
        );

        if ($request->user() === null && $game->creator_side !== null) {
            $this->seats->remember($request, $game, $game->creator_side);
        }

        return redirect()
            ->route('games.show', $game)
            ->with('status', 'Партия создана. Ваш ход');
    }

    public function createOnline(): View
    {
        return view('games.create-online', [
            'presets' => config('chess.time_presets'),
        ]);
    }

    public function storeOnline(StoreOnlineGameRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $game = $this->games->createOnlineGame(
            $request->user(),
            $request->playerName(),
            (string) $data['side'],
            (int) $data['initial_minutes'] * 60,
            (int) $data['increment'],
        );

        if ($request->user() === null && $game->creator_side !== null) {
            $this->seats->remember($request, $game, $game->creator_side);
        }

        return redirect()
            ->route('games.show', $game)
            ->with('status', 'Партия создана. Отправьте код или QR-код сопернику.');
    }

    public function show(Request $request, Game $game): View|RedirectResponse
    {
        if ($game->isTournament() && $request->user() === null) {
            return redirect()
                ->guest(route('login'))
                ->with('status', 'Турнирные партии доступны после входа через Яндекс.');
        }

        $game->loadMissing(['white', 'black', 'tournament']);
        $seat = $request->boolean('watch') ? null : $this->seats->seatFor($request, $game);
        $state = $this->play->state($game, $seat);
        $game->loadMissing(['white', 'black', 'tournament']);
        $analysis = $game->moveAnalyses()->get();
        $analysisPositions = $analysis->isEmpty() ? [] : app(MoveAnalysisService::class)->positions($game);

        return view('games.show', [
            'game' => $game,
            'state' => $state,
            'seat' => $seat,
            'analysis' => $analysis,
            'analysisPositions' => $analysisPositions,
            'analysisUrl' => route('games.analysis', $game),
            'orientation' => $seat === 'b' ? 'b' : 'w',
            'canJoin' => $game->isOnline() && $game->isWaiting() && $seat === null && ! $request->boolean('watch'),
            'spectator' => $seat === null,
            'watchUrl' => route('games.show', ['game' => $game, 'watch' => 1]),
            'readyUrl' => route('games.ready', $game),
            'reactionUrl' => route('games.reaction', $game),
            'reactionOptions' => GameReactions::all(),
            'shareUrl' => route('games.show', $game),
            'pgnUrl' => route('games.pgn', $game),
            'stateUrl' => route('games.state', $game),
            'moveUrl' => route('games.move', $game),
            'botMoveUrl' => route('games.bot-move', $game),
            'joinUrl' => route('games.join', $game),
            'resignUrl' => route('games.resign', $game),
            'drawOfferUrl' => route('games.draw.offer', $game),
            'drawRespondUrl' => route('games.draw.respond', $game),
            'cancelUrl' => route('games.cancel', $game),
        ]);
    }

    public function state(Request $request, Game $game): JsonResponse|Response
    {
        $this->guardTournamentJson($request, $game);

        $seat = $this->seats->seatFor($request, $game);
        $since = $request->query('since');
        $since = is_string($since) && $since !== '' && mb_strlen($since) <= 80 ? $since : null;
        $state = $this->play->stateIfChanged($game, $seat, $since);

        if ($state !== null) {
            return $this->jsonState($state);
        }

        $wait = $this->longPollWait($request->query('wait'));

        if (
            $wait < 1
            || $since === null
            || $seat === null
            || ! config('chess.long_poll.enabled')
        ) {
            return $this->notModified(config('chess.long_poll.enabled') ? 'timeout' : 'disabled');
        }

        return $this->waitForState($game, $seat, $since, $wait);
    }

    private function longPollWait(mixed $value): int
    {
        $wait = is_numeric($value) ? (int) $value : 0;

        return max(0, min((int) config('chess.long_poll.max_wait', 8), $wait));
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function jsonState(array $state): JsonResponse
    {
        return response()
            ->json($state)
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('ETag', '"'.hash('xxh3', (string) $state['revision']).'"');
    }

    private function notModified(string $mode): Response
    {
        return response()
            ->noContent(304)
            ->header('Cache-Control', 'private, no-store, max-age=0')
            ->header('X-Long-Poll', $mode);
    }

    private function waitForState(Game $game, string $seat, string $since, int $wait): JsonResponse|Response
    {
        $maxSlots = max(1, (int) config('chess.long_poll.max_slots', 6));
        $slot = null;

        for ($index = 1; $index <= $maxSlots; $index++) {
            if (Cache::add('chess:long-poll:slot:'.$index, 1, $wait + 5)) {
                $slot = $index;
                break;
            }
        }

        if ($slot === null) {
            return $this->notModified('busy');
        }

        $seatKey = 'chess:long-poll:seat:'.$game->id.':'.$seat;

        if (! Cache::add($seatKey, 1, $wait + 5)) {
            Cache::forget('chess:long-poll:slot:'.$slot);

            return $this->notModified('busy');
        }

        $interval = max(150, (int) config('chess.long_poll.interval_ms', 300)) * 1000;
        $deadline = microtime(true) + $wait;
        $tick = 0;

        try {
            while (microtime(true) < $deadline) {
                usleep($interval);

                if (connection_aborted()) {
                    return $this->notModified('aborted');
                }

                $tick++;

                if ($tick % 4 === 0) {
                    $state = $this->play->stateIfChanged($game, $seat, $since);

                    if ($state !== null) {
                        return $this->jsonState($state)->header('X-Long-Poll', 'event');
                    }
                } elseif ($this->play->revisionChanged($game, $since)) {
                    $state = $this->play->stateIfChanged($game, $seat, $since);

                    if ($state !== null) {
                        return $this->jsonState($state)->header('X-Long-Poll', 'event');
                    }
                }
            }

            return $this->notModified('timeout');
        } finally {
            Cache::forget($seatKey);
            Cache::forget('chess:long-poll:slot:'.$slot);
        }
    }

    public function analysis(Request $request, Game $game, MoveAnalysisService $analysis): RedirectResponse
    {
        if ($game->isTournament() && $request->user() === null) {
            return redirect()->guest(route('login'));
        }

        if (! $game->isFinished() && ! $game->isAborted()) {
            return back()->withErrors(['analysis' => 'Анализ доступен после завершения партии.']);
        }

        if (! $game->moves()->exists()) {
            return back()->withErrors(['analysis' => 'В партии ещё нет ходов для анализа.']);
        }

        try {
            $level = $game->moves()->count() > 40 ? 1 : 2;
            $analysis->analyze($game, $level);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['analysis' => 'Не удалось разобрать партию. Попробуйте позже.']);
        }

        return back()->with('status', 'Анализ партии готов.');
    }

    public function ready(Request $request, Game $game): JsonResponse|RedirectResponse
    {
        if ($request->user() === null) {
            abort(401);
        }

        try {
            $game = $this->play->confirmTournamentReady($game, $request->user());
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => $exception->errors(),
                ], 422);
            }

            return back()->withErrors($exception->errors());
        }

        if ($request->expectsJson()) {
            return response()->json($this->play->state($game, $this->seats->seatFor($request, $game)));
        }

        return redirect()
            ->route('games.show', $game)
            ->with('status', 'Готовность подтверждена.');
    }

    public function reaction(Request $request, Game $game): JsonResponse|RedirectResponse
    {
        $this->guardTournamentJson($request, $game);
        $seat = $this->seats->seatFor($request, $game);

        if ($seat === null) {
            abort(403, 'Реакции доступны только участникам партии.');
        }

        if (! $game->isActive()) {
            throw ValidationException::withMessages([
                'reaction' => 'Реакции доступны только во время партии.',
            ]);
        }

        $data = $request->validate([
            'reaction' => ['required', 'string', 'in:'.implode(',', array_keys(GameReactions::all()))],
        ]);

        GameReaction::query()->create([
            'game_id' => $game->id,
            'user_id' => $request->user()?->id,
            'side' => $seat,
            'reaction' => $data['reaction'],
            'created_at' => now(),
        ]);

        if ($request->expectsJson()) {
            return response()->json($this->play->state($game, $seat));
        }

        return back()->with('status', 'Реакция отправлена.');
    }

    public function join(JoinOnlineGameRequest $request, Game $game): RedirectResponse
    {
        if ($game->isTournament() && $request->user() === null) {
            return redirect()->guest(route('login'));
        }

        $seat = $this->seats->seatFor($request, $game);

        if ($seat !== null) {
            return redirect()->route('games.show', $game);
        }

        if (! $game->isOnline() || ! $game->isWaiting()) {
            return redirect()->route('games.show', $game);
        }

        try {
            $result = $this->games->joinOnlineGame($game, $request->user(), $request->playerName());
        } catch (ValidationException $exception) {
            return redirect()->route('games.show', $game)->withErrors($exception->errors());
        }

        $this->seats->remember($request, $result['game'], $result['side']);

        return redirect()
            ->route('games.show', $result['game'])
            ->with('status', 'Вы подключились к партии. Удачной игры');
    }

    public function move(MoveRequest $request, Game $game): JsonResponse
    {
        $this->guardTournamentJson($request, $game);
        $seat = $this->seats->seatFor($request, $game);

        if ($seat === null) {
            abort(403, 'Только участники партии могут делать ходы.');
        }

        $data = $request->validated();
        $game = $this->play->applyMove(
            $game,
            $seat,
            (string) $data['from'],
            (string) $data['to'],
            isset($data['promotion']) ? (string) $data['promotion'] : null,
        );

        return response()->json($this->play->state($game, $seat));
    }

    public function botMove(Request $request, Game $game): JsonResponse
    {
        $this->guardTournamentJson($request, $game);

        if (! $game->isBot() && ! ($game->isTournament() && $game->autoBotSide() !== null)) {
            abort(404);
        }

        $seat = $this->seats->seatFor($request, $game);

        if ($seat === null || $seat === $game->autoBotSide()) {
            abort(403, 'Только участник-человек может запускать бота.');
        }

        $game = $this->play->makeBotMove($game);

        return response()->json($this->play->state($game, $seat));
    }

    public function resign(Request $request, Game $game): JsonResponse|RedirectResponse
    {
        $this->guardTournamentJson($request, $game);
        $seat = $this->seats->seatFor($request, $game);

        if ($seat === null) {
            abort(403);
        }

        $game = $this->play->resign($game, $seat);

        if ($request->expectsJson()) {
            return response()->json($this->play->state($game, $seat));
        }

        return redirect()->route('games.show', $game)->with('status', 'Вы сдались. Партия завершена.');
    }

    public function offerDraw(Request $request, Game $game): JsonResponse|RedirectResponse
    {
        $this->guardTournamentJson($request, $game);
        $seat = $this->seats->seatFor($request, $game);

        if ($seat === null) {
            abort(403);
        }

        $game = $this->play->offerDraw($game, $seat);

        if ($request->expectsJson()) {
            return response()->json($this->play->state($game, $seat));
        }

        return back()->with('status', 'Предложение ничьей отправлено.');
    }

    public function respondDraw(Request $request, Game $game): JsonResponse|RedirectResponse
    {
        $this->guardTournamentJson($request, $game);
        $seat = $this->seats->seatFor($request, $game);

        if ($seat === null) {
            abort(403);
        }

        $request->validate(['accept' => ['required', 'boolean']]);

        $game = $this->play->respondDraw($game, $seat, $request->boolean('accept'));

        if ($request->expectsJson()) {
            return response()->json($this->play->state($game, $seat));
        }

        return back()->with('status', $request->boolean('accept') ? 'Ничья принята.' : 'Ничья отклонена.');
    }

    public function cancel(Request $request, Game $game): RedirectResponse
    {
        if (! $game->isWaiting()) {
            return back()->withErrors(['game' => 'Партия уже началась.']);
        }

        $isCreator = ($request->user() !== null && $game->creator_id === $request->user()->id)
            || ($game->creator_side !== null && $this->seats->seatFor($request, $game) === $game->creator_side);

        if (! $isCreator) {
            abort(403);
        }

        $this->games->cancelWaiting($game);
        $this->seats->forget($request, $game);

        return redirect()
            ->route($request->user() !== null ? 'games.index' : 'home')
            ->with('status', 'Ожидание партии отменено.');
    }

    public function pgn(Request $request, Game $game)
    {
        if ($game->isTournament() && $request->user() === null) {
            return redirect()->guest(route('login'));
        }

        return response($this->play->pgn($game), 200, [
            'Content-Type' => 'application/x-chess-pgn; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="gambit-'.strtolower($game->code).'.pgn"',
        ]);
    }

    private function guardTournamentJson(Request $request, Game $game): void
    {
        if ($game->isTournament() && $request->user() === null) {
            abort(401, 'Турнирная партия доступна только авторизованным игрокам.');
        }
    }
}
