@php
    $isDashboard = request()->routeIs('admin.dashboard');
    $isTournaments = request()->routeIs('admin.tournaments.index') || request()->routeIs('admin.tournaments.show') || request()->routeIs('admin.tournaments.edit');
    $isCreate = request()->routeIs('admin.tournaments.create');
@endphp

<nav class="admin-tabs" aria-label="Админ-навигация">
    <a class="{{ $isDashboard ? 'is-active' : '' }}" href="{{ route('admin.dashboard') }}" @if ($isDashboard) aria-current="page" @endif>Обзор</a>
    <a class="{{ $isTournaments ? 'is-active' : '' }}" href="{{ route('admin.tournaments.index') }}" @if ($isTournaments) aria-current="page" @endif>Турниры</a>
    <a class="{{ $isCreate ? 'is-active' : '' }}" href="{{ route('admin.tournaments.create') }}" @if ($isCreate) aria-current="page" @endif>Создать</a>
    <a href="{{ route('home') }}">На сайт</a>
</nav>
