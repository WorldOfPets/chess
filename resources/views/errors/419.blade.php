@extends('layouts.app')

@section('title', 'Сессия истекла — Гамбит')

@section('content')
<section class="shell">
    <div class="error-page">
        <span class="error-code">419</span>
        <span class="eyebrow">Время вышло</span>
        <h1>Страница устарела</h1>
        <p>Форма была открыта слишком долго. Обновите страницу и попробуйте снова — часы партии не пострадали.</p>
        <div class="hero-actions" style="justify-content:center;">
            <a class="btn btn-primary" href="{{ url()->current() }}">Обновить</a>
            <a class="btn btn-outline" href="{{ route('home') }}">На главную</a>
        </div>
    </div>
</section>
@endsection
