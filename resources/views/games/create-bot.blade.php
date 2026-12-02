@extends('layouts.app')

@section('title', 'Игра против бота — Гамбит')
@section('description', 'Выберите уровень бота, цвет и контроль времени. Пять уровней силы, без регистрации.')

@section('content')
<section class="page-hero">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('home') }}">Гамбит</a>
            <span>Против бота</span>
        </nav>
        <div class="page-hero-row">
            <div>
                <span class="eyebrow">Тренировочная партия</span>
                <h1>Сыграйте с ботом</h1>
                <p class="lead">Пять уровней — от случайных ходов до глубокого поиска. Настройте стол и начинайте.</p>
            </div>
            <span class="status-badge is-live">Доступно без входа</span>
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="shell split" style="align-items: start;">
        <form class="form-card" method="POST" action="{{ route('games.bot.store') }}" data-game-form>
            @csrf

            @guest
                <div class="field" style="margin-bottom: 24px;">
                    <label for="player_name">Как вас зовут</label>
                    <input class="input" type="text" id="player_name" name="player_name" maxlength="40" value="{{ old('player_name') }}" placeholder="Гость" autocomplete="nickname">
                    <span class="hint">Имя увидит только соперник в этой партии. Можно оставить пустым.</span>
                    @error('player_name') <span class="error-text">{{ $message }}</span> @enderror
                </div>
            @else
                <div class="notice" style="margin-bottom: 24px;">
                    <x-icon name="user" :size="17" />
                    <span>Вы играете как <strong>{{ auth()->user()->name }}</strong>. Партия сохранится в «Моих партиях».</span>
                </div>
            @endguest

            <fieldset style="border: 0; padding: 0; margin: 0;">
                <legend class="field-label" style="margin-bottom: 12px;">Уровень бота</legend>
                <h2 class="sr-only">Уровень бота</h2>
                <div class="level-grid">
                    @foreach ($botLevels as $level => $bot)
                        <label class="level-choice">
                            <input type="radio" name="level" value="{{ $level }}" {{ (int) old('level', 2) === $level ? 'checked' : '' }} required>
                            <span class="level-no">{{ str_pad((string) $level, 2, '0', STR_PAD_LEFT) }}</span>
                            <div>
                                <h3>{{ $bot['title'] }}</h3>
                                <p>{{ $bot['name'] }}</p>
                                <span class="level-elo">{{ $bot['elo'] }}</span>
                            </div>
                            <div class="level-bars" aria-hidden="true" style="margin-top: auto;">
                                @for ($i = 1; $i <= 5; $i++)
                                    <i class="{{ $i <= $level ? 'is-on' : '' }}"></i>
                                @endfor
                            </div>
                        </label>
                    @endforeach
                </div>
                @error('level') <span class="error-text" style="display: block; margin-top: 8px;">{{ $message }}</span> @enderror
            </fieldset>

            <div class="divider"></div>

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
                <span class="hint">Белые всегда ходят первыми. Если выберете чёрных, первый ход сделает бот.</span>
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
                    <x-icon name="play" :size="18" /> Начать партию
                </button>
                <span class="muted small">Вход не требуется</span>
            </div>
        </form>

        <aside>
            <div class="panel panel-pad">
                <span class="eyebrow">Как играет движок</span>
                <h2 class="display" style="font-size: clamp(2rem, 3.4vw, 2.8rem); margin-top: 12px;">Честная игра<br><em>на сервере.</em></h2>
                <p class="muted small" style="margin-top: 14px;">
                    Ходы бота считает PHP-движок с альфа-бета-поиском. Каждый ход проверяется библиотекой правил,
                    поэтому партия работает в любом браузере и не зависит от мощности телефона.
                </p>
                <div class="divider"></div>
                <div style="display: grid; gap: 14px;">
                    @foreach ($botLevels as $level => $bot)
                        <div style="display: flex; align-items: flex-start; gap: 12px;">
                            <span class="step-no" style="width: 34px; height: 34px; font-size: 15px; flex: none;">{{ $level }}</span>
                            <div>
                                <strong style="font-size: 13px;">{{ $bot['title'] }} <span class="muted">· {{ $bot['elo'] }}</span></strong>
                                <p class="small muted" style="margin-top: 2px; font-size: 11px;">{{ $bot['description'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="notice" style="margin-top: 20px;">
                    <x-icon name="clock" :size="16" />
                    <span>Бот думает до {{ (int) ceil(config('chess.bots.5.time_ms') / 1000) }} секунд на максимуме. Его время тоже идёт.</span>
                </div>
            </div>
        </aside>
    </div>
</section>
@endsection
