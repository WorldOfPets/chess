@extends('layouts.app')

@section('title', 'Партия с другом по коду — Гамбит')
@section('description', 'Создайте шахматный стол и пригласите друга восьмизначным кодом или QR-кодом. Вход не обязателен.')

@section('content')
<section class="page-hero">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('home') }}">Гамбит</a>
            <span>Игра по коду</span>
        </nav>
        <div class="page-hero-row">
            <div>
                <span class="eyebrow">Пригласите за доску</span>
                <h1>Партия с другом</h1>
                <p class="lead">Создайте стол, отправьте короткий код или QR. Соперник подключится с телефона — без регистрации.</p>
            </div>
            <a class="btn btn-outline" href="{{ route('join.show') }}">
                <x-icon name="link" :size="17" /> У меня есть код
            </a>
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="shell split" style="align-items: start;">
        <form class="form-card" method="POST" action="{{ route('games.online.store') }}">
            @csrf

            @guest
                <div class="field" style="margin-bottom: 24px;">
                    <label for="player_name">Как вас зовут</label>
                    <input class="input" type="text" id="player_name" name="player_name" maxlength="40" value="{{ old('player_name') }}" placeholder="Гость" autocomplete="nickname">
                    <span class="hint">Соперник увидит это имя за доской.</span>
                    @error('player_name') <span class="error-text">{{ $message }}</span> @enderror
                </div>
            @else
                <div class="notice" style="margin-bottom: 24px;">
                    <x-icon name="user" :size="17" />
                    <span>Вы создаёте стол как <strong>{{ auth()->user()->name }}</strong>.</span>
                </div>
            @endguest

            <div class="field">
                <span class="field-label" id="side-label">Ваша сторона</span>
                <div class="segmented" role="radiogroup" aria-labelledby="side-label">
                    <label>
                        <input type="radio" name="side" value="w" {{ old('side') === 'w' ? 'checked' : '' }}>
                        <span><i class="piece-dot"></i> Белые</span>
                    </label>
                    <label>
                        <input type="radio" name="side" value="b" {{ old('side') === 'b' ? 'checked' : '' }}>
                        <span><i class="piece-dot black"></i> Чёрные</span>
                    </label>
                    <label>
                        <input type="radio" name="side" value="random" {{ in_array(old('side'), [null, '', 'random'], true) ? 'checked' : '' }}>
                        <span><i class="piece-dot random"></i> Случайно</span>
                    </label>
                </div>
                @error('side') <span class="error-text">{{ $message }}</span> @enderror
            </div>

            <div class="divider"></div>

            <div class="field">
                <span class="field-label">Контроль времени</span>
                <div class="time-presets" data-presets role="group" aria-label="Быстрый выбор контроля времени">
                    @foreach ($presets as $preset)
                        <button
                            type="button"
                            class="time-preset"
                            data-minutes="{{ $preset['minutes'] }}"
                            data-increment="{{ $preset['increment'] }}"
                        >{{ $preset['hint'] }}</button>
                    @endforeach
                </div>
            </div>

            <div class="number-row" style="margin-top: 12px;">
                <div class="field">
                    <label for="initial_minutes">Минуты на партию</label>
                    <input class="input" type="number" id="initial_minutes" name="initial_minutes" min="1" max="90" step="1" value="{{ old('initial_minutes', 5) }}" inputmode="numeric" required>
                    @error('initial_minutes') <span class="error-text">{{ $message }}</span> @enderror
                </div>
                <div class="field">
                    <label for="increment">Добавка, секунды</label>
                    <input class="input" type="number" id="increment" name="increment" min="0" max="60" step="1" value="{{ old('increment', 0) }}" inputmode="numeric" required>
                    @error('increment') <span class="error-text">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="form-actions">
                <button class="btn btn-primary btn-lg" type="submit">
                    <x-icon name="qr" :size="18" /> Создать стол
                </button>
                <span class="muted small">Код и QR появятся сразу</span>
            </div>
        </form>

        <aside>
            <div class="panel panel-pad">
                <span class="eyebrow">Один код — один стол</span>
                <h2 class="display" style="font-size: clamp(2rem, 3.4vw, 2.8rem); margin-top: 12px;">Позовите<br><em>соперника.</em></h2>
                <p class="muted small" style="margin-top: 14px;">
                    После создания мы покажем восьмизначный код и QR. Отправьте ссылку в мессенджере —
                    соперник откроет доску и сразу сможет ходить.
                </p>
                <div class="divider"></div>
                <div class="step" style="padding: 0 0 16px; border-bottom: 1px solid var(--line); grid-template-columns: 44px 1fr;">
                    <span class="step-no">01</span>
                    <div><h3>Создайте стол</h3><p>Выберите цвет, время и добавку.</p></div>
                </div>
                <div class="step" style="padding: 16px 0; border-bottom: 1px solid var(--line); grid-template-columns: 44px 1fr;">
                    <span class="step-no">02</span>
                    <div><h3>Отправьте код</h3><p>Короткий код, ссылка или QR-код.</p></div>
                </div>
                <div class="step" style="padding: 16px 0 0; border-bottom: 0; grid-template-columns: 44px 1fr;">
                    <span class="step-no">03</span>
                    <div><h3>Играйте</h3><p>Часы запустятся, как только соперник подключится.</p></div>
                </div>
                <div class="notice" style="margin-top: 20px;">
                    <x-icon name="shield" :size="16" />
                    <span>Код — это приглашение. Не публикуйте его в открытых чатах, если хотите играть только с другом.</span>
                </div>
            </div>
        </aside>
    </div>
</section>
@endsection
