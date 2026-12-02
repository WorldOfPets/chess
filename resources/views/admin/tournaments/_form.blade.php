@php
    $action = $action ?? route('admin.tournaments.store');
    $method = $method ?? 'POST';
    $startValue = old('starts_at', $tournament->starts_at?->format('Y-m-d\TH:i'));
    $formatValue = old('format', $tournament->format?->value ?? 'swiss');
    $fillBots = old('fill_with_bots', $tournament->fill_with_bots ?? true);
    $thirdPlace = old('third_place', $tournament->third_place ?? true);
@endphp

<form class="form-card" method="POST" action="{{ $action }}" data-tournament-form>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="form-grid">
        <div class="field span-2">
            <label for="name">Название турнира</label>
            <input class="input" type="text" id="name" name="name" maxlength="120" value="{{ old('name', $tournament->name) }}" required>
            @error('name') <span class="error-text">{{ $message }}</span> @enderror
        </div>

        <div class="field span-2">
            <label for="description">Описание</label>
            <textarea class="textarea" id="description" name="description" maxlength="2000" placeholder="Формат, регламент, призы — всё, что стоит знать участникам.">{{ old('description', $tournament->description) }}</textarea>
            @error('description') <span class="error-text">{{ $message }}</span> @enderror
        </div>

        <div class="field span-2">
            <label for="format">Формат турнира</label>
            <select class="select" id="format" name="format" data-tournament-format>
                <option value="swiss" @selected($formatValue === 'swiss')>Швейцарская система</option>
                <option value="knockout" @selected($formatValue === 'knockout')>Плей-офф — олимпийская система</option>
            </select>
            <span class="hint" data-format-hint>
                Швейцарка: все играют одинаковое число туров, пары формируются по очкам.
            </span>
            @error('format') <span class="error-text">{{ $message }}</span> @enderror
        </div>

        <div class="field">
            <label for="max_players" data-max-label>Участники / размер сетки</label>
            <input class="input" type="number" id="max_players" name="max_players" min="2" max="120" value="{{ old('max_players', $tournament->max_players ?? 120) }}" required data-tournament-max>
            <span class="hint" data-max-hint>Жёсткий предел платформы — 120 человек.</span>
            @error('max_players') <span class="error-text">{{ $message }}</span> @enderror
            <div class="time-presets" data-bracket-presets hidden>
                @foreach ([4, 8, 16, 32, 64] as $bracketSize)
                    <button type="button" class="time-preset" data-bracket-size="{{ $bracketSize }}">{{ $bracketSize }}</button>
                @endforeach
            </div>
        </div>

        <div class="field">
            <label for="rounds">Количество туров</label>
            <input class="input" type="number" id="rounds" name="rounds" min="3" max="11" value="{{ old('rounds', $tournament->rounds ?? 7) }}" required data-tournament-rounds>
            <span class="hint" data-rounds-hint>Обычно 7 туров для 60–120 игроков.</span>
            @error('rounds') <span class="error-text">{{ $message }}</span> @enderror
        </div>

        <div class="field span-2" data-knockout-options hidden>
            <div class="notice">
                <x-icon name="shield" :size="17" />
                <span>
                    <strong>Плей-офф.</strong> Для 32 участников — 5 туров + матч за 3-е место = 6 туров.
                    Свободные слоты сетки могут заполнить самые лёгкие боты (уровень 1).
                    Ничьи в плей-офф решаются по остатку времени, затем по материалу, затем жребием.
                </span>
            </div>

            <div class="form-grid" style="margin-top: 12px;">
                <label class="checkbox">
                    <input type="checkbox" name="fill_with_bots" value="1" @checked($fillBots)>
                    <span>Заполнить свободные места ботами (уровень 1)</span>
                </label>
                <label class="checkbox">
                    <input type="checkbox" name="third_place" value="1" @checked($thirdPlace) data-third-place>
                    <span>Провести матч за 3-е место</span>
                </label>
            </div>
        </div>

        <div class="field span-2">
            <label for="starts_at">Дата и время старта</label>
            <input class="input" type="datetime-local" id="starts_at" name="starts_at" value="{{ $startValue }}">
            <span class="hint">Старт запускается вручную кнопкой «Начать турнир». Дата нужна для расписания.</span>
            @error('starts_at') <span class="error-text">{{ $message }}</span> @enderror
        </div>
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
            <input class="input" type="number" id="initial_minutes" name="initial_minutes" min="1" max="90" value="{{ old('initial_minutes', intdiv($tournament->initial_seconds ?? 300, 60)) }}" required>
            @error('initial_minutes') <span class="error-text">{{ $message }}</span> @enderror
        </div>
        <div class="field">
            <label for="increment">Добавка, секунды</label>
            <input class="input" type="number" id="increment" name="increment" min="0" max="60" value="{{ old('increment', $tournament->increment_seconds ?? 0) }}" required>
            @error('increment') <span class="error-text">{{ $message }}</span> @enderror
        </div>
    </div>

    <div class="form-actions">
        <button class="btn btn-primary btn-lg" type="submit">{{ $submitLabel ?? 'Сохранить турнир' }}</button>
        <a class="btn btn-ghost" href="{{ route('admin.tournaments.index') }}">Отмена</a>
    </div>
</form>
