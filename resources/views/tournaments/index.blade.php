@extends('layouts.app')

@section('title', 'Турниры — Гамбит')
@section('description', 'Швейцарские шахматные турниры клуба «Гамбит» до 120 участников. Автоматическая жеребьёвка и турнирная таблица.')

@section('content')
<section class="page-hero">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('home') }}">Гамбит</a>
            <span>Турниры</span>
        </nav>
        <div class="page-hero-row">
            <div>
                <span class="eyebrow">Клубные встречи</span>
                <h1>Турниры</h1>
                <p class="lead">Швейцарская система, автоматические пары и таблица. Участвовать могут только игроки, вошедшие через Яндекс ID.</p>
            </div>
            @if (auth()->user()->isAdmin())
                <a class="btn btn-primary" href="{{ route('admin.tournaments.create') }}">
                    <x-icon name="plus" :size="17" /> Создать турнир
                </a>
            @endif
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="shell">
        <nav class="admin-tabs" aria-label="Фильтр турниров">
            <a class="{{ ! in_array($status, ['registration', 'running', 'finished'], true) ? 'is-active' : '' }}" href="{{ route('tournaments.index') }}" @if (! in_array($status, ['registration', 'running', 'finished'], true)) aria-current="page" @endif>Все</a>
            <a class="{{ $status === 'running' ? 'is-active' : '' }}" href="{{ route('tournaments.index', ['status' => 'running']) }}" @if ($status === 'running') aria-current="page" @endif>Идут сейчас</a>
            <a class="{{ $status === 'registration' ? 'is-active' : '' }}" href="{{ route('tournaments.index', ['status' => 'registration']) }}" @if ($status === 'registration') aria-current="page" @endif>Открыта запись</a>
            <a class="{{ $status === 'finished' ? 'is-active' : '' }}" href="{{ route('tournaments.index', ['status' => 'finished']) }}" @if ($status === 'finished') aria-current="page" @endif>Завершённые</a>
        </nav>

        @if ($tournaments->isEmpty())
            <div class="empty-state">
                <span class="empty-icon"><x-icon name="trophy" :size="28" /></span>
                <h2>Здесь пока тихо</h2>
                <p>Турниры создаёт администратор клуба. Загляните позже или начните тренировочную партию с ботом.</p>
                <a class="btn btn-outline" href="{{ route('games.bot.create') }}">Играть с ботом</a>
            </div>
        @else
            <div class="tournament-grid">
                @foreach ($tournaments as $tournament)
                    @include('tournaments._card', ['tournament' => $tournament])
                @endforeach
            </div>
            {{ $tournaments->links() }}
        @endif
    </div>
</section>
@endsection
