@extends('layouts.app')

@section('title', 'Доступ запрещён — Гамбит')

@section('content')
<section class="shell">
    <div class="error-page">
        <span class="error-code">403</span>
        <span class="eyebrow">Ход невозможен</span>
        <h1>Эта клетка закрыта</h1>
        <p>У вас нет доступа к этой странице. Вернитесь к доске или войдите под другим аккаунтом.</p>
        <div class="hero-actions" style="justify-content:center;">
            <a class="btn btn-primary" href="{{ route('home') }}">На главную</a>
            <a class="btn btn-outline" href="{{ route('games.bot.create') }}">Играть</a>
        </div>
    </div>
</section>
@endsection
