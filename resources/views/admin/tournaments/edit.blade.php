@extends('layouts.app')

@section('title', 'Настройки турнира — админ-панель — Гамбит')

@section('content')
<section class="admin-page">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('admin.dashboard') }}">Админ</a>
            <a href="{{ route('admin.tournaments.index') }}">Турниры</a>
            <a href="{{ route('admin.tournaments.show', $tournament) }}">{{ $tournament->name }}</a>
            <span>Настройки</span>
        </nav>
        <div class="page-hero-row" style="margin-bottom: 22px;">
            <div>
                <span class="eyebrow">До старта</span>
                <h1 style="font-size: clamp(2rem, 4vw, 2.9rem);">Настройки турнира</h1>
                <p class="lead">{{ $tournament->name }}</p>
            </div>
        </div>

        @include('admin._tabs')

        @if (! $tournament->isRegistration() && ! $tournament->isDraft())
            <div class="notice">
                <x-icon name="info" :size="17" />
                <span>Турнир уже стартовал. Настройки менять нельзя — состав, время и туры зафиксированы.</span>
            </div>
            <a class="btn btn-outline" style="margin-top: 16px;" href="{{ route('admin.tournaments.show', $tournament) }}">Вернуться к турниру</a>
        @else
            @include('admin.tournaments._form', [
                'action' => route('admin.tournaments.update', $tournament),
                'method' => 'PUT',
                'submitLabel' => 'Сохранить изменения',
            ])
        @endif
    </div>
</section>
@endsection
