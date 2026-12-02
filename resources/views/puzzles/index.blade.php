@extends('layouts.app')

@section('title', 'Задачки — Гамбит')
@section('description', 'Шахматные задачи на один лучший ход: дебют, миттельшпиль, тактика, защита, мат и эндшпиль.')

@section('content')
<section class="page-hero">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('home') }}">Гамбит</a>
            <span>Задачки</span>
        </nav>
        <div class="page-hero-row">
            <div>
                <span class="eyebrow">Тренировка</span>
                <h1>Задачки</h1>
                <p class="lead">Один ход решает. Позиции собраны по темам — от дебюта до эндшпиля.</p>
            </div>
            <div class="puzzle-hero-actions">
                <div class="lessons-hero-stats">
                    <strong>{{ number_format($total, 0, ',', ' ') }}</strong>
                    <span>задач</span>
                    <strong>{{ number_format($solvedCount, 0, ',', ' ') }}</strong>
                    <span>решено</span>
                </div>
                @if ($random)
                    <a class="btn btn-outline" href="{{ route('puzzles.show', $random['id']) }}">Случайная</a>
                @endif
            </div>
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="shell">
        <nav class="admin-tabs puzzle-tabs" aria-label="Темы задач">
            <a class="{{ $category === '' ? 'is-active' : '' }}" href="{{ route('puzzles.index') }}" @if ($category === '') aria-current="page" @endif>Все <span>{{ number_format($total, 0, ',', ' ') }}</span></a>
            @foreach ($categories as $key => $item)
                <a class="{{ $category === $key ? 'is-active' : '' }}" href="{{ route('puzzles.index', ['theme' => $key]) }}" @if ($category === $key) aria-current="page" @endif>
                    {{ $item['label'] }} <span>{{ number_format($item['count'], 0, ',', ' ') }}</span>
                </a>
            @endforeach
        </nav>

        @if ($puzzles->isEmpty())
            <div class="empty-state">
                <span class="empty-icon"><x-icon name="spark" :size="26" /></span>
                <h2>Задач пока нет</h2>
                <p>Банк собирается командой <span class="mono">puzzles:build</span>.</p>
            </div>
        @else
            <div class="puzzle-list">
                @foreach ($puzzles as $item)
                    @php $isSolved = in_array($item['id'], $solved, true); @endphp
                    <a class="puzzle-row {{ $isSolved ? 'is-solved' : '' }}" href="{{ route('puzzles.show', $item['id']) }}">
                        <span class="puzzle-row-no">{{ number_format(($puzzles->firstItem() ?? 1) + $loop->index, 0, ',', ' ') }}</span>
                        <span class="puzzle-row-main">
                            <strong>{{ $item['title'] }}</strong>
                            <small>{{ $item['category_label'] }} · {{ $item['difficulty'] }} · {{ $item['rating'] }}</small>
                        </span>
                        <span class="puzzle-row-status">
                            @if ($isSolved)
                                <x-icon name="check" :size="15" />
                            @else
                                <x-icon name="arrow-right" :size="15" />
                            @endif
                        </span>
                    </a>
                @endforeach
            </div>

            {{ $puzzles->links() }}

            <p class="puzzle-source">
                Позиции: <a href="https://lichess.org/training" target="_blank" rel="noopener">Lichess</a>, CC0.
                Банк собран и проверен локально.
            </p>
        @endif
    </div>
</section>
@endsection
