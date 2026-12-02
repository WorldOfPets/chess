@extends('layouts.app')

@section('title', 'Присоединиться по коду — Гамбит')
@section('description', 'Введите восьмизначный код партии и подключитесь к шахматному столу.')

@section('content')
<section class="section-sm">
    <div class="shell split" style="align-items: center; min-height: 62vh;">
        <form class="form-card" method="POST" action="{{ route('join.store') }}">
            @csrf
            <span class="eyebrow">Уже есть приглашение?</span>
            <h1 style="margin-top: 12px; font-size: clamp(2.3rem, 4vw, 3.2rem);">Введите код</h1>
            <p class="muted small" style="margin-top: 8px;">Восемь символов из письма, сообщения или QR-кода. Регистрация не нужна.</p>

            <div class="field" style="margin-top: 24px;">
                <label for="code">Код партии</label>
                <input
                    class="input is-code"
                    type="text"
                    id="code"
                    name="code"
                    maxlength="9"
                    value="{{ old('code', $code) }}"
                    placeholder="ABCD EFGH"
                    autocomplete="off"
                    autocapitalize="characters"
                    spellcheck="false"
                    inputmode="text"
                    required
                    autofocus
                >
                @error('code') <span class="error-text">{{ $message }}</span> @enderror
            </div>

            @guest
                <div class="field" style="margin-top: 16px;">
                    <label for="player_name">Как вас зовут</label>
                    <input class="input" type="text" id="player_name" name="player_name" maxlength="40" value="{{ old('player_name') }}" placeholder="Гость" autocomplete="nickname">
                </div>
            @endguest

            <div class="form-actions">
                <button class="btn btn-primary btn-lg btn-block" type="submit">
                    <x-icon name="arrow-right" :size="18" /> Подключиться
                </button>
            </div>
            <p class="form-note">Если партия уже началась, вы сможете наблюдать за ней. Для турнирных партий нужен вход через Яндекс.</p>
        </form>

        <aside>
            <div class="panel panel-pad" style="position: relative; overflow: hidden;">
                <span class="tournament-glyph" style="position: absolute; right: 24px; top: 18px; font-size: 120px; opacity: .45;" aria-hidden="true">♞</span>
                <span class="eyebrow">Тихий клуб</span>
                <h2 class="display" style="font-size: clamp(2rem, 3.6vw, 3rem); margin-top: 12px;">Один код<br><em>до доски.</em></h2>
                <p class="muted small" style="margin-top: 14px; max-width: 34ch;">
                    Код из восьми символов — это адрес вашего стола. Введите его здесь или откройте ссылку из QR.
                </p>
                <div class="divider"></div>
                <div class="meta-row" style="font-size: 12px;">
                    <x-icon name="qr" :size="16" /> QR-код на странице партии
                </div>
                <div class="meta-row" style="font-size: 12px; margin-top: 9px;">
                    <x-icon name="clock" :size="16" /> Часы идут на сервере
                </div>
                <div class="meta-row" style="font-size: 12px; margin-top: 9px;">
                    <x-icon name="shield" :size="16" /> Ходы проверяет сервер
                </div>
            </div>
        </aside>
    </div>
</section>
@endsection
