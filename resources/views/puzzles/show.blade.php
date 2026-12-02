@extends('layouts.app')

@section('title', $puzzle['title'].' — задачки — Гамбит')
@section('description', 'Шахматная задача: '.$puzzle['title'].'. Найдите лучший ход.')

@section('content')
<section class="puzzle-page" data-puzzle-app>
    <div class="shell">
        <div class="puzzle-topline">
            <nav class="breadcrumbs" aria-label="Хлебные крошки">
                <a href="{{ route('home') }}">Гамбит</a>
                <a href="{{ route('puzzles.index') }}">Задачки</a>
                <span>{{ $puzzle['category_label'] }}</span>
            </nav>
            <a class="text-link" href="{{ route('puzzles.index') }}"><x-icon name="arrow-left" :size="14" /> Все задачи</a>
        </div>

        <div class="puzzle-layout">
            <div class="puzzle-board-column">
                <div class="puzzle-coach" data-puzzle-coach hidden>
                    <span class="puzzle-coach-mark"><x-icon name="spark" :size="16" /></span>
                    <span data-puzzle-coach-text></span>
                </div>

                <div class="board-area puzzle-board-area">
                    <div class="puzzle-board-shell" data-puzzle-board>
                        <x-chess.board :fen="$puzzle['fen']" :orientation="$puzzle['side']" :interactive="true" />
                    </div>
                </div>

                <div class="puzzle-board-actions">
                    <button class="btn btn-ghost btn-sm" type="button" data-puzzle-hint-button>
                        <x-icon name="info" :size="15" /> Подсказка
                    </button>
                    <span class="puzzle-board-status" data-puzzle-board-status>{{ $puzzle['side'] === 'w' ? 'Ход белых' : 'Ход чёрных' }}</span>
                </div>
            </div>

            <aside class="puzzle-side">
                <div class="puzzle-side-head">
                    <div>
                        <span class="eyebrow">{{ $puzzle['category_label'] }}</span>
                        <h1>{{ $puzzle['title'] }}</h1>
                    </div>
                </div>

                <div class="puzzle-side-meta">
                    <span>{{ $puzzle['difficulty'] }}</span>
                    <span>{{ $puzzle['rating'] }}</span>
                    @if ($solved)
                        <span class="puzzle-solved-badge"><x-icon name="check" :size="13" /> Решено</span>
                    @endif
                </div>

                <div class="puzzle-card">
                    <span class="puzzle-kicker">Задание</span>
                    <h2>Найдите лучший ход</h2>
                    <p>Один ход решает. Сначала проверьте взятия, шахи и угрозы.</p>

                    <div class="puzzle-hint" data-puzzle-hint hidden>
                        <strong>Подсказка</strong>
                        <span>{{ $puzzle['hint'] }}</span>
                    </div>

                    <div class="puzzle-feedback" data-puzzle-feedback hidden role="status" aria-live="polite"></div>

                    <div class="puzzle-solution" data-puzzle-solution hidden>
                        <strong>Продолжение</strong>
                        <div class="puzzle-solution-line" data-puzzle-solution-text></div>
                        <div class="puzzle-line-actions">
                            <button class="btn btn-ghost btn-sm" type="button" data-puzzle-line-play hidden>
                                <x-icon name="play" :size="15" /> Показать на доске
                            </button>
                            <span class="puzzle-line-status" data-puzzle-line-status aria-live="polite"></span>
                        </div>
                    </div>

                    <div class="puzzle-actions">
                        <button class="btn btn-outline btn-sm" type="button" data-puzzle-reveal>
                            <x-icon name="info" :size="15" /> Показать ответ
                        </button>
                        @if ($next)
                            <a class="btn btn-primary btn-sm" href="{{ route('puzzles.show', $next['id']) }}" data-puzzle-next>
                                Следующая <x-icon name="arrow-right" :size="15" />
                            </a>
                        @endif
                    </div>
                </div>

                <div class="puzzle-foot">
                    <a class="text-link" href="{{ $puzzle['source'] }}" target="_blank" rel="noopener">Источник: Lichess <x-icon name="external" :size="13" /></a>
                    <span class="puzzle-foot-note">Позиция проверена локально</span>
                </div>
            </aside>
        </div>

        <script type="application/json" data-puzzle-state nonce="{{ request()->attributes->get('csp_nonce') }}">@json($state)</script>
    </div>
</section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/puzzle.js') }}?v={{ filemtime(public_path('assets/js/puzzle.js')) }}" defer></script>
@endpush
