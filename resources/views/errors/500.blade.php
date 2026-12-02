@extends('layouts.app')

@section('title', 'Ошибка сервера — Гамбит')

@section('content')
<section class="shell">
    <div class="error-page">
        <span class="error-code">500</span>
        <span class="eyebrow">Неожиданный ход</span>
        <h1>Что-то пошло не так</h1>
        <p>На сервере произошла ошибка. Мы уже записали её в журнал. Попробуйте обновить страницу.</p>
        <div class="hero-actions" style="justify-content:center;">
            <a class="btn btn-primary" href="{{ url()->current() }}">Обновить</a>
            <a class="btn btn-outline" href="{{ route('home') }}">На главную</a>
        </div>
    </div>
</section>
@endsection
