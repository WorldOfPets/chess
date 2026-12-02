@extends('layouts.app')

@section('title', 'Мои партии — Гамбит')

@section('content')
<section class="page-hero">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('home') }}">Гамбит</a>
            <span>Мои партии</span>
        </nav>
        <div class="page-hero-row">
            <div>
                <span class="eyebrow">Личная история</span>
                <h1>Мои партии</h1>
                <p class="lead">Партии с ботом, друзьями и турнирные встречи. Логин через Яндекс сохраняет их между устройствами.</p>
            </div>
            <div class="page-hero-actions">
                <a class="btn btn-primary" href="{{ route('games.bot.create') }}"><x-icon name="play" :size="17" /> С ботом</a>
                <a class="btn btn-outline" href="{{ route('games.online.create') }}"><x-icon name="users" :size="17" /> С другом</a>
            </div>
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="shell">
        @if ($games->isEmpty())
            <div class="empty-state">
                <span class="empty-icon"><x-icon name="board" :size="28" /></span>
                <h2>Пока ни одной партии</h2>
                <p>Начните с бота или создайте стол и отправьте другу короткий код.</p>
                <div class="hero-actions" style="justify-content: center; margin-top: 4px;">
                    <a class="btn btn-primary" href="{{ route('games.bot.create') }}">Играть с ботом</a>
                    <a class="btn btn-outline" href="{{ route('games.online.create') }}">Создать стол</a>
                </div>
            </div>
        @else
            <div class="game-list">
                @foreach ($games as $game)
                    @php
                        $mySide = $game->sideOf(auth()->user());
                        $opponent = $mySide === 'b' ? $game->white_name : $game->black_name;
                        $date = $game->updated_at->copy()->locale('ru')->translatedFormat('j M, H:i');
                    @endphp
                    <a class="game-row" href="{{ route('games.show', $game) }}">
                        <div class="game-row-main">
                            <span class="game-row-icon"><x-icon :name="$game->isBot() ? 'bot' : ($game->isTournament() ? 'trophy' : 'users')" :size="19" /></span>
                            <div>
                                <h3>{{ $opponent ?: 'Ожидаем соперника' }}</h3>
                                <div class="meta-row">
                                    <x-status-badge :status="$game->status" :label="$game->status->label()" />
                                    <span>{{ $game->type->label() }} · {{ $game->code }}</span>
                                    <span class="dot-sep"></span>
                                    <span>{{ $date }}</span>
                                </div>
                            </div>
                        </div>
                        <div class="meta-row">
                            <x-icon name="clock" :size="14" />
                            <span>{{ intdiv($game->initial_seconds, 60) }} + {{ $game->increment_seconds }}</span>
                            @if ($game->isTournament() && $game->tournament_round)
                                <span class="dot-sep"></span>
                                <span>Тур {{ $game->tournament_round }}</span>
                            @endif
                        </div>
                        <div class="game-row-result">
                            <strong>{{ $game->resultLabelFor(auth()->user()) }}</strong>
                            <span>{{ $game->reasonLabel() ?? 'Игра продолжается' }}</span>
                        </div>
                    </a>
                @endforeach
            </div>

            {{ $games->links() }}
        @endif
    </div>
</section>
@endsection
