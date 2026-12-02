@extends('layouts.app')

@php
    $limit = $limit ?? min($tournament->max_players, (int) config('chess.max_tournament_players', 120));
    $count = $tournament->participants->where('status', 'active')->count();
    $date = $tournament->starts_at?->copy()->locale('ru')->translatedFormat('j F, H:i');
    $myPairing = null;
    if ($participant !== null) {
        $myPairing = $currentPairings->first(fn ($pairing) => $pairing->white_user_id === $myUserId || $pairing->black_user_id === $myUserId);
    }
    $champion = $tournament->isFinished() ? $standings->first() : null;
@endphp

@section('title', $tournament->name.' — турнир Гамбита')
@section('description', $tournament->description ?: 'Шахматный турнир «'.$tournament->name.'» в клубе «Гамбит».')

@section('content')
<section>
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки" style="padding-top: 20px;">
            <a href="{{ route('home') }}">Гамбит</a>
            <a href="{{ route('tournaments.index') }}">Турниры</a>
            <span>{{ $tournament->name }}</span>
        </nav>
        <div class="tournament-hero">
            <div>
                    <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                        <x-status-badge :status="$tournament->status" :label="$tournament->status->label()" />
                        <span class="meta-row">
                            <x-icon name="users" :size="14" />
                            {{ $count }} из {{ $limit }}
                        </span>
                        <span class="dot-sep"></span>
                        <span class="meta-row">
                            <x-icon name="clock" :size="14" />
                            {{ $tournament->timeControlLabel() }}
                        </span>
                        <span class="dot-sep"></span>
                        <span class="meta-row">{{ $tournament->format->shortLabel() }}{{ $tournament->isKnockout() ? ' · сетка '.$tournament->max_players : '' }}</span>
                        <span class="dot-sep"></span>
                        <span class="meta-row">{{ $tournament->roundsLabel() }}</span>
                    </div>
                    <h1>{{ $tournament->name }}</h1>
                    @if ($tournament->description)
                        <p class="lead">{{ $tournament->description }}</p>
                    @elseif ($tournament->isKnockout())
                        <p class="lead">Плей-офф клуба «Гамбит»: один матч — один выходящий. Сетка и результаты считаются автоматически.</p>
                    @else
                        <p class="lead">Швейцарский турнир клуба «Гамбит». Пары и таблица формируются автоматически.</p>
                    @endif
                    <div class="meta-row" style="margin-top: 16px;">
                        <x-icon name="calendar" :size="15" />
                        <span>{{ $date ? 'Старт: '.$date : 'Старт — по готовности' }}</span>
                        <span class="dot-sep"></span>
                        <span>Организатор: {{ $tournament->creator?->name ?? 'клуб' }}</span>
                    </div>
                </div>
                <div class="tournament-hero-actions">
                    @if ($blocked)
                        <div class="notice" style="justify-content: center; border-color: rgba(224, 139, 124, 0.35); color: var(--danger);">
                            <x-icon name="shield" :size="16" /> Вы заблокированы в этом турнире. Обратитесь к организатору.
                        </div>
                    @elseif ($canJoin)
                        <form method="POST" action="{{ route('tournaments.join', $tournament) }}">
                            @csrf
                            <button class="btn btn-primary btn-lg btn-block" type="submit">
                                <x-icon name="plus" :size="18" /> Записаться
                            </button>
                        </form>
                        <span class="small muted" style="text-align: center;">Свободно мест: {{ max(0, $limit - $count) }}</span>
                    @elseif ($participant && $tournament->isRegistration())
                        <div class="notice" style="justify-content: center;">
                            <x-icon name="check" :size="16" /> Вы зарегистрированы
                        </div>
                        <form method="POST" action="{{ route('tournaments.leave', $tournament) }}" data-confirm="Покинуть турнир? Место освободится для другого участника.">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-ghost btn-sm btn-block" type="submit">Покинуть турнир</button>
                        </form>
                    @elseif ($isFull && $tournament->isRegistration())
                        <div class="notice"><x-icon name="users" :size="16" /> Мест нет — набор закрыт.</div>
                    @elseif ($participant && $myPairing && $myPairing->game)
                        <a class="btn btn-primary btn-lg" href="{{ route('games.show', $myPairing->game) }}">
                            <x-icon name="play" :size="18" /> Моя партия · {{ $tournament->roundLabel($tournament->current_round) }}
                        </a>
                    @elseif ($participant)
                        <div class="notice" style="justify-content: center;"><x-icon name="check" :size="16" /> Вы в турнире</div>
                    @endif

                    @if (auth()->user()?->isAdmin())
                        <a class="btn btn-outline btn-sm" href="{{ route('admin.tournaments.show', $tournament) }}">
                            <x-icon name="shield" :size="15" /> Управление
                        </a>
                    @endif
                </div>
            </div>
        </div>
</section>

<section class="shell">
    <div class="tournament-layout">
        <div>
            @if ($champion)
                <div class="panel panel-pad" style="display: flex; align-items: center; gap: 16px; margin-bottom: 14px; border-color: rgba(216,178,108,.35); background: linear-gradient(120deg, rgba(216,178,108,.11), var(--surface));">
                    <span class="step-no" style="border-color: var(--brass); color: var(--brass-strong); flex: none;"><x-icon name="trophy" :size="20" /></span>
                    <div>
                        <strong style="font-family: var(--font-display); font-size: 24px;">Победитель: {{ $champion['user']->name }}</strong>
                        <p class="small muted">
                            @if ($tournament->isKnockout())
                                {{ $champion['place_label'] }} · Побед: {{ $champion['wins'] }}
                            @else
                                {{ rtrim(rtrim(number_format($champion['score'], 1, ',', ''), '0'), ',') }} очков · {{ $champion['wins'] }} побед · коэффициент Бухгольца {{ $champion['buchholz'] }}
                            @endif
                        </p>
                    </div>
                </div>
            @endif

            <div class="panel">
                <div class="panel-pad" style="padding-bottom: 12px;">
                    <div class="panel-head" style="margin-bottom: 8px;">
                        <div>
                            <h2>{{ $tournament->isKnockout() ? 'Итоговое положение' : 'Турнирная таблица' }}</h2>
                            <p>{{ $tournament->isKnockout() ? 'Плей-офф: места распределяются по стадиям выбывания.' : 'Обновляется автоматически после каждой партии. Тай-брейк — коэффициент Бухгольца.' }}</p>
                        </div>
                        <span class="status-badge is-live">{{ $count }} участников</span>
                    </div>
                </div>

                @if ($standings->isEmpty())
                    <div class="round-empty" style="padding: 28px;">
                        Таблица появится после старта турнира. Сейчас идёт регистрация.
                    </div>
                @else
                    <div class="standings-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width: 38px; text-align: center;">#</th>
                                    <th>Участник</th>
                                    @if ($tournament->isKnockout())
                                        <th>Результат</th>
                                        <th class="hide-mobile">Победы</th>
                                        <th class="hide-mobile">Партии</th>
                                    @else
                                        <th>Очки</th>
                                        <th class="hide-mobile">Бухгольц</th>
                                        <th class="hide-mobile">Победы</th>
                                        <th class="hide-mobile">Партии</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($standings as $row)
                                    <tr class="{{ $row['user']->id === $myUserId ? 'is-me' : '' }}">
                                        <td class="rank-cell {{ $row['rank'] <= 3 ? 'is-podium' : '' }}">{{ $row['rank'] }}</td>
                                        <td>
                                            <div class="player-cell">
                                                <span class="mini-avatar">
                                                    @if ($row['user']->avatar_url)
                                                        <img src="{{ $row['user']->avatar_url }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                                                    @else
                                                        {{ $row['user']->initials() }}
                                                    @endif
                                                </span>
                                                <span>{{ $row['user']->name }}</span>
                                                @if ($row['user']->is_bot) <span class="bye-tag">Бот</span> @endif
                                                @if ($row['user']->id === $myUserId) <span class="bye-tag">Вы</span> @endif
                                            </div>
                                        </td>
                                        @if ($tournament->isKnockout())
                                            <td><strong>{{ $row['place_label'] }}</strong></td>
                                            <td class="hide-mobile">{{ $row['wins'] }}</td>
                                            <td class="hide-mobile">{{ $row['games'] }}</td>
                                        @else
                                            <td class="score-cell">{{ rtrim(rtrim(number_format($row['score'], 1, ',', ''), '0'), ',') }}</td>
                                            <td class="hide-mobile">{{ rtrim(rtrim(number_format($row['buchholz'], 1, ',', ''), '0'), ',') }}</td>
                                            <td class="hide-mobile">{{ $row['wins'] }}</td>
                                            <td class="hide-mobile">{{ $row['games'] }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if ($pairingsByRound->isNotEmpty())
                <div class="panel panel-pad" style="margin-top: 14px;">
                    <div class="panel-head">
                        <div>
                            <h2>{{ $tournament->isKnockout() ? 'Сетка плей-офф' : 'Туры и пары' }}</h2>
                            <p>{{ $tournament->isKnockout() ? 'Раунды создаются автоматически по мере завершения матчей.' : 'Текущий тур подсвечен. Нажмите на тур, чтобы раскрыть все доски.' }}</p>
                        </div>
                        @if ($tournament->isRunning())
                            <x-status-badge status="running" :label="$tournament->roundsLabel()" />
                        @endif
                    </div>

                    @if ($tournament->isKnockout())
                        <div class="bracket-scroll">
                            <div class="bracket" role="list" aria-label="Сетка плей-офф">
                                @foreach ($pairingsByRound as $round => $pairings)
                                    <div class="bracket-round" role="listitem">
                                        <div class="bracket-round-title">{{ $tournament->roundLabel($round) }}</div>
                                        <div class="bracket-matches">
                                            @foreach ($pairings as $pairing)
                                                @php
                                                    $winnerId = $pairing->winner_user_id;
                                                    $whiteWon = $winnerId !== null ? $winnerId === $pairing->white_user_id : $pairing->result === '1-0';
                                                    $blackWon = $winnerId !== null ? $winnerId === $pairing->black_user_id : $pairing->result === '0-1';
                                                    $bracketResult = match ($pairing->result) {
                                                        '1-0' => '1–0',
                                                        '0-1' => '0–1',
                                                        '1/2-1/2' => $winnerId !== null ? '½–½ · тай-брейк' : '½–½',
                                                        null => $pairing->game?->isWaiting() ? 'ожидание' : ($pairing->game?->status?->value === 'active' ? 'идёт' : '—'),
                                                        default => $pairing->result,
                                                    };
                                                @endphp
                                                <div class="bracket-match {{ $round === $tournament->current_round && $tournament->isRunning() ? 'is-current' : '' }}">
                                                    <div class="bracket-player {{ $whiteWon ? 'is-winner' : '' }}">
                                                        <span class="bracket-name">
                                                            {{ $pairing->white?->name ?? '—' }}
                                                            @if ($pairing->white?->is_bot) <span class="bye-tag">Бот</span> @endif
                                                            @if ($pairing->white_user_id === $myUserId) <span class="bye-tag">Вы</span> @endif
                                                        </span>
                                                        <span class="side-dot white"></span>
                                                    </div>
                                                    <div class="bracket-player is-black {{ $blackWon ? 'is-winner' : '' }}">
                                                        <span class="bracket-name">
                                                            @if ($pairing->black_user_id === $myUserId) <span class="bye-tag">Вы</span> @endif
                                                            @if ($pairing->black?->is_bot) <span class="bye-tag">Бот</span> @endif
                                                            {{ $pairing->black?->name ?? '—' }}
                                                        </span>
                                                        <span class="side-dot black"></span>
                                                    </div>
                                                    <div class="bracket-meta">
                                                        <span>Доска {{ $pairing->board }}</span>
                                                        @if (! $pairing->is_bye && $pairing->game)
                                                            <a href="{{ route('games.show', ['game' => $pairing->game, 'watch' => 1]) }}">{{ $bracketResult }}</a>
                                                        @else
                                                            <span>{{ $bracketResult }}</span>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="rounds {{ $tournament->isKnockout() ? 'rounds-after-bracket' : '' }}">
                        @foreach ($pairingsByRound as $round => $pairings)
                            <details class="round {{ $round === $tournament->current_round && $tournament->isRunning() ? 'round-current' : '' }}" {{ $round === $tournament->current_round ? 'open' : '' }}>
                                <summary>
                                    <span class="round-title">{{ $tournament->isKnockout() ? $tournament->roundLabel($round) : 'Тур '.$round }}</span>
                                    <span class="round-count">{{ $pairings->where('is_bye', false)->count() }} {{ $tournament->pluralBoards($pairings->where('is_bye', false)->count()) }}{{ $pairings->where('is_bye', true)->isNotEmpty() ? ' · бай' : '' }}</span>
                                </summary>
                                @foreach ($pairings as $pairing)
                                    @php
                                        $winnerId = $pairing->winner_user_id;
                                        $whiteWon = $winnerId !== null ? $winnerId === $pairing->white_user_id : $pairing->result === '1-0';
                                        $blackWon = $winnerId !== null ? $winnerId === $pairing->black_user_id : $pairing->result === '0-1';
                                        $resultText = match ($pairing->result) {
                                            '1-0' => '1–0',
                                            '0-1' => '0–1',
                                            '1/2-1/2' => $winnerId !== null ? '½–½ · тай-брейк' : '½–½',
                                            null => $pairing->game?->isWaiting() ? 'ожидание' : ($pairing->game?->status?->value === 'active' ? 'идёт' : '—'),
                                            default => $pairing->result,
                                        };
                                    @endphp
                                    <div class="pairing {{ $pairing->is_bye ? 'is-bye' : '' }}">
                                        <span class="pairing-board">{{ $pairing->is_bye ? '—' : $pairing->board }}</span>
                                        <span class="pairing-player {{ $whiteWon ? 'is-winner' : '' }}">
                                            <span class="side-dot white"></span>
                                            {{ $pairing->white?->name ?? '—' }}
                                            @if ($pairing->white?->is_bot) <span class="bye-tag">Бот</span> @endif
                                            @if ($pairing->white_user_id === $myUserId) <span class="bye-tag">Вы</span> @endif
                                        </span>
                                        <span class="pairing-vs">{{ $pairing->is_bye ? 'бай' : 'vs' }}</span>
                                        <span class="pairing-player is-black {{ $blackWon ? 'is-winner' : '' }}">
                                            @if ($pairing->black_user_id === $myUserId) <span class="bye-tag">Вы</span> @endif
                                            @if ($pairing->black?->is_bot) <span class="bye-tag">Бот</span> @endif
                                            {{ $pairing->black?->name ?? '—' }}
                                            @if (! $pairing->is_bye) <span class="side-dot black"></span> @endif
                                        </span>
                                        <span class="pairing-result">
                                            @if (! $pairing->is_bye && $pairing->game)
                                                <a
                                                    href="{{ route('games.show', ['game' => $pairing->game, 'watch' => 1]) }}"
                                                    aria-label="Смотреть партию {{ $pairing->white?->name ?? '—' }} — {{ $pairing->black?->name ?? '—' }}, {{ $tournament->isKnockout() ? $tournament->roundLabel($round) : 'тур '.$round }}, {{ $resultText === 'идёт' ? 'идёт' : 'результат '.$resultText }}"
                                                >{{ $resultText }}</a>
                                            @else
                                                {{ $resultText }}
                                            @endif
                                            @if ($pairing->game?->isWaiting())
                                                <span class="bye-tag">ждёт</span>
                                            @endif
                                        </span>
                                    </div>
                                @endforeach
                            </details>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <aside class="tournament-side">
            <div class="panel panel-pad">
                <div class="panel-head">
                    <div>
                        <h2>Регламент</h2>
                        <p>Коротко о правилах стола</p>
                    </div>
                </div>
                <div class="tournament-rules">
                    @if ($tournament->isKnockout())
                        <div class="rule-row"><x-icon name="trophy" :size="16" /><span><strong>Плей-офф.</strong> Проигравший выбывает; победитель проходит дальше. Сетка и следующие раунды создаются автоматически.</span></div>
                        <div class="rule-row"><x-icon name="board" :size="16" /><span><strong>{{ $tournament->max_players }} участников.</strong> {{ $tournament->knockoutMainRounds() }} {{ $tournament->pluralTours($tournament->knockoutMainRounds()) }} сетки{{ $tournament->third_place ? ' + матч за 3-е место' : '' }}. Свободные слоты заполняют боты уровня 1.</span></div>
                        <div class="rule-row"><x-icon name="clock" :size="16" /><span><strong>{{ $tournament->timeControlLabel() }}.</strong> При ничьей проходит игрок с большим остатком времени; затем сравнение материала и жребий.</span></div>
                        <div class="rule-row"><x-icon name="users" :size="16" /><span><strong>До {{ $limit }} участников.</strong> Люди попадают в сетку после входа через Яндекс; боты добавляются при старте.</span></div>
                        <div class="rule-row"><x-icon name="clock" :size="16" /><span><strong>Часы запускаются после подтверждения.</strong> Оба игрока открывают партию и нажимают «Я готов»; партии с ботами ждут только человека.</span></div>
                    @else
                        <div class="rule-row"><x-icon name="board" :size="16" /><span><strong>Швейцарская система.</strong> Пары формируются по очкам, повторные встречи исключаются. При нечётном числе игроков — бай.</span></div>
                        <div class="rule-row"><x-icon name="clock" :size="16" /><span><strong>{{ $tournament->timeControlLabel() }}.</strong> Время и добавка одинаковы для всех партий турнира.</span></div>
                        <div class="rule-row"><x-icon name="users" :size="16" /><span><strong>До {{ $limit }} участников.</strong> Запись открыта только авторизованным через Яндекс ID.</span></div>
                        <div class="rule-row"><x-icon name="trophy" :size="16" /><span><strong>Очки:</strong> победа — 1, ничья — ½, поражение — 0. Тай-брейк — Бухгольц, Зоннеборн-Бергер, число побед.</span></div>
                    @endif
                </div>
            </div>

            <div class="panel panel-pad">
                <div class="panel-head">
                    <div>
                        <h2>Участники</h2>
                        <p>{{ $count }} из {{ $limit }} · {{ $tournament->isRegistration() ? 'запись открыта' : 'состав зафиксирован' }}</p>
                    </div>
                </div>
                <div class="participants-list">
                    @forelse ($tournament->participants->where('status', 'active') as $index => $entry)
                        <div class="participant-row">
                            <span class="participant-no">{{ $index + 1 }}</span>
                            <span class="mini-avatar">
                                @if ($entry->user->avatar_url)
                                    <img src="{{ $entry->user->avatar_url }}" alt="" loading="lazy" referrerpolicy="no-referrer">
                                @else
                                    {{ $entry->user->initials() }}
                                @endif
                            </span>
                            <span>{{ $entry->user->name }}</span>
                            @if ($entry->user->is_bot) <span class="bye-tag">Бот</span> @endif
                            @if ($entry->user_id === $myUserId) <span class="bye-tag">Вы</span> @endif
                        </div>
                    @empty
                        <p class="round-empty">Пока никто не записался. Будьте первым.</p>
                    @endforelse
                </div>
            </div>
        </aside>
    </div>
</section>
@endsection
