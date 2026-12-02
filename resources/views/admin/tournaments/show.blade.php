@extends('layouts.app')

@php
    $activeParticipants = $tournament->participants->where('status', 'active');
    $count = $activeParticipants->count();
    $leader = $standings->first();
    $canEdit = $tournament->isRegistration() || $tournament->isDraft();
    $canStart = $tournament->isRegistration() && ($tournament->isKnockout() ? $count >= 1 : $count >= 2);
    $canNext = $tournament->isSwiss() && $tournament->isRunning() && $tournament->current_round < $tournament->rounds && $pending === 0;
    $currentRoundPairings = $rounds->get($tournament->current_round, collect());
    $humanCount = $activeParticipants->filter(fn ($entry) => $entry->user !== null && ! $entry->user->is_bot)->count();
    $botsNeeded = max(0, $limit - $count);
@endphp

@section('title', $tournament->name.' — управление — Гамбит')

@section('content')
<section class="admin-page">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('admin.dashboard') }}">Админ</a>
            <a href="{{ route('admin.tournaments.index') }}">Турниры</a>
            <span>{{ $tournament->name }}</span>
        </nav>

        <div class="page-hero-row" style="margin-bottom: 20px;">
            <div>
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 9px; margin-bottom: 8px;">
                    <x-status-badge :status="$tournament->status" :label="$tournament->status->label()" />
                    <span class="meta-row"><x-icon name="users" :size="14" /> {{ $count }} / {{ $limit }}</span>
                    <span class="dot-sep"></span>
                    <span class="meta-row"><x-icon name="clock" :size="14" /> {{ $tournament->timeControlLabel() }}</span>
                    <span class="dot-sep"></span>
                    <span class="meta-row">{{ $tournament->format->shortLabel() }}{{ $tournament->isKnockout() ? ' · сетка '.$tournament->max_players : '' }}</span>
                    <span class="dot-sep"></span>
                    <span class="meta-row">{{ $tournament->roundsLabel() }}</span>
                </div>
                <h1 style="font-size: clamp(2rem, 4vw, 3rem);">{{ $tournament->name }}</h1>
            </div>
            <div class="admin-actions">
                <a class="btn btn-outline btn-sm" href="{{ route('tournaments.show', $tournament) }}"><x-icon name="external" :size="15" /> Публичная страница</a>
                @if ($canEdit)
                    <a class="btn btn-outline btn-sm" href="{{ route('admin.tournaments.edit', $tournament) }}">Настройки</a>
                @endif
            </div>
        </div>

        @include('admin._tabs')

        <div class="stat-grid">
            <div class="stat-card"><span>Участники</span><strong>{{ $count }}</strong></div>
            <div class="stat-card"><span>{{ $tournament->isKnockout() ? 'Текущий раунд' : 'Текущий тур' }}</span><strong>{{ $tournament->current_round }}<small style="font-size: 15px; color: var(--muted);"> / {{ $tournament->rounds }}</small></strong></div>
            <div class="stat-card"><span>Не завершено партий</span><strong>{{ $pending }}</strong></div>
            <div class="stat-card"><span>Лидер</span><strong style="font-family: var(--font-ui); font-size: 18px; margin-top: 10px;">{{ $leader ? $leader['user']->name : '—' }}</strong></div>
        </div>

        <div class="admin-actions" style="margin-bottom: 20px;">
            @if ($tournament->isRegistration())
                @if ($botsNeeded > 0)
                    <form method="POST" action="{{ route('admin.tournaments.start-with-bots', $tournament) }}" data-confirm="Добавить ботов: {{ $botsNeeded }} (уровень 1) и начать турнир?">
                        @csrf
                        <button class="btn btn-primary" type="submit" @disabled($humanCount < 1)>
                            <x-icon name="bot" :size="16" />
                            Заполнить ботами ({{ $botsNeeded }}) и начать
                        </button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.tournaments.start', $tournament) }}" data-confirm="Начать турнир и сформировать пары первого тура? Регистрация закроется.">
                    @csrf
                    <button class="btn {{ $botsNeeded > 0 ? 'btn-outline' : 'btn-primary' }}" type="submit" @disabled(! $canStart)>
                        <x-icon name="play" :size="16" /> Начать турнир
                    </button>
                </form>
                @if ($humanCount < 1)
                    <span class="small muted" style="align-self:center;">Нужен хотя бы один реальный участник — остальных заменят боты.</span>
                @elseif ($botsNeeded > 0)
                    <span class="small muted" style="align-self:center;">Свободных мест: {{ $botsNeeded }} — их займут боты уровня 1.</span>
                @endif
            @endif

            @if ($tournament->isRunning() && $tournament->isSwiss())
                <form method="POST" action="{{ route('admin.tournaments.next-round', $tournament) }}" data-confirm="Сформировать пары следующего тура?{{ $pending > 0 ? ' Некоторые партии ещё не завершены — сначала завершите их.' : '' }}">
                    @csrf
                    <button class="btn btn-primary" type="submit" @disabled(! $canNext)>
                        <x-icon name="refresh" :size="16" /> Следующий тур
                    </button>
                </form>
                @if ($pending > 0)
                    <span class="small muted" style="align-self:center;">Завершите партии текущего тура: {{ $pending }}.</span>
                @endif
                @if ($tournament->current_round >= $tournament->rounds)
                    <span class="small muted" style="align-self:center;">Все туры сыграны — завершите турнир.</span>
                @endif
            @endif

            @if ($tournament->isRunning() && $tournament->isKnockout())
                <span class="small muted" style="align-self:center;">
                    <x-icon name="refresh" :size="15" style="display:inline; vertical-align:-2px;" />
                    Сетка плей-офф рассчитывается автоматически.
                </span>
            @endif

            @if ($tournament->isRunning())
                <form method="POST" action="{{ route('admin.tournaments.finish', $tournament) }}" data-confirm="Завершить турнир? Незавершённые партии будут остановлены, таблица зафиксирована.">
                    @csrf
                    <button class="btn btn-danger" type="submit"><x-icon name="flag" :size="16" /> Завершить турнир</button>
                </form>
            @endif

            @if ($rounds->isEmpty())
                <form method="POST" action="{{ route('admin.tournaments.destroy', $tournament) }}" data-confirm="Удалить турнир без партий? Действие необратимо.">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-ghost btn-sm" type="submit"><x-icon name="trash" :size="16" /> Удалить</button>
                </form>
            @endif
        </div>

        @if ($tournament->isRunning())
            <div class="notice" style="margin-bottom: 18px;">
                <x-icon name="info" :size="17" />
                <span>
                    @if ($tournament->isKnockout())
                        {{ $tournament->roundLabel($tournament->current_round) }}: {{ $currentRoundPairings->where('is_bye', false)->count() }} {{ $tournament->pluralBoards($currentRoundPairings->where('is_bye', false)->count()) }}, не завершено — {{ $pending }}.
                        Следующий раунд и матч за 3-е место создаются автоматически.
                    @else
                        Тур {{ $tournament->current_round }}: {{ $currentRoundPairings->where('is_bye', false)->count() }} {{ $tournament->pluralBoards($currentRoundPairings->where('is_bye', false)->count()) }}, не завершено — {{ $pending }}.
                        @if ($canNext) Все партии завершены, можно формировать следующий тур. @endif
                    @endif
                </span>
            </div>
        @endif

        <div class="admin-grid">
            <div>
                <div class="panel">
                    <div class="panel-pad" style="padding-bottom: 8px;">
                        <div class="panel-head">
                            <div>
                                <h2>{{ $tournament->isKnockout() ? 'Итоговое положение' : 'Таблица' }}</h2>
                                <p>{{ $tournament->isKnockout() ? 'Плей-офф: места распределяются по стадиям выбывания.' : 'Считается автоматически по завершённым партиям.' }}</p>
                            </div>
                            <span class="status-badge is-live">{{ $count }} участников</span>
                        </div>
                    </div>
                    @if ($standings->isEmpty())
                        <p class="round-empty" style="padding: 24px;">Участников пока нет.</p>
                    @else
                        <div class="standings-wrap">
                            <table class="data-table">
                                <thead>
                                    @if ($tournament->isKnockout())
                                        <tr><th style="text-align:center;">#</th><th>Участник</th><th>Результат</th><th class="hide-mobile">Победы</th></tr>
                                    @else
                                        <tr><th style="text-align:center;">#</th><th>Участник</th><th>Очки</th><th class="hide-mobile">Бухгольц</th><th class="hide-mobile">Победы</th></tr>
                                    @endif
                                </thead>
                                <tbody>
                                    @foreach ($standings as $row)
                                        <tr>
                                            <td class="rank-cell">{{ $row['rank'] }}</td>
                                            <td>
                                                {{ $row['user']->name }}
                                                @if ($row['user']->is_bot) <span class="bye-tag">Бот</span> @endif
                                            </td>
                                            @if ($tournament->isKnockout())
                                                <td><strong>{{ $row['place_label'] }}</strong></td>
                                                <td class="hide-mobile">{{ $row['wins'] }}</td>
                                            @else
                                                <td class="score-cell">{{ rtrim(rtrim(number_format($row['score'], 1, ',', ''), '0'), ',') }}</td>
                                                <td class="hide-mobile">{{ rtrim(rtrim(number_format($row['buchholz'], 1, ',', ''), '0'), ',') }}</td>
                                                <td class="hide-mobile">{{ $row['wins'] }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

                <div class="panel panel-pad" style="margin-top: 14px;">
                    <div class="panel-head">
                        <div>
                            <h2>{{ $tournament->isKnockout() ? 'Раунды' : 'Туры' }}</h2>
                            <p>Пары и результаты. Ссылки открывают партии.</p>
                        </div>
                    </div>
                    @if ($rounds->isEmpty())
                        <p class="small muted">Турнир ещё не начат. Регистрация: {{ $count }} участников.</p>
                    @else
                        <div class="rounds">
                            @foreach ($rounds as $round => $pairings)
                                <details class="round {{ $round === $tournament->current_round ? 'round-current' : '' }}" {{ $round === $tournament->current_round ? 'open' : '' }}>
                                    <summary>
                                        <span class="round-title">{{ $tournament->isKnockout() ? $tournament->roundLabel($round) : 'Тур '.$round }}</span>
                                        <span class="round-count">{{ $pairings->where('is_bye', false)->count() }} {{ $tournament->pluralBoards($pairings->where('is_bye', false)->count()) }}{{ $pairings->where('is_bye', true)->isNotEmpty() ? ' · бай' : '' }}</span>
                                    </summary>
                                    @foreach ($pairings as $pairing)
                                        @php
                                            $winnerId = $pairing->winner_user_id;
                                            $whiteWon = $winnerId !== null ? $winnerId === $pairing->white_user_id : $pairing->result === '1-0';
                                            $blackWon = $winnerId !== null ? $winnerId === $pairing->black_user_id : $pairing->result === '0-1';
                                        @endphp
                                        <div class="pairing {{ $pairing->is_bye ? 'is-bye' : '' }}">
                                            <span class="pairing-board">{{ $pairing->is_bye ? '—' : $pairing->board }}</span>
                                            <span class="pairing-player {{ $whiteWon ? 'is-winner' : '' }}">
                                                <span class="side-dot white"></span>
                                                {{ $pairing->white?->name ?? '—' }}
                                                @if ($pairing->white?->is_bot) <span class="bye-tag">Бот</span> @endif
                                            </span>
                                            <span class="pairing-vs">{{ $pairing->is_bye ? 'бай' : 'vs' }}</span>
                                            <span class="pairing-player is-black {{ $blackWon ? 'is-winner' : '' }}">
                                                @if ($pairing->black?->is_bot) <span class="bye-tag">Бот</span> @endif
                                                {{ $pairing->black?->name ?? '—' }}
                                                @if (! $pairing->is_bye) <span class="side-dot black"></span> @endif
                                            </span>
                                            <span class="pairing-result">
                                                @if ($pairing->game)
                                                    <a
                                                        href="{{ route('games.show', $pairing->game) }}"
                                                        aria-label="Партия {{ $pairing->white?->name ?? '—' }} — {{ $pairing->black?->name ?? '—' }}, {{ $tournament->isKnockout() ? $tournament->roundLabel($round) : 'тур '.$round }}, {{ $pairing->result ? 'результат '.$pairing->result : 'идёт' }}"
                                                    >{{ $pairing->result ?? 'идёт' }}</a>
                                                @else
                                                    {{ $pairing->result ?? '—' }}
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
                    @endif
                </div>
            </div>

            <aside class="tournament-side">
                <div class="panel panel-pad">
                    <div class="panel-head">
                        <div>
                            <h2>Участники</h2>
                            <p>{{ $count }} из {{ $limit }} · запись {{ $tournament->isRegistration() ? 'открыта' : 'закрыта' }}</p>
                        </div>
                    </div>
                    <div class="participants-list">
                        @forelse ($tournament->participants as $index => $entry)
                            <div class="participant-row {{ $entry->status === 'blocked' ? 'is-blocked' : '' }}">
                                <span class="participant-no">{{ $index + 1 }}</span>
                                <span class="participant-name">{{ $entry->user->name }}</span>
                                @if ($entry->user->is_bot)
                                    <span class="bye-tag">Бот</span>
                                @elseif ($entry->status === 'blocked')
                                    <span class="bye-tag is-danger">заблокирован</span>
                                    <form method="POST" action="{{ route('admin.tournaments.participants.unblock', [$tournament, $entry]) }}" class="participant-action">
                                        @csrf
                                        <button class="btn btn-ghost btn-sm" type="submit">Разблокировать</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.tournaments.participants.block', [$tournament, $entry]) }}" class="participant-action" data-confirm="Заблокировать {{ $entry->user->name }} в турнире? Текущая партия будет засчитана как поражение.">
                                        @csrf
                                        <button class="btn btn-ghost btn-sm" type="submit">Блок</button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <p class="round-empty">Пока никто не записался.</p>
                        @endforelse
                    </div>
                </div>

                <div class="panel panel-pad">
                    <div class="panel-head">
                        <div>
                            <h2>Готовность</h2>
                            <p>Шаги турнира.</p>
                        </div>
                    </div>
                    <div class="tournament-rules">
                        <div class="rule-row"><x-icon name="users" :size="16" /><span>Регистрация: {{ $tournament->isRegistration() ? 'открыта' : 'закрыта' }} · {{ $count }} / {{ $limit }}.</span></div>
                        <div class="rule-row"><x-icon name="board" :size="16" /><span>Формат: {{ $tournament->format->shortLabel() }}. {{ $tournament->isKnockout() ? 'Раунды' : 'Туры' }}: {{ $tournament->current_round }} из {{ $tournament->rounds }}.</span></div>
                        <div class="rule-row"><x-icon name="clock" :size="16" /><span>Контроль: {{ $tournament->timeControlLabel() }}.</span></div>
                        <div class="rule-row"><x-icon name="trophy" :size="16" /><span>Лидер: {{ $leader ? $leader['user']->name : '—' }}.</span></div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</section>
@endsection
