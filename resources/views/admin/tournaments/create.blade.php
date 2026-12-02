@extends('layouts.app')

@section('title', 'Новый турнир — админ-панель — Гамбит')

@section('content')
<section class="admin-page">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('admin.dashboard') }}">Админ</a>
            <a href="{{ route('admin.tournaments.index') }}">Турниры</a>
            <span>Новый турнир</span>
        </nav>
        <div class="page-hero-row" style="margin-bottom: 22px;">
            <div>
                <span class="eyebrow">Новое событие</span>
                <h1 style="font-size: clamp(2.2rem, 4vw, 3.2rem);">Создать турнир</h1>
                <p class="lead">После создания регистрация откроется сразу. Старт и жеребьёвка — отдельной кнопкой.</p>
            </div>
        </div>

        @include('admin._tabs')

        @include('admin.tournaments._form', [
            'action' => route('admin.tournaments.store'),
            'method' => 'POST',
            'submitLabel' => 'Создать и открыть регистрацию',
        ])
    </div>
</section>
@endsection
