@php
    $pageTitle = $__env->yieldContent('title', 'Гамбит — шахматы онлайн');
    $pageDescription = $__env->yieldContent('description', 'Шахматный клуб «Гамбит»: пять уровней ботов, партии по коду, турниры до 120 участников и вход через Яндекс.');
    $bodyClass = $__env->yieldContent('body_class', '');
    $mainClass = $__env->yieldContent('main_class', '');
@endphp
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#12100c">
    <meta name="color-scheme" content="light dark">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Гамбит">
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            try {
                var saved = localStorage.getItem('gambit.theme');
                var theme = saved === 'light' || saved === 'dark'
                    ? saved
                    : (window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
                document.documentElement.dataset.theme = theme;
                document.documentElement.style.colorScheme = theme;
                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) {
                    meta.setAttribute('content', theme === 'light' ? '#f3eee3' : '#12100c');
                }
            } catch (error) {
                document.documentElement.dataset.theme = 'dark';
            }
        })();
    </script>
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('icons/apple-touch-icon.png') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('icons/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('icons/favicon-16.png') }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ asset('assets/css/fonts.css') }}?v={{ filemtime(public_path('assets/css/fonts.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}?v={{ filemtime(public_path('assets/css/app.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/compact.css') }}?v={{ filemtime(public_path('assets/css/compact.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/surface.css') }}?v={{ filemtime(public_path('assets/css/surface.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/redesign.css') }}?v={{ filemtime(public_path('assets/css/redesign.css')) }}">
    @stack('head')
</head>
<body class="{{ $bodyClass }}">
<a class="skip-link" href="#main">Перейти к содержанию</a>

<header class="site-header">
    <div class="shell header-inner">
        <a class="brand" href="{{ route('home') }}" aria-label="Гамбит — шахматный клуб, на главную">
            <span class="brand-mark" aria-hidden="true">♞</span>
            <span class="brand-text">
                <strong>Гамбит</strong>
                <small>шахматный клуб</small>
            </span>
        </a>

        <nav class="main-nav" aria-label="Основная навигация">
            <a class="{{ request()->routeIs('games.bot.*') || request()->routeIs('games.online.*') ? 'is-active' : '' }}" href="{{ route('games.bot.create') }}" @if (request()->routeIs('games.bot.*') || request()->routeIs('games.online.*')) aria-current="page" @endif>Играть</a>
            <a class="{{ request()->routeIs('join.*') ? 'is-active' : '' }}" href="{{ route('join.show') }}" @if (request()->routeIs('join.*')) aria-current="page" @endif>По коду</a>
            <a class="{{ request()->routeIs('lessons.*') ? 'is-active' : '' }}" href="{{ route('lessons.index') }}" @if (request()->routeIs('lessons.*')) aria-current="page" @endif>Уроки</a>
            <a class="{{ request()->routeIs('puzzles.*') ? 'is-active' : '' }}" href="{{ route('puzzles.index') }}" @if (request()->routeIs('puzzles.*')) aria-current="page" @endif>Задачки</a>
            <a class="{{ request()->routeIs('tournaments.index') || request()->routeIs('tournaments.show') ? 'is-active' : '' }}" href="{{ route('tournaments.index') }}" @if (request()->routeIs('tournaments.index') || request()->routeIs('tournaments.show')) aria-current="page" @endif>Турниры</a>
            @auth
                <a class="{{ request()->routeIs('games.index') ? 'is-active' : '' }}" href="{{ route('games.index') }}" @if (request()->routeIs('games.index')) aria-current="page" @endif>Мои партии</a>
            @endauth
        </nav>

        <div class="header-account">
            @auth
                <a class="account-chip" href="{{ route('profile.show') }}" aria-label="Профиль: {{ auth()->user()->name }}">
                    @if (auth()->user()->avatar_url)
                        <img src="{{ auth()->user()->avatar_url }}" alt="" width="32" height="32" referrerpolicy="no-referrer">
                    @else
                        <span class="avatar-initials">{{ auth()->user()->initials() }}</span>
                    @endif
                    <span class="account-name">{{ auth()->user()->name }}</span>
                </a>
                @if (auth()->user()->isAdmin())
                    <a class="btn btn-ghost btn-sm admin-link" href="{{ route('admin.dashboard') }}">
                        <x-icon name="shield" :size="16" /> Админ
                    </a>
                @endif
                <form method="POST" action="{{ route('logout') }}" class="desktop-logout">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm" aria-label="Выйти из аккаунта">
                        <x-icon name="logout" :size="16" />
                    </button>
                </form>
            @else
                <a class="btn btn-yandex btn-sm login-short" href="{{ route('auth.yandex.redirect') }}" aria-label="Войти через Яндекс">
                    <span class="ya-mark" aria-hidden="true">Я</span>
                    <span>Войти</span>
                </a>
            @endauth

            <button type="button" class="theme-toggle" data-theme-toggle aria-label="Светлая тема" aria-pressed="false">
                <span class="theme-icon theme-icon-sun"><x-icon name="sun" :size="18" /></span>
                <span class="theme-icon theme-icon-moon"><x-icon name="moon" :size="18" /></span>
            </button>

            <button type="button" class="nav-toggle" data-nav-toggle aria-expanded="false" aria-controls="mobile-menu" aria-label="Открыть меню">
                <x-icon name="menu" :size="22" />
            </button>
        </div>
    </div>

    <div id="mobile-menu" class="mobile-menu" data-mobile-menu hidden>
        <nav class="mobile-nav" aria-label="Мобильная навигация">
            <a href="{{ route('games.bot.create') }}"><x-icon name="bot" :size="18" /> Играть с ботом</a>
            <a href="{{ route('games.online.create') }}"><x-icon name="users" :size="18" /> Партия по коду</a>
            <a href="{{ route('join.show') }}"><x-icon name="link" :size="18" /> Присоединиться</a>
            <a href="{{ route('lessons.index') }}"><x-icon name="book" :size="18" /> Уроки</a>
            <a href="{{ route('puzzles.index') }}"><x-icon name="swords" :size="18" /> Задачки</a>
            <a href="{{ route('tournaments.index') }}"><x-icon name="trophy" :size="18" /> Турниры</a>
            @auth
                <a href="{{ route('games.index') }}"><x-icon name="board" :size="18" /> Мои партии</a>
                <a href="{{ route('profile.show') }}"><x-icon name="user" :size="18" /> Профиль</a>
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('admin.dashboard') }}"><x-icon name="shield" :size="18" /> Админ-панель</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"><x-icon name="logout" :size="18" /> Выйти</button>
                </form>
            @else
                <a class="mobile-login" href="{{ route('auth.yandex.redirect') }}">
                    <span class="ya-mark" aria-hidden="true">Я</span> Войти через Яндекс
                </a>
            @endauth
            <button type="button" data-pwa-install-button hidden>
                <x-icon name="download" :size="18" /> Установить приложение
            </button>
        </nav>
    </div>
</header>

<div class="pwa-install" data-pwa-install role="region" aria-label="Установка приложения" hidden>
    <span class="pwa-install-icon"><img src="{{ asset('icons/icon-192.png') }}" alt="" width="42" height="42"></span>
    <div class="grow">
        <strong data-pwa-install-title>Установить «Гамбит»</strong>
        <span data-pwa-install-text>Быстрый доступ с телефона</span>
    </div>
    <button class="btn btn-primary btn-sm" type="button" data-pwa-install-button>Установить</button>
    <button class="pwa-install-close" type="button" data-pwa-install-dismiss aria-label="Скрыть предложение установки">×</button>
</div>

@if (session('status'))
    <div class="flash-wrap">
        <div class="flash flash-success" role="status">
            <x-icon name="check" :size="18" />
            <span>{{ session('status') }}</span>
            <button type="button" class="flash-close" data-dismiss-flash aria-label="Закрыть сообщение">×</button>
        </div>
    </div>
@endif

@if ($errors->any())
    <div class="flash-wrap">
        <div class="flash flash-error" role="alert" tabindex="-1" data-error-summary>
            <x-icon name="info" :size="18" />
            <div>
                <strong>Проверьте введённые данные</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
            <button type="button" class="flash-close" data-dismiss-flash aria-label="Закрыть сообщение">×</button>
        </div>
    </div>
@endif

<main id="main" class="site-main {{ $mainClass }}" tabindex="-1">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="shell footer-grid">
        <div class="footer-brand">
            <a class="brand" href="{{ route('home') }}">
                <span class="brand-mark" aria-hidden="true">♞</span>
                <span class="brand-text"><strong>Гамбит</strong><small>шахматный клуб</small></span>
            </a>
            <p>Тихая комната, доска и соперник. Играйте с ботом, друзьями или в турнире — с телефона или компьютера.</p>
        </div>
        <div class="footer-col">
            <h2>Играть</h2>
            <a href="{{ route('games.bot.create') }}">Против бота</a>
            <a href="{{ route('games.online.create') }}">Партия по коду</a>
            <a href="{{ route('join.show') }}">Присоединиться</a>
        </div>
        <div class="footer-col">
            <h2>Клуб</h2>
            <a href="{{ route('tournaments.index') }}">Турниры</a>
            @auth
                <a href="{{ route('games.index') }}">Мои партии</a>
                <a href="{{ route('profile.show') }}">Профиль</a>
            @else
                <a href="{{ route('auth.yandex.redirect') }}">Вход через Яндекс</a>
            @endauth
        </div>
    </div>
    <div class="shell footer-bottom">
        <span>© {{ date('Y') }} Гамбит. Играйте честно.</span>
        <span class="footer-tech">Laravel · PHP · без Node.js</span>
    </div>
</footer>

<dialog id="confirm-dialog" class="dialog" aria-labelledby="confirm-title" aria-describedby="confirm-description">
    <form method="dialog" class="dialog-card">
        <div class="dialog-icon"><x-icon name="info" :size="24" /></div>
        <h2 id="confirm-title">Подтвердите действие</h2>
        <p id="confirm-description" data-confirm-message>Вы уверены?</p>
        <div class="dialog-actions">
            <button value="cancel" class="btn btn-ghost" data-confirm-cancel>Отмена</button>
            <button value="confirm" class="btn btn-danger" data-confirm-ok>Подтвердить</button>
        </div>
    </form>
</dialog>

<div id="toast-region" class="toast-region" aria-live="polite" aria-atomic="true"></div>

<noscript>
    <div class="noscript">Для игры нужен JavaScript. Включите его в настройках браузера.</div>
</noscript>

<script src="{{ asset('assets/js/app.js') }}?v={{ filemtime(public_path('assets/js/app.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
