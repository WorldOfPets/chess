@extends('layouts.app')

@section('title', $lesson['title'].' — уроки — Гамбит')
@section('description', $lesson['summary'])

@section('content')
<section class="lesson-page" data-lesson-app>
    <div class="shell">
        <div class="lesson-topline">
            <nav class="breadcrumbs" aria-label="Хлебные крошки">
                <a href="{{ route('home') }}">Гамбит</a>
                <a href="{{ route('lessons.index') }}">Уроки</a>
                <span>{{ $track['title'] }}</span>
            </nav>
            <a class="text-link" href="{{ route('lessons.index') }}"><x-icon name="arrow-left" :size="14" /> Все уроки</a>
        </div>

        <div class="lesson-layout">
            <div class="lesson-board-column">
                <div class="lesson-coach" data-lesson-coach hidden>
                    <span class="lesson-coach-mark"><x-icon name="spark" :size="16" /></span>
                    <span data-lesson-coach-text></span>
                </div>

                <div class="board-area lesson-board-area">
                    <div class="board-stage lesson-board-stage" data-lesson-board data-orientation="w">
                        <div class="board" role="group" aria-label="Шахматная доска урока"></div>
                        <div class="board-arrows" data-lesson-arrows hidden aria-hidden="true"></div>
                    </div>
                </div>

                <div class="lesson-board-actions">
                    <button class="btn btn-ghost btn-sm" type="button" data-lesson-flip>
                        <x-icon name="refresh" :size="15" /> Перевернуть
                    </button>
                    <button class="btn btn-ghost btn-sm" type="button" data-lesson-reset>
                        <x-icon name="refresh" :size="15" /> Сбросить шаг
                    </button>
                    <span class="lesson-board-status" data-lesson-board-status></span>
                </div>
            </div>

            <aside class="lesson-side">
                <div class="lesson-side-head">
                    <div>
                        <span class="eyebrow">{{ $track['title'] }}</span>
                        <h1>{{ $lesson['title'] }}</h1>
                    </div>
                    <span class="lesson-step-counter" data-lesson-counter>1 / {{ count($lesson['steps']) }}</span>
                </div>
                <div class="lesson-progress"><i data-lesson-progress style="width: 0%"></i></div>

                <div class="lesson-card">
                    <span class="lesson-kicker" data-lesson-kicker></span>
                    <h2 data-lesson-title></h2>
                    <p data-lesson-text></p>

                    <div class="lesson-benefit">
                        <strong>Зачем это нужно</strong>
                        <span data-lesson-benefit></span>
                    </div>

                    <div class="lesson-demo-controls" data-lesson-demo-bar hidden>
                        <button class="btn btn-primary btn-sm" type="button" data-lesson-demo-play>
                            <x-icon name="play" :size="15" /> Показать продолжение
                        </button>
                        <span data-lesson-demo-status></span>
                    </div>

                    <div class="lesson-hint" data-lesson-hint hidden>
                        <strong>Подсказка</strong>
                        <span data-lesson-hint-text></span>
                    </div>

                    <div class="lesson-feedback" data-lesson-feedback hidden role="status" aria-live="polite"></div>

                    <div class="lesson-actions">
                        <button class="btn btn-outline btn-sm" type="button" data-lesson-hint-button>
                            <x-icon name="info" :size="15" /> Подсказка
                        </button>
                        <button class="btn btn-primary btn-sm" type="button" data-lesson-next hidden>
                            Далее <x-icon name="arrow-right" :size="15" />
                        </button>
                    </div>
                </div>

                <div class="lesson-steps" data-lesson-steps aria-label="Шаги урока"></div>

                <div class="lesson-nav">
                    @if (! empty($lessonState['previous']))
                        <a class="lesson-nav-link" href="{{ $lessonState['previous']['url'] }}">
                            <span>← Предыдущий</span>
                            <strong>{{ $lessonState['previous']['title'] }}</strong>
                        </a>
                    @endif
                    @if (! empty($lessonState['next']))
                        <a class="lesson-nav-link is-next" href="{{ $lessonState['next']['url'] }}">
                            <span>Следующий →</span>
                            <strong>{{ $lessonState['next']['title'] }}</strong>
                        </a>
                    @endif
                </div>
            </aside>
        </div>
    </div>

    <script type="application/json" data-lesson-state nonce="{{ request()->attributes->get('csp_nonce') }}">@json($lessonState)</script>
</section>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/lesson.js') }}?v={{ filemtime(public_path('assets/js/lesson.js')) }}" defer></script>
@endpush
