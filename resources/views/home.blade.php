@extends('layouts.app')

@section('title', 'Гамбит — шахматы онлайн')
@section('description', 'Быстрые шахматы: игра против бота, онлайн по коду и турниры клуба «Гамбит».')

@section('content')
<section class="home-page">
    <div class="shell">
        <div class="home-top">
            <div>
                <span class="eyebrow">Клуб «Гамбит»</span>
                <h1>Играть</h1>
                <p class="home-sub">Партия в один клик. Без лишнего.</p>
            </div>
            <div class="home-stats">
                <span><strong>5</strong> уровней бота</span>
                <span><strong>120</strong> игроков в турнире</span>
                <span><strong>8</strong> символов в коде</span>
            </div>
        </div>

        <div class="home-columns">
            <div class="home-primary">
                <div class="quick-grid">
                    <a class="quick-card is-main" href="{{ route('games.bot.create') }}">
                        <span class="quick-icon"><x-icon name="bot" :size="22" /></span>
                        <div>
                            <h2>Против бота</h2>
                            <p>Пять уровней, от новичка до мастера.</p>
                        </div>
                        <span class="quick-arrow"><x-icon name="arrow-right" :size="18" /></span>
                    </a>

                    <a class="quick-card" href="{{ route('games.online.create') }}">
                        <span class="quick-icon"><x-icon name="users" :size="22" /></span>
                        <div>
                            <h2>Соперник по QR</h2>
                            <p>Создайте стол и поделитесь ссылкой.</p>
                        </div>
                        <span class="quick-arrow"><x-icon name="arrow-right" :size="18" /></span>
                    </a>

                    <a class="quick-card" href="{{ route('join.show') }}">
                        <span class="quick-icon"><x-icon name="link" :size="22" /></span>
                        <div>
                            <h2>По коду</h2>
                            <p>Подключитесь к чужой партии.</p>
                        </div>
                        <span class="quick-arrow"><x-icon name="arrow-right" :size="18" /></span>
                    </a>

                    <a class="quick-card" href="{{ route('lessons.index') }}">
                        <span class="quick-icon"><x-icon name="book" :size="22" /></span>
                        <div>
                            <h2>Уроки шахмат</h2>
                            <p>От первых ходов до тактики, стратегии и эндшпилей — с заданиями на доске.</p>
                        </div>
                        <span class="quick-arrow"><x-icon name="arrow-right" :size="18" /></span>
                    </a>

                    <a class="quick-card is-wide" href="{{ route('puzzles.index') }}">
                        <span class="quick-icon"><x-icon name="swords" :size="22" /></span>
                        <div>
                            <h2>Задачки</h2>
                            <p>Один ход решает. Дебют, тактика, защита и эндшпиль.</p>
                        </div>
                        <span class="quick-arrow"><x-icon name="arrow-right" :size="18" /></span>
                    </a>
                </div>

                @auth
                    @if ($myGames->isNotEmpty())
                        <section class="home-block">
                            <div class="home-block-head">
                                <h2>Продолжить</h2>
                                <a class="text-link" href="{{ route('games.index') }}">Все партии <x-icon name="arrow-right" :size="14" /></a>
                            </div>
                            <div class="compact-list">
                                @foreach ($myGames as $game)
                                    @php
                                        $mySide = $game->sideOf(auth()->user());
                                        $opponent = $mySide === 'b' ? $game->white_name : $game->black_name;
                                    @endphp
                                    <a class="compact-row" href="{{ route('games.show', $game) }}">
                                        <span class="compact-icon"><x-icon :name="$game->isBot() ? 'bot' : ($game->isTournament() ? 'trophy' : 'users')" :size="16" /></span>
                                        <span class="compact-main">
                                            <strong>{{ $opponent ?: 'Соперник' }}</strong>
                                            <small>{{ $game->type->label() }} · {{ intdiv($game->initial_seconds, 60) }}+{{ $game->increment_seconds }} · {{ $game->code }}</small>
                                        </span>
                                        <x-status-badge :status="$game->status" :label="$game->status->label()" />
                                        <x-icon name="arrow-right" :size="15" />
                                    </a>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if ($myTournaments->isNotEmpty())
                        <section class="home-block">
                            <div class="home-block-head">
                                <h2>Мои турниры</h2>
                                <a class="text-link" href="{{ route('tournaments.index') }}">Все турниры <x-icon name="arrow-right" :size="14" /></a>
                            </div>
                            <div class="compact-list">
                                @foreach ($myTournaments as $entry)
                                    @if ($entry->tournament)
                                        <a class="compact-row" href="{{ route('tournaments.show', $entry->tournament) }}">
                                            <span class="compact-icon"><x-icon name="trophy" :size="16" /></span>
                                            <span class="compact-main">
                                                <strong>{{ $entry->tournament->name }}</strong>
                                                <small>{{ $entry->tournament->roundsLabel() }} · {{ $entry->rank ? '#'.$entry->rank : 'без места' }} · {{ rtrim(rtrim(number_format($entry->score, 1, ',', ''), '0'), ',') }} очк.</small>
                                            </span>
                                            <x-status-badge :status="$entry->tournament->status" :label="$entry->tournament->status->label()" />
                                            <x-icon name="arrow-right" :size="15" />
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        </section>
                    @endif

                @endauth

                    <section class="home-block">
                        <div class="home-block-head">
                            <h2>Открытая регистрация</h2>
                            <a class="text-link" href="{{ route('tournaments.index', ['status' => 'registration']) }}">Все <x-icon name="arrow-right" :size="14" /></a>
                        </div>
                        @if ($openTournaments->isEmpty())
                            <p class="compact-empty">Сейчас нет турниров с открытой регистрацией.</p>
                        @else
                            <div class="compact-list">
                                @foreach ($openTournaments as $tournament)
                                    <a class="compact-row" href="{{ route('tournaments.show', $tournament) }}">
                                        <span class="compact-icon"><x-icon name="trophy" :size="16" /></span>
                                        <span class="compact-main">
                                            <strong>{{ $tournament->name }}</strong>
                                            <small>{{ $tournament->starts_at?->locale('ru')->translatedFormat('j M, H:i') ?? 'старт по готовности' }} · {{ $tournament->participants_count }}/{{ $tournament->max_players }}</small>
                                        </span>
                                        <x-status-badge :status="$tournament->status" :label="$tournament->status->label()" />
                                        <x-icon name="arrow-right" :size="15" />
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </section>
            </div>

            <aside class="home-side">
                <div class="side-panel">
                    <h2>Уровень бота</h2>
                    <div class="bot-level-list">
                        @foreach ($botLevels as $level => $bot)
                            <a class="bot-level-row" href="{{ route('games.bot.create') }}">
                                <span class="bot-level-no">{{ $level }}</span>
                                <span class="bot-level-main">
                                    <strong>{{ $bot['title'] }}</strong>
                                    <small>{{ $bot['name'] }} · {{ $bot['elo'] }}</small>
                                </span>
                                <x-icon name="play" :size="14" />
                            </a>
                        @endforeach
                    </div>
                </div>
            </aside>
        </div>
    </div>
</section>
@endsection
