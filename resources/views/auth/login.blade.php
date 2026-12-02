@extends('layouts.app')

@section('title', 'Вход через Яндекс — Гамбит')
@section('description', 'Войдите в шахматный клуб «Гамбит» через Яндекс ID, чтобы участвовать в турнирах и сохранять партии.')

@section('content')
<section class="shell">
    <div class="auth-page">
        <aside class="auth-aside">
            <div>
                <span class="eyebrow">Клубный доступ</span>
                <p class="auth-quote" style="margin-top: 22px;">Шахматы — это <span>разговор</span> без слов.</p>
            </div>
            <div class="auth-aside-foot">
                <span>Гамбит · 2026</span>
                <span>♞</span>
            </div>
        </aside>

        <div class="auth-card">
            <span class="eyebrow">Один аккаунт</span>
            <h1>Вход в клуб</h1>
            <p>Авторизация проходит только через Яндекс ID. Пароли не хранятся — мы получаем имя, аватар и почту из вашего профиля.</p>

            @if ($oauthConfigured)
                <a class="btn btn-yandex btn-block" href="{{ route('auth.yandex.redirect') }}">
                    <span class="ya-mark" aria-hidden="true">Я</span> Войти через Яндекс
                </a>
            @else
                <div class="notice" style="margin-top: 24px;">
                    <x-icon name="info" :size="17" />
                    <span><strong>Вход временно недоступен.</strong> Владельцу сайта нужно указать YANDEX_CLIENT_ID, YANDEX_CLIENT_SECRET и YANDEX_REDIRECT_URI в настройках окружения.</span>
                </div>
            @endif

            <ul class="auth-benefits">
                <li><x-icon name="trophy" :size="16" /> Участие в турнирах до 120 человек и автоматическая таблица.</li>
                <li><x-icon name="board" :size="16" /> История партий сохраняется между устройствами.</li>
                <li><x-icon name="shield" :size="16" /> Ваши ходы привязаны к аккаунту, а не к открытой вкладке.</li>
            </ul>

            <p class="auth-note">
                Играйте честно и уважайте соперника. С ботом и с другом по коду можно играть и без входа.
                Вход нужен для турниров и «Моих партий».
            </p>
        </div>
    </div>
</section>
@endsection
