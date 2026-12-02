@extends('layouts.app')

@section('title', $user->name.' — профиль — Гамбит')

@php
    $joined = $user->created_at?->copy()->locale('ru')->translatedFormat('j F Y');
    $lastLogin = $user->last_login_at?->copy()->locale('ru')->translatedFormat('j F, H:i');
@endphp

@section('content')
<section class="shell">
    <div class="profile-head">
        <span class="profile-avatar">
            @if ($user->avatar_url)
                <img src="{{ $user->avatar_url }}" alt="" width="112" height="112" referrerpolicy="no-referrer">
            @else
                {{ $user->initials() }}
            @endif
        </span>
        <div class="profile-copy">
            <span class="eyebrow">Игрок клуба</span>
            <h1>{{ $user->name }}</h1>
            <div class="meta-row">
                <span><x-icon name="user" :size="14" style="display:inline; vertical-align: -2px;" /> Яндекс ID: {{ $user->yandex_id }}</span>
                @if ($user->email)
                    <span>{{ $user->email }}</span>
                @endif
                <span>В клубе с {{ $joined }}</span>
                @if ($user->isAdmin())
                    <span class="bye-tag">администратор</span>
                @endif
            </div>
        </div>
        <div style="margin-left: auto; display: flex; gap: 8px; flex-wrap: wrap;">
            @if ($user->isAdmin())
                <a class="btn btn-outline btn-sm" href="{{ route('admin.dashboard') }}"><x-icon name="shield" :size="16" /> Админ</a>
            @endif
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-ghost btn-sm" type="submit"><x-icon name="logout" :size="16" /> Выйти</button>
            </form>
        </div>
    </div>

    <div class="profile-body">
        <div>
            <div class="section-head" style="margin-bottom: 16px;">
                <div>
                    <span class="eyebrow">История</span>
                    <h2>Последние партии</h2>
                </div>
                <a class="text-link" href="{{ route('games.index') }}">Все партии <x-icon name="arrow-right" :size="15" /></a>
            </div>

            @if ($games->isEmpty())
                <div class="empty-state">
                    <span class="empty-icon"><x-icon name="board" :size="26" /></span>
                    <h2>Партий пока нет</h2>
                    <p>Начните с бота или позовите друга коротким кодом.</p>
                    <div class="hero-actions" style="justify-content:center;">
                        <a class="btn btn-primary" href="{{ route('games.bot.create') }}">Играть</a>
                    </div>
                </div>
            @else
                <div class="game-list">
                    @foreach ($games as $game)
                        @php
                            $mySide = $game->sideOf($user);
                            $opponent = $mySide === 'b' ? $game->white_name : $game->black_name;
                        @endphp
                        <a class="game-row" href="{{ route('games.show', $game) }}">
                            <div class="game-row-main">
                                <span class="game-row-icon"><x-icon :name="$game->isBot() ? 'bot' : ($game->isTournament() ? 'trophy' : 'users')" :size="18" /></span>
                                <div>
                                    <h3>{{ $opponent ?: 'Ожидаем соперника' }}</h3>
                                    <div class="meta-row">
                                        <x-status-badge :status="$game->status" :label="$game->status->label()" />
                                        <span>{{ $game->code }}</span>
                                        <span class="dot-sep"></span>
                                        <span>{{ $game->type->label() }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="game-row-result">
                                <strong>{{ $game->resultLabelFor($user) }}</strong>
                                <span>{{ $game->reasonLabel() ?? 'Идёт партия' }}</span>
                            </div>
                        </a>
                    @endforeach
                </div>
                {{ $games->links() }}
            @endif
        </div>

        <aside class="tournament-side">
            <div class="panel panel-pad">
                <div class="panel-head">
                    <div>
                        <h2>Аккаунт</h2>
                        <p>Данные из Яндекс ID</p>
                    </div>
                </div>
                <div class="meta-row" style="flex-direction: column; align-items: flex-start; gap: 8px;">
                    <span>Имя: <strong>{{ $user->name }}</strong></span>
                    @if ($user->email) <span>Почта: {{ $user->email }}</span> @endif
                    <span>Последний вход: {{ $lastLogin ?? '—' }}</span>
                </div>
                <div class="divider"></div>
                <p class="small muted">Имя и аватар обновляются при каждом входе через Яндекс. Пароль не хранится.</p>
            </div>

            <div class="panel panel-pad">
                <div class="panel-head">
                    <div>
                        <h2>Турниры</h2>
                        <p>Ваши записи</p>
                    </div>
                </div>
                @if ($tournaments->isEmpty())
                    <p class="small muted">Вы пока не участвовали в турнирах.</p>
                    <a class="btn btn-outline btn-sm" style="margin-top: 14px;" href="{{ route('tournaments.index') }}">Смотреть турниры</a>
                @else
                    <div class="participants-list" style="max-height: none;">
                        @foreach ($tournaments as $entry)
                            <a class="participant-row" href="{{ route('tournaments.show', $entry->tournament) }}" style="justify-content: space-between;">
                                <span>{{ $entry->tournament->name }}</span>
                                <span class="bye-tag">{{ $entry->tournament->status->label() }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </aside>
    </div>
</section>
@endsection
