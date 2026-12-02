@extends('layouts.app')

@section('title', 'Уроки шахмат — Гамбит')
@section('description', 'Интерактивные уроки шахмат: от первых ходов и правил до тактики, стратегии, дебютов и эндшпилей.')

@section('content')
<section class="page-hero lessons-hero">
    <div class="shell">
        <nav class="breadcrumbs" aria-label="Хлебные крошки">
            <a href="{{ route('home') }}">Гамбит</a>
            <span>Уроки</span>
        </nav>
        <div class="page-hero-row">
            <div>
                <span class="eyebrow">Обучение</span>
                <h1>Уроки шахмат</h1>
                <p class="lead">От первого хода пешкой до сложных стратегий. Каждый урок — короткая теория и ходы на доске с подсказками.</p>
            </div>
            <div class="lessons-hero-stats">
                <strong>{{ $totalLessons }}</strong>
                <span>уроков</span>
                @auth
                    <strong>{{ count(array_filter($progress, fn ($entry) => ! empty($entry['completed']))) }}</strong>
                    <span>пройдено</span>
                @endauth
            </div>
        </div>
    </div>
</section>

<section class="section-sm">
    <div class="shell">
        <div class="lessons-track-grid">
            @foreach ($tracks as $track)
                @php
                    $trackLessons = $track['lessons'];
                    $done = collect($trackLessons)->filter(fn ($lesson) => ! empty($progress[$lesson['slug']]['completed']))->count();
                    $percent = count($trackLessons) > 0 ? round($done / count($trackLessons) * 100) : 0;
                    $firstLesson = $trackLessons[0] ?? null;
                @endphp
                <article class="lesson-track">
                    <div class="lesson-track-head">
                        <span class="lesson-track-icon"><x-icon :name="$track['icon'] ?? 'board'" :size="22" /></span>
                        <div class="lesson-track-title">
                            <span class="eyebrow">Уровень {{ $track['level'] ?? 1 }}</span>
                            <h2>{{ $track['title'] }}</h2>
                            <p>{{ $track['summary'] }}</p>
                        </div>
                        <span class="lesson-track-count">{{ $done }}/{{ count($trackLessons) }}</span>
                    </div>
                    <div class="lesson-progress"><i style="width: {{ $percent }}%"></i></div>
                    <div class="lesson-track-list">
                        @foreach ($trackLessons as $index => $lesson)
                            @php $completed = ! empty($progress[$lesson['slug']]['completed']); @endphp
                            <a class="lesson-row {{ $completed ? 'is-done' : '' }}" href="{{ route('lessons.show', $lesson['slug']) }}">
                                <span class="lesson-row-no">{{ $index + 1 }}</span>
                                <span class="lesson-row-main">
                                    <strong>{{ $lesson['title'] }}</strong>
                                    <small>{{ $lesson['summary'] }}</small>
                                </span>
                                <span class="lesson-row-min">{{ $lesson['minutes'] }} мин</span>
                                <span class="lesson-row-status">
                                    @if ($completed)
                                        <x-icon name="check" :size="14" />
                                    @else
                                        <x-icon name="arrow-right" :size="14" />
                                    @endif
                                </span>
                            </a>
                        @endforeach
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>
@endsection
