@extends('layouts.app')

@section('title', 'Страница не найдена — Гамбит')

@section('content')
<section class="shell">
    <div class="error-page">
        <span class="error-code">404</span>
        <span class="eyebrow">Партия не найдена</span>
        <h1>Клетка пуста</h1>
        <p>Ссылка устарела или код введён с ошибкой. Проверьте адрес или вернитесь к началу.</p>
        <div class="hero-actions" style="justify-content:center;">
            <a class="btn btn-primary" href="{{ route('home') }}">На главную</a>
            <a class="btn btn-outline" href="{{ route('join.show') }}">Ввести код</a>
        </div>
    </div>
</section>
@endsection
