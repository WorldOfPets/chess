@extends('layouts.app')

@section('title', 'Гамбит — шахматы онлайн')
@section('description', 'Быстрые шахматы: игра против бота, онлайн по коду и турниры клуба «Гамбит».')

@section('content')
<section class="home-page">
    <div class="shell">
        <div class="home-masthead">
            <span>Клуб «Гамбит» · онлайн-шахматы</span>
            <span>{{ now()->locale('ru')->translatedFormat('j F Y') }} · играть можно без входа</span>
        </div>

        <div class="home-hero">
            <div class="home-hero-copy">
                <span class="home-kicker">Партия за партией</span>
                <h1>Партия начинается здесь</h1>
                <p class="home-lead">
                    Бот, друг по ссылке или турнир клуба — выберите стол и играйте.
                    Правила проверяет сервер, часы идут на обеих сторонах.
                </p>
                <div class="home-actions">
                    <a class="btn btn-primary btn-lg" href="{{ route('games.bot.create') }}">
                        <x-icon name="play" :size="17" /> Играть с ботом
                    </a>
                    <a class="btn btn-outline btn-lg" href="{{ route('games.online.create') }}">
                        <x-icon name="users" :size="17" /> Создать стол
                    </a>
                </div>
                <ul class="home-facts">
                    <li><strong>5</strong><span>уровней бота</span></li>
                    <li><strong>120</strong><span>игроков в турнире</span></li>
                    <li><strong>{{ $lessonsCount }}</strong><span>интерактивных уроков</span></li>
                </ul>
            </div>

            <div class="home-hero-board">
                <div class="home-board-frame">
                    <x-chess.board
                        fen="1n1Rkb1r/p4ppp/4q3/4p1B1/4P3/8/PPP2PPP/2K5 b k - 1 17"
                        orientation="w"
                        :interactive="false"
                        :last-move="['from' => 'd1', 'to' => 'd8']"
                    />
                </div>
                <p class="home-board-caption">
                    <strong>Опера, Париж, 1858</strong>
                    <span>Морфи · мат на 17-м ходу</span>
                </p>
            </div>
        </div>

        <section class="home-section" aria-labelledby="home-tables">
            <div class="home-section-head">
                <div>
                    <h2 id="home-tables">Выберите стол</h2>
                    <p>Шесть способов сесть за доску — от тренировки с ботом до турнира клуба.</p>
                </div>
            </div>

            <div class="home-columns">
                <div class="home-primary">
                    <div class="quick-grid">
                        <a class="quick-card" href="{{ route('games.bot.create') }}">
                            <span class="quick-icon"><x-icon name="bot" :size="20" /></span>
                            <div>
                                <h2>Против бота</h2>
                                <p>Пять уровней — от новичка до мастера.</p>
                            </div>
                            <span class="quick-arrow"><x-icon name="arrow-right" :size="16" /></span>
                        </a>

                        <a class="quick-card" href="{{ route('games.online.create') }}">
                            <span class="quick-icon"><x-icon name="users" :size="20" /></span>
                            <div>
                                <h2>Соперник по QR</h2>
                                <p>Стол на двоих, ссылка и QR-код.</p>
                            </div>
                            <span class="quick-arrow"><x-icon name="arrow-right" :size="16" /></span>
                        </a>

                        <a class="quick-card" href="{{ route('join.show') }}">
                            <span class="quick-icon"><x-icon name="link" :size="20" /></span>
                            <div>
                                <h2>По коду</h2>
                                <p>Подключитесь к партии по восьми символам.</p>
                            </div>
                            <span class="quick-arrow"><x-icon name="arrow-right" :size="16" /></span>
                        </a>

                        <a class="quick-card" href="{{ route('lessons.index') }}">
                            <span class="quick-icon"><x-icon name="book" :size="20" /></span>
                            <div>
                                <h2>Уроки шахмат</h2>
                                <p>{{ $lessonsCount }} уроков: от первых ходов до эндшпиля.</p>
                            </div>
                            <span class="quick-arrow"><x-icon name="arrow-right" :size="16" /></span>
                        </a>

                        <a class="quick-card" href="{{ route('puzzles.index') }}">
                            <span class="quick-icon"><x-icon name="swords" :size="20" /></span>
                            <div>
                                <h2>Задачки</h2>
                                <p>Один ход решает. Тактика из каталога Lichess.</p>
                            </div>
                            <span class="quick-arrow"><x-icon name="arrow-right" :size="16" /></span>
                        </a>

                        <a class="quick-card" href="{{ route('tournaments.index') }}">
                            <span class="quick-icon"><x-icon name="trophy" :size="20" /></span>
                            <div>
                                <h2>Турниры</h2>
                                <p>Швейцарка до 120 игроков с автотаблицей.</p>
                            </div>
                            <span class="quick-arrow"><x-icon name="arrow-right" :size="16" /></span>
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
                                            <span class="compact-icon"><x-icon :name="$game->isBot() ? 'bot' : ($game->isTournament() ? 'trophy' : 'users')" :size="15" /></span>
                                            <span class="compact-main">
                                                <strong>{{ $opponent ?: 'Соперник' }}</strong>
                                                <small>{{ $game->type->label() }} · {{ intdiv($game->initial_seconds, 60) }}+{{ $game->increment_seconds }} · {{ $game->code }}</small>
                                            </span>
                                            <x-status-badge :status="$game->status" :label="$game->status->label()" />
                                            <x-icon name="arrow-right" :size="14" />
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
                                                <span class="compact-icon"><x-icon name="trophy" :size="15" /></span>
                                                <span class="compact-main">
                                                    <strong>{{ $entry->tournament->name }}</strong>
                                                    <small>{{ $entry->tournament->roundsLabel() }} · {{ $entry->rank ? '#'.$entry->rank : 'без места' }} · {{ rtrim(rtrim(number_format($entry->score, 1, ',', ''), '0'), ',') }} очк.</small>
                                                </span>
                                                <x-status-badge :status="$entry->tournament->status" :label="$entry->tournament->status->label()" />
                                                <x-icon name="arrow-right" :size="14" />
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
                            <p class="compact-empty">Сейчас нет турниров с открытой регистрацией. Следующий анонс появится здесь.</p>
                        @else
                            <div class="compact-list">
                                @foreach ($openTournaments as $tournament)
                                    <a class="compact-row" href="{{ route('tournaments.show', $tournament) }}">
                                        <span class="compact-icon"><x-icon name="trophy" :size="15" /></span>
                                        <span class="compact-main">
                                            <strong>{{ $tournament->name }}</strong>
                                            <small>{{ $tournament->starts_at?->locale('ru')->translatedFormat('j M, H:i') ?? 'старт по готовности' }} · {{ $tournament->participants_count }}/{{ $tournament->max_players }}</small>
                                        </span>
                                        <x-status-badge :status="$tournament->status" :label="$tournament->status->label()" />
                                        <x-icon name="arrow-right" :size="14" />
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
                                    <span class="bot-level-no">{{ str_pad((string) $level, 2, '0', STR_PAD_LEFT) }}</span>
                                    <span class="bot-level-main">
                                        <strong>{{ $bot['title'] }}</strong>
                                        <small>{{ $bot['name'] }} · {{ $bot['elo'] }}</small>
                                    </span>
                                    <x-icon name="play" :size="13" />
                                </a>
                            @endforeach
                        </div>
                    </div>
                </aside>
            </div>
        </section>
    </div>
</section>
@endsection
