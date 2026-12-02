@extends('layouts.app')

@php
    $displayCode = \App\Support\GameCode::display($game->code);
    $waiting = $game->isWaiting();
    $tournamentWaiting = $waiting && $game->isTournament();
    $onlineWaiting = $waiting && $game->isOnline();
    $isActive = $game->isActive();
    $finished = $game->isFinished();
    $aborted = $game->isAborted();
    $topSide = $orientation === 'w' ? 'b' : 'w';
    $bottomSide = $orientation === 'w' ? 'w' : 'b';
    $statusClass = match ($game->status->value) {
        'active' => 'is-live',
        'waiting' => 'is-waiting',
        'finished' => 'is-finished',
        'aborted' => 'is-aborted',
        default => '',
    };
    $opponent = $seat === 'w' ? 'b' : ($seat === 'b' ? 'w' : null);
    $drawFromOpponent = $isActive && $seat !== null && $opponent !== null && $state['draw_offer_by'] === $opponent;
    $drawFromMe = $isActive && $seat !== null && $state['draw_offer_by'] === $seat;
    $myTurn = $isActive && $seat !== null && $state['turn'] === $seat;
    $botTurn = $isActive && $game->isBot() && $state['turn'] === $game->botSide();
    $initialStatus = match (true) {
        $tournamentWaiting => 'Ожидание подтверждения игроков',
        $onlineWaiting => 'Ожидаем соперника',
        $finished => 'Партия завершена',
        $aborted => 'Партия отменена',
        $seat === null => 'Идёт партия · вы наблюдаете',
        $myTurn => 'Ваш ход',
        $botTurn => 'Бот думает',
        default => 'Ход соперника',
    };
    $readyForMe = $seat !== null ? (bool) ($state['ready_for_you'] ?? false) : null;
    $canReady = (bool) ($state['can_ready'] ?? false);
    $readyText = $seat === null
        ? 'Партия начнётся после подтверждения обоих игроков.'
        : ($readyForMe ? 'Вы готовы. Ждём соперника.' : 'Подтвердите готовность, чтобы начать партию.');
    $outcome = $state['outcome'] ?? null;
    $resultClass = $aborted ? 'is-aborted' : match ($outcome) {
        'win' => 'is-win',
        'loss' => 'is-loss',
        'draw' => 'is-draw',
        default => 'is-neutral',
    };
    $resultHeading = $aborted ? 'Партия отменена' : (! $game->result ? 'Партия завершена' : match ($outcome) {
        'win' => 'Победа',
        'loss' => 'Поражение',
        'draw' => 'Ничья',
        default => $game->resultLabel(),
    });
    $resultIcon = match ($outcome) {
        'win' => 'trophy',
        'loss' => 'x',
        'draw' => 'handshake',
        default => $aborted ? 'x' : 'flag',
    };
    $resultDetail = $game->reasonLabel() ?? ($aborted ? 'Партия отменена' : 'Партия завершена');
    $resultScore = $game->result === \App\Models\Game::RESULT_DRAW ? '½–½' : $game->resultLabel();

    if ($finished) {
        $initialStatus = $resultHeading;
    }
@endphp

@section('title', 'Партия '.$displayCode.' — Гамбит')
@section('description', 'Шахматная партия '.$displayCode.' в клубе «Гамбит». '.$game->nameFor('w').' против '.$game->nameFor('b').'.')

@section('content')
<section class="game-page" @if ($onlineWaiting && $seat !== null) data-game-app data-waiting-room data-state-url="{{ $stateUrl }}" data-initial-revision="{{ $state['revision'] }}" @elseif (! $canJoin) data-game-app data-state-url="{{ $stateUrl }}" data-move-url="{{ $moveUrl }}" data-bot-move-url="{{ $botMoveUrl }}" data-ready-url="{{ $readyUrl }}" data-reaction-url="{{ $reactionUrl }}" data-resign-url="{{ $resignUrl }}" data-draw-offer-url="{{ $drawOfferUrl }}" data-draw-respond-url="{{ $drawRespondUrl }}" data-login-url="{{ route('login') }}" data-you="{{ $seat }}" data-orientation="{{ $orientation }}" data-initial-revision="{{ $state['revision'] }}" data-type="{{ $game->type->value }}" data-bot-side="{{ $game->botSide() }}" @endif>
    <div class="shell">
        <div class="game-topline">
            <a class="text-link" href="{{ route('home') }}">
                <x-icon name="arrow-left" :size="15" /> Клуб
            </a>
            <x-status-badge :status="$game->status" :label="$tournamentWaiting ? 'Ожидание игроков' : $game->status->label()" />
            @if ($spectator && ! $canJoin)
                <span class="status-badge is-live">Режим зрителя</span>
            @endif
            <span class="game-code">Партия <strong>{{ $displayCode }}</strong></span>
            @if ($game->isTournament())
                <span class="meta-row"><x-icon name="trophy" :size="14" /> Турнир · тур {{ $game->tournament_round }}</span>
            @endif
            <div class="grow"></div>
            @if (! $canJoin)
                @if ($onlineWaiting && $seat !== null)
                    <button class="btn btn-outline btn-sm" type="button" data-native-share="{{ $shareUrl }}" data-share-title="Партия {{ $displayCode }} в Гамбите">
                        <x-icon name="share" :size="16" /> Поделиться
                    </button>
                @else
                    <button class="btn btn-outline btn-sm" type="button" data-open-share>
                        <x-icon name="share" :size="16" /> Поделиться
                    </button>
                @endif
                @if (! $spectator && $seat !== null)
                    <a class="btn btn-ghost btn-sm watch-link" href="{{ $watchUrl }}" aria-label="Смотреть как зритель" title="Смотреть как зритель">
                        <x-icon name="users" :size="16" /> <span class="watch-link-text">Смотреть как зритель</span><span class="watch-link-short">Зритель</span>
                    </a>
                @endif
            @endif
        </div>

        @if ($canJoin)
            <div class="lobby-grid">
                <div class="lobby-copy">
                    <span class="eyebrow">Вас пригласили за стол</span>
                    <h1>Садитесь за доску</h1>
                    <p class="lead">
                        {{ $game->nameFor($game->creator_side) }} ждёт соперника.
                        Партия начнётся сразу после подключения.
                    </p>

                    <div class="lobby-players" style="max-width: 420px;">
                        <div class="lobby-player">
                            <span class="side-dot {{ $game->creator_side === 'w' ? 'white' : 'black' }}"></span>
                            <span>{{ $game->nameFor($game->creator_side) }}</span>
                            <span class="waiting-label">за столом</span>
                        </div>
                        <div class="lobby-player">
                            <span class="side-dot {{ $game->creator_side === 'w' ? 'black' : 'white' }}"></span>
                            <span>{{ $game->creator_side === 'w' ? 'Чёрные' : 'Белые' }}</span>
                            <span class="waiting-label">свободно</span>
                        </div>
                    </div>

                    <div class="meta-row" style="margin-top: 16px;">
                        <x-icon name="clock" :size="15" />
                        <span>{{ $game->initial_seconds / 60 }} + {{ $game->increment_seconds }} мин</span>
                        <span class="dot-sep"></span>
                        <span>Код {{ $displayCode }}</span>
                    </div>

                    <form method="POST" action="{{ $joinUrl }}" style="margin-top: 24px; max-width: 420px;">
                        @csrf
                        @guest
                            <div class="field" style="margin-bottom: 12px;">
                                <label for="player_name">Как вас зовут</label>
                                <input class="input" type="text" id="player_name" name="player_name" maxlength="40" value="{{ old('player_name') }}" placeholder="Гость" autocomplete="nickname">
                                @error('player_name') <span class="error-text">{{ $message }}</span> @enderror
                            </div>
                        @else
                            <p class="small muted" style="margin-bottom: 12px;">Вы подключитесь как <strong>{{ auth()->user()->name }}</strong>.</p>
                        @endguest
                        <button class="btn btn-primary btn-lg btn-block" type="submit">
                            <x-icon name="play" :size="18" /> Сесть за доску
                        </button>
                        @error('code') <span class="error-text" style="display: block; margin-top: 8px;">{{ $message }}</span> @enderror
                    </form>

                    <p class="form-note">Вход не обязателен. Если не хотите оставлять имя, представьтесь как «Гость».</p>
                </div>

                <div class="lobby-card">
                    <x-chess.board :fen="$state['fen']" orientation="w" :interactive="false" />
                    <div class="lobby-players">
                        <div class="lobby-player">
                            <span class="side-dot white"></span>
                            <span>{{ $game->white_name ?: 'Белые' }}</span>
                            <span class="waiting-label">{{ $game->white_name ? 'белые' : 'свободно' }}</span>
                        </div>
                        <div class="lobby-player">
                            <span class="side-dot black"></span>
                            <span>{{ $game->black_name ?: 'Чёрные' }}</span>
                            <span class="waiting-label">{{ $game->black_name ? 'чёрные' : 'свободно' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @elseif ($onlineWaiting && $seat !== null)
            <div class="lobby-grid">
                <div class="lobby-copy">
                    <span class="eyebrow">Стол создан</span>
                    <h1>Ждём соперника</h1>
                    <p class="lead">Отправьте код или QR-код. Как только соперник сядет за доску, страница обновится автоматически.</p>

                    <div class="code-display">
                        <span data-code-display>{{ $displayCode }}</span>
                        <button type="button" data-copy-text="{{ $displayCode }}" aria-label="Скопировать код">
                            <x-icon name="copy" :size="18" />
                        </button>
                    </div>
                    <p class="code-hint">Восемь символов. Ввести можно на странице «По коду».</p>

                    <div class="lobby-players" style="max-width: 420px; margin-top: 24px;">
                        <div class="lobby-player">
                            <span class="side-dot {{ $game->creator_side === 'w' ? 'white' : 'black' }}"></span>
                            <span>{{ $game->nameFor($game->creator_side) }}</span>
                            <span class="waiting-label">вы</span>
                        </div>
                        <div class="lobby-player">
                            <span class="side-dot {{ $game->creator_side === 'w' ? 'black' : 'white' }}"></span>
                            <span>Соперник</span>
                            <span class="waiting-label" data-waiting-label>подключается…</span>
                        </div>
                    </div>

                    <div class="meta-row" style="margin-top: 16px;">
                        <x-icon name="clock" :size="15" />
                        <span>{{ intdiv($game->initial_seconds, 60) }} + {{ $game->increment_seconds }} мин</span>
                        <span class="dot-sep"></span>
                        <span>{{ $game->nameFor($game->creator_side) }} играет {{ $game->creator_side === 'w' ? 'белыми' : 'чёрными' }}</span>
                    </div>

                    <form method="POST" action="{{ $cancelUrl }}" style="margin-top: 24px;" data-confirm="Отменить ожидание? Партия не начнётся.">
                        @csrf
                        <button class="btn btn-ghost btn-sm" type="submit">Отменить стол</button>
                    </form>
                </div>

                <div class="lobby-card">
                    <div style="text-align: center;">
                        <span class="eyebrow" style="justify-content: center;">QR-приглашение</span>
                        <div style="margin-top: 16px;">
                            <x-qr :url="$shareUrl" :size="210" label="QR-код для подключения к партии {{ $displayCode }}" />
                        </div>
                        <div class="share-code">{{ $displayCode }}</div>
                        <p class="small muted">Ссылка открывает этот стол на любом устройстве.</p>
                    </div>

                    <div class="copy-row">
                        <input class="input" type="text" readonly value="{{ $shareUrl }}" data-share-url aria-label="Ссылка на партию">
                        <button class="btn btn-outline btn-sm" type="button" data-copy-from="[data-share-url]" aria-label="Скопировать ссылку">
                            <x-icon name="copy" :size="16" />
                        </button>
                    </div>
                    <div class="share-actions">
                        <button class="btn btn-primary btn-sm" type="button" data-native-share="{{ $shareUrl }}" data-share-title="Партия {{ $displayCode }} в Гамбите">
                            <x-icon name="share" :size="16" /> Поделиться
                        </button>
                    </div>
                    <p class="form-note" style="text-align: center;">Ждём подключения · страница обновится сама</p>
                </div>
            </div>
        @else
            <h1 class="sr-only">Партия {{ $displayCode }}: {{ $game->nameFor('w') }} против {{ $game->nameFor('b') }}</h1>
            <p class="sr-only" data-game-announcer aria-live="polite" aria-atomic="true"></p>
            <div class="game-shell">
                <div class="game-main">
                    @include('games._player', ['side' => $topSide, 'player' => $state[$topSide === 'w' ? 'white' : 'black'], 'state' => $state, 'seat' => $seat, 'game' => $game])

                    <div class="board-area">
                        <x-chess.board
                            :fen="$state['fen']"
                            :orientation="$orientation"
                            :check-square="$state['check_square']"
                            :last-move="$state['last_move']"
                            :interactive="$isActive && $seat !== null"
                        />

                        <button class="board-fullscreen-exit" type="button" data-board-fullscreen-exit hidden aria-label="Выйти из полноэкранного режима">×</button>
                        <div class="reaction-layer" data-reaction-layer aria-live="polite"></div>

                        <div class="result-overlay {{ $resultClass }}" data-result-overlay>
                            <div class="result-card">
                                <span class="result-emblem"><x-icon :name="$resultIcon" :size="26" /></span>
                                <span class="result-kicker">{{ $aborted ? 'Партия остановлена' : 'Результат партии' }}</span>
                                <strong class="result-heading" data-result-heading>{{ $resultHeading }}</strong>
                                <p class="result-detail">
                                    <span data-result-overlay-score @if ($aborted || ! $game->result) hidden @endif>{{ $resultScore }}</span>
                                    <span class="result-sep" data-result-overlay-sep aria-hidden="true" @if ($aborted || ! $game->result || ! $game->reasonLabel()) hidden @endif>·</span>
                                    <span data-result-overlay-reason>{{ $resultDetail }}</span>
                                </p>
                                <div class="result-actions">
                                    <button class="btn btn-outline btn-sm" type="button" data-result-dismiss>Посмотреть доску</button>
                                    @if ($game->isTournament())
                                        <a class="btn btn-primary btn-sm" href="{{ route('tournaments.show', $game->tournament_id) }}">К турниру</a>
                                    @else
                                        <a class="btn btn-primary btn-sm" href="{{ route('games.bot.create') }}">Новая партия</a>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="review-bar" data-review-bar hidden>
                            <div class="review-nav-row">
                                <button type="button" class="review-nav" data-review-prev aria-label="Предыдущий ход">
                                    <x-icon name="arrow-left" :size="16" />
                                </button>
                                <span class="review-label" data-review-label></span>
                                <button type="button" class="review-nav" data-review-next aria-label="Следующий ход">
                                    <x-icon name="arrow-right" :size="16" />
                                </button>
                                <button type="button" class="review-exit" data-review-exit>К текущей</button>
                            </div>
                            <p class="review-comment" data-review-comment aria-live="polite"></p>
                        </div>
                    </div>

                    @include('games._player', ['side' => $bottomSide, 'player' => $state[$bottomSide === 'w' ? 'white' : 'black'], 'state' => $state, 'seat' => $seat, 'game' => $game])

                    <div class="board-controls">
                        <span class="board-caption" data-board-caption>
                            {{ $isActive ? ($myTurn ? 'Ваш ход — выберите фигуру' : ($botTurn ? 'Бот обдумывает ход' : 'Ход соперника')) : ($tournamentWaiting ? 'Ожидание подтверждения игроков' : 'Партия завершена') }}
                        </span>
                        <button class="btn btn-ghost btn-sm" type="button" data-review-start hidden>
                            <x-icon name="spark" :size="15" /> Разбор
                        </button>
                        <button class="btn btn-ghost btn-sm" type="button" data-flip-board>
                            <x-icon name="refresh" :size="15" /> Перевернуть
                        </button>
                        <button class="btn btn-ghost btn-sm" type="button" data-board-fullscreen hidden>
                            <x-icon name="expand" :size="15" /> <span data-fullscreen-label>На весь экран</span>
                        </button>
                        @if ($seat !== null && ! $spectator)
                            <button class="btn btn-ghost btn-sm" type="button" data-reaction-toggle aria-expanded="false">
                                😀 Реакции
                            </button>
                        @endif
                    </div>

                    <div class="premove-note" data-premove-note hidden>
                        <span data-premove-text></span>
                        <button type="button" class="premove-cancel" data-premove-clear>Отменить</button>
                    </div>

                    @if ($seat !== null && ! $spectator)
                        <div class="reaction-panel" data-reaction-panel hidden>
                            <div class="reaction-panel-head">
                                <strong>Реакции</strong>
                                <span>Без чата — только короткие сигналы</span>
                            </div>
                            <div class="reaction-grid">
                                @foreach ($reactionOptions as $reactionKey => $reactionLabel)
                                    <button
                                        class="reaction-option {{ mb_strlen($reactionLabel) <= 2 ? 'is-emoji' : 'is-phrase' }}"
                                        type="button"
                                        data-reaction-key="{{ $reactionKey }}"
                                    >{{ $reactionLabel }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="ready-banner {{ $tournamentWaiting ? 'is-visible' : '' }}" data-ready-banner>
                        <x-icon name="users" :size="18" />
                        <div class="grow">
                            <strong data-ready-title>Партия ждёт игроков</strong>
                            <span data-ready-text>{{ $readyText }}</span>
                        </div>
                        <button class="btn btn-primary btn-sm" type="button" data-action="ready" @if (! $canReady) hidden @endif>
                            Я готов
                        </button>
                    </div>

                    <div class="draw-banner {{ $drawFromOpponent ? 'is-visible' : '' }}" data-draw-banner>
                        <x-icon name="handshake" :size="18" />
                        <div class="grow" data-draw-text>Соперник предлагает ничью.</div>
                        <button class="btn btn-outline btn-sm" type="button" data-action="decline-draw">Отклонить</button>
                        <button class="btn btn-primary btn-sm" type="button" data-action="accept-draw">Принять</button>
                    </div>

                    <div class="result-banner {{ $finished || $aborted ? 'is-visible' : '' }} {{ $resultClass }}" data-result-banner>
                        <span class="step-no" style="width: 40px; height: 40px; flex: none;">
                            <x-icon :name="$resultIcon" :size="18" />
                        </span>
                        <div class="grow">
                            <strong data-result-title>{{ $aborted ? 'Партия отменена' : $resultHeading }}</strong>
                            <span data-result-reason>{{ $resultDetail }}</span>
                        </div>
                        <a class="btn btn-outline btn-sm" href="{{ $game->isTournament() ? route('tournaments.show', $game->tournament_id) : route('games.bot.create') }}">{{ $game->isTournament() ? 'К турниру' : 'Новая партия' }}</a>
                    </div>

                    <div class="game-status {{ $isActive ? 'is-live' : 'is-finished' }}" data-game-status aria-live="polite">
                        <span class="status-dot" aria-hidden="true"></span>
                        <span data-status-text>{{ $initialStatus }}</span>
                        @if ($botTurn)
                            <span class="thinking" data-thinking><span class="thinking-dots"><i></i><i></i><i></i></span> считает…</span>
                        @else
                            <span class="thinking" data-thinking hidden><span class="thinking-dots"><i></i><i></i><i></i></span> считает…</span>
                        @endif
                    </div>
                </div>

                <aside class="game-side">
                    <div class="side-panel">
                        <h2>О партии</h2>
                        <dl class="game-info-grid">
                            <div>
                                <dt>Контроль</dt>
                                <dd>{{ intdiv($game->initial_seconds, 60) }} + {{ $game->increment_seconds }}</dd>
                            </div>
                            <div>
                                <dt>Режим</dt>
                                <dd>{{ $game->type->label() }}</dd>
                            </div>
                            <div>
                                <dt>Код</dt>
                                <dd class="mono">{{ $displayCode }}</dd>
                            </div>
                            <div>
                                <dt>{{ $game->started_at ? 'Начало' : 'Создана' }}</dt>
                                <dd>{{ ($game->started_at ?? $game->created_at)->copy()->locale('ru')->translatedFormat('j M, H:i') }}</dd>
                            </div>
                        </dl>
                        @if ($game->isTournament() && $game->tournament_id)
                            <a class="text-link" style="margin-top: 14px; font-size: 12px;" href="{{ route('tournaments.show', $game->tournament_id) }}">
                                <x-icon name="trophy" :size="14" /> {{ $game->tournament?->name ?? 'Турнир' }} · тур {{ $game->tournament_round }}
                            </a>
                        @endif
                    </div>

                    <div class="side-panel moves-panel">
                        <div class="moves-head">
                            <h2>Ходы</h2>
                            <span data-move-count>Ходов: {{ count($state['moves']) }}</span>
                        </div>
                        <div class="moves-list" data-moves-list>
                            @if (count($state['moves']) === 0)
                                <p class="moves-empty" data-moves-empty>Ходов пока нет. Белые начинают.</p>
                            @else
                                @php $lastIndex = count($state['moves']) - 1; @endphp
                                @foreach (array_chunk($state['moves'], 2, true) as $pair)
                                    <div class="move-row">
                                        <span class="move-no">{{ $loop->iteration }}.</span>
                                        <span class="move-san {{ $lastIndex === array_key_first($pair) ? 'is-last' : '' }}">{{ $pair[array_key_first($pair)] }}</span>
                                        @if (count($pair) > 1)
                                            <span class="move-san {{ $lastIndex === array_key_first($pair) + 1 ? 'is-last' : '' }}">{{ $pair[array_key_first($pair) + 1] }}</span>
                                        @else
                                            <span></span>
                                        @endif
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>

                    @php
                        $analysisCounts = $analysis->countBy('classification');
                        $ratedAnalysis = $analysis->filter(fn ($row) => $row->centipawn_loss !== null);
                        $averageLoss = $ratedAnalysis->isEmpty() ? null : $ratedAnalysis->avg('centipawn_loss');
                        $canAnalyze = ($finished || $aborted) && count($state['moves']) > 0;
                    @endphp

                    <div class="side-panel analysis-panel">
                        <div class="moves-head">
                            <h2>Анализ</h2>
                            <span>{{ $analysis->isEmpty() ? 'оценка ходов' : 'глубина '.$analysis->first()->depth }}</span>
                        </div>

                        @if ($analysis->isEmpty())
                            @if ($canAnalyze)
                                <form method="POST" action="{{ $analysisUrl }}" class="analysis-start">
                                    @csrf
                                    <p class="analysis-empty">Оценка ходов, ошибки и лучшие продолжения. Разбор может занять несколько секунд.</p>
                                    <button class="btn btn-primary btn-sm btn-block" type="submit">
                                        <x-icon name="spark" :size="15" /> Разобрать партию
                                    </button>
                                </form>
                            @else
                                <p class="analysis-empty">{{ $isActive ? 'Появится после завершения партии.' : 'Пока нет ходов для анализа.' }}</p>
                            @endif
                        @else
                            <div class="analysis-summary">
                                @foreach (['best' => 'Лучшие', 'good' => 'Хорошие', 'inaccuracy' => 'Неточности', 'mistake' => 'Ошибки', 'blunder' => 'Зевки'] as $key => $label)
                                    <span class="analysis-count is-{{ $key }}">
                                        <span>{{ $label }}</span>
                                        <strong>{{ $analysisCounts->get($key, 0) }}</strong>
                                    </span>
                                @endforeach
                                @if ($averageLoss !== null)
                                    <span class="analysis-average">Средняя потеря: <strong>{{ number_format($averageLoss / 100, 2, '.', '') }}</strong></span>
                                @endif
                            </div>

                            <div class="analysis-list">
                                @foreach ($analysis as $row)
                                    <button
                                        class="analysis-row is-{{ $row->tone() }}"
                                        type="button"
                                        data-analysis-fen="{{ $analysisPositions[$row->ply]['before'] ?? '' }}"
                                        data-analysis-best="{{ $row->best_move_uci }}"
                                        data-analysis-played="{{ $row->uci }}"
                                        data-analysis-eval="{{ $row->eval_after }}"
                                        data-analysis-label="{{ intdiv($row->ply + 1, 2) }}{{ $row->side === 'w' ? '.' : '…' }} {{ $row->san }} · {{ $row->label() }} · {{ $row->evalLabel() }}"
                                        data-analysis-comment="{{ $row->comment() }}"
                                        title="Показать позицию на доске"
                                    >
                                        <span class="analysis-move">
                                            {{ intdiv($row->ply + 1, 2) }}{{ $row->side === 'w' ? '.' : '…' }}
                                            {{ $row->san }}
                                        </span>
                                        <span class="analysis-badge">{{ $row->label() }}</span>
                                        <span class="analysis-eval">{{ $row->evalLabel() }}</span>
                                        @if ($row->best_move_san && in_array($row->classification, ['inaccuracy', 'mistake', 'blunder'], true) && $row->best_move_san !== $row->san)
                                            <span class="analysis-best">лучше {{ $row->best_move_san }}</span>
                                        @endif
                                        @if ($row->centipawn_loss !== null && $row->centipawn_loss > 0)
                                            <span class="analysis-loss">−{{ number_format($row->centipawn_loss / 100, 2, '.', '') }}</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>

                            @if ($canAnalyze)
                                <form method="POST" action="{{ $analysisUrl }}" class="analysis-refresh">
                                    @csrf
                                    <button class="btn btn-ghost btn-sm" type="submit">Пересчитать</button>
                                </form>
                            @endif
                        @endif
                    </div>

                    <div class="side-panel game-actions">
                        <button class="btn btn-outline" type="button" data-open-share>
                            <x-icon name="share" :size="16" /> Поделиться
                        </button>
                        <a class="btn btn-outline" href="{{ $pgnUrl }}">
                            <x-icon name="download" :size="16" /> PGN
                        </a>
                        @if ($seat !== null && ! $game->isBot())
                            <button class="btn btn-outline" type="button" data-action="offer-draw" @if (! $state['can_offer_draw']) hidden @endif>
                                <x-icon name="handshake" :size="16" /> Ничья
                            </button>
                        @endif
                        @if ($seat !== null)
                            <button class="btn btn-danger" type="button" data-action="resign" @if (! $state['can_resign']) hidden @endif>
                                <x-icon name="flag" :size="16" /> Сдаться
                            </button>
                        @endif
                        <a class="btn btn-primary btn-block" href="{{ route('games.bot.create') }}">
                            <x-icon name="play" :size="16" /> Новая партия
                        </a>
                    </div>

                    <p class="game-note">
                        @if ($seat === null)
                            Вы наблюдаете за партией. Доска обновляется автоматически.
                        @elseif ($game->isBot())
                            Соперник — серверный движок. Все ходы проверяются на сервере.
                        @else
                            Ходы синхронизируются между устройствами автоматически.
                        @endif
                    </p>
                </aside>
            </div>

            <dialog class="share-dialog" data-share-dialog aria-labelledby="share-title">
                <div class="share-card">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <span class="eyebrow">Приглашение</span>
                        <button class="btn btn-ghost btn-sm" type="button" data-close-dialog aria-label="Закрыть">×</button>
                    </div>
                    <h2 id="share-title">Поделиться партией</h2>
                    <p class="small muted">QR-код и ссылка открывают этот стол на телефоне.</p>
                    <x-qr :url="$shareUrl" :size="220" label="QR-код партии {{ $displayCode }}" />
                    <div class="share-code">{{ $displayCode }}</div>
                    <div class="copy-row">
                        <input class="input" type="text" readonly value="{{ $shareUrl }}" data-share-url aria-label="Ссылка на партию">
                        <button class="btn btn-outline btn-sm" type="button" data-copy-from="[data-share-url]" aria-label="Скопировать ссылку">
                            <x-icon name="copy" :size="16" />
                        </button>
                    </div>
                    <div class="share-actions">
                        <button class="btn btn-primary btn-sm" type="button" data-native-share="{{ $shareUrl }}" data-share-title="Партия {{ $displayCode }} в Гамбите">
                            <x-icon name="share" :size="16" /> Поделиться
                        </button>
                        <a class="btn btn-outline btn-sm" href="{{ $pgnUrl }}">
                            <x-icon name="download" :size="16" /> PGN
                        </a>
                    </div>
                </div>
            </dialog>

            <script type="application/json" data-game-state nonce="{{ request()->attributes->get('csp_nonce') }}">@json($state)</script>
        @endif
    </div>
</section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/game.js') }}?v={{ filemtime(public_path('assets/js/game.js')) }}" defer></script>
@endpush
