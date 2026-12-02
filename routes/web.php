<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\TournamentController as AdminTournamentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\YandexAuthController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JoinController;
use App\Http\Controllers\LessonController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PuzzleController;
use App\Http\Controllers\TournamentController;
use Illuminate\Support\Facades\Route;

Route::view('/offline', 'offline')->name('offline');

Route::get('/', HomeController::class)->name('home');

Route::get('/login', [LoginController::class, 'show'])->name('login');
Route::get('/auth/yandex', [YandexAuthController::class, 'redirect'])
    ->middleware('throttle:15,1,oauth')
    ->name('auth.yandex.redirect');
Route::get('/auth/yandex/callback', [YandexAuthController::class, 'callback'])
    ->middleware('throttle:30,1,oauth-callback')
    ->name('auth.yandex.callback');
Route::post('/logout', [YandexAuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::get('/join', [JoinController::class, 'show'])->name('join.show');
Route::post('/join', [JoinController::class, 'store'])
    ->middleware('throttle:20,1,join')
    ->name('join.store');

Route::get('/lessons', [LessonController::class, 'index'])->name('lessons.index');
Route::get('/lessons/{slug}', [LessonController::class, 'show'])->name('lessons.show');
Route::post('/lessons/{slug}/move', [LessonController::class, 'move'])
    ->middleware('throttle:120,1,lesson-move')
    ->name('lessons.move');
Route::post('/lessons/{slug}/progress', [LessonController::class, 'progress'])
    ->middleware('throttle:120,1,lesson-progress')
    ->name('lessons.progress');

Route::get('/puzzles', [PuzzleController::class, 'index'])->name('puzzles.index');
Route::get('/puzzles/{puzzle}', [PuzzleController::class, 'show'])->name('puzzles.show');
Route::post('/puzzles/{puzzle}/move', [PuzzleController::class, 'move'])
    ->middleware('throttle:120,1,puzzle-move')
    ->name('puzzles.move');
Route::post('/puzzles/{puzzle}/reveal', [PuzzleController::class, 'reveal'])
    ->middleware('throttle:60,1,puzzle-reveal')
    ->name('puzzles.reveal');

Route::get('/games', [GameController::class, 'index'])
    ->middleware('auth')
    ->name('games.index');
Route::get('/games/bot', [GameController::class, 'createBot'])->name('games.bot.create');
Route::post('/games/bot', [GameController::class, 'storeBot'])
    ->middleware('throttle:20,1,create')
    ->name('games.bot.store');
Route::get('/games/online', [GameController::class, 'createOnline'])->name('games.online.create');
Route::post('/games/online', [GameController::class, 'storeOnline'])
    ->middleware('throttle:20,1,create')
    ->name('games.online.store');

Route::get('/g/{game}', [GameController::class, 'show'])
    ->middleware('throttle:120,1,show')
    ->name('games.show');
Route::get('/g/{game}/state', [GameController::class, 'state'])
    ->middleware('throttle:600,1,state')
    ->name('games.state');
Route::post('/g/{game}/join', [GameController::class, 'join'])
    ->middleware('throttle:20,1,join')
    ->name('games.join');
Route::post('/g/{game}/ready', [GameController::class, 'ready'])
    ->middleware('throttle:30,1,ready')
    ->name('games.ready');
Route::post('/g/{game}/reaction', [GameController::class, 'reaction'])
    ->middleware('throttle:30,1,reaction')
    ->name('games.reaction');
Route::post('/g/{game}/analysis', [GameController::class, 'analysis'])
    ->middleware('throttle:3,1,analysis')
    ->name('games.analysis');
Route::post('/g/{game}/move', [GameController::class, 'move'])
    ->middleware('throttle:180,1,move')
    ->name('games.move');
Route::post('/g/{game}/bot-move', [GameController::class, 'botMove'])
    ->middleware('throttle:20,1,botmove')
    ->name('games.bot-move');
Route::post('/g/{game}/resign', [GameController::class, 'resign'])
    ->middleware('throttle:20,1,resign')
    ->name('games.resign');
Route::post('/g/{game}/draw', [GameController::class, 'offerDraw'])
    ->middleware('throttle:20,1,draw')
    ->name('games.draw.offer');
Route::post('/g/{game}/draw/respond', [GameController::class, 'respondDraw'])
    ->middleware('throttle:20,1,draw')
    ->name('games.draw.respond');
Route::post('/g/{game}/cancel', [GameController::class, 'cancel'])
    ->middleware('throttle:20,1,cancel')
    ->name('games.cancel');
Route::get('/g/{game}/pgn', [GameController::class, 'pgn'])
    ->middleware('throttle:30,1,pgn')
    ->name('games.pgn');

Route::middleware('auth')->group(function (): void {
    Route::get('/tournaments', [TournamentController::class, 'index'])->name('tournaments.index');
    Route::get('/tournaments/{tournament}', [TournamentController::class, 'show'])->name('tournaments.show');
    Route::post('/tournaments/{tournament}/join', [TournamentController::class, 'join'])
        ->middleware('throttle:10,1,tournament-join')
        ->name('tournaments.join');
    Route::delete('/tournaments/{tournament}/leave', [TournamentController::class, 'leave'])
        ->name('tournaments.leave');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
});

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/tournaments', [AdminTournamentController::class, 'index'])->name('tournaments.index');
        Route::get('/tournaments/create', [AdminTournamentController::class, 'create'])->name('tournaments.create');
        Route::post('/tournaments', [AdminTournamentController::class, 'store'])->name('tournaments.store');
        Route::get('/tournaments/{tournament}', [AdminTournamentController::class, 'show'])->name('tournaments.show');
        Route::get('/tournaments/{tournament}/edit', [AdminTournamentController::class, 'edit'])->name('tournaments.edit');
        Route::put('/tournaments/{tournament}', [AdminTournamentController::class, 'update'])->name('tournaments.update');
        Route::post('/tournaments/{tournament}/start', [AdminTournamentController::class, 'start'])->name('tournaments.start');
        Route::post('/tournaments/{tournament}/start-with-bots', [AdminTournamentController::class, 'startWithBots'])->name('tournaments.start-with-bots');
        Route::post('/tournaments/{tournament}/next-round', [AdminTournamentController::class, 'nextRound'])->name('tournaments.next-round');
        Route::post('/tournaments/{tournament}/participants/{participant}/block', [AdminTournamentController::class, 'blockParticipant'])->name('tournaments.participants.block');
        Route::post('/tournaments/{tournament}/participants/{participant}/unblock', [AdminTournamentController::class, 'unblockParticipant'])->name('tournaments.participants.unblock');
        Route::post('/tournaments/{tournament}/finish', [AdminTournamentController::class, 'finish'])->name('tournaments.finish');
        Route::delete('/tournaments/{tournament}', [AdminTournamentController::class, 'destroy'])->name('tournaments.destroy');
    });
