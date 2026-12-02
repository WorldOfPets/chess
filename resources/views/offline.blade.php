@php
    $title = 'Нет соединения — Гамбит';
@endphp
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#f7f4ee">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            try {
                var saved = localStorage.getItem('gambit.theme');
                var theme = saved === 'light' || saved === 'dark'
                    ? saved
                    : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.dataset.theme = theme;
                document.documentElement.style.colorScheme = theme;
                var meta = document.querySelector('meta[name="theme-color"]');
                if (meta) {
                    meta.setAttribute('content', theme === 'dark' ? '#141311' : '#f7f4ee');
                }
            } catch (error) {
                document.documentElement.dataset.theme = 'light';
            }
        })();
    </script>
    <style>
        :root {
            color-scheme: light;
            --bg: #f7f4ee;
            --surface: #fdfbf7;
            --surface-2: #f3ede4;
            --cream: #1f1b16;
            --cream-dim: #3a332c;
            --muted: #5e554a;
            --muted-2: #7b7266;
            --line: rgba(31, 27, 22, 0.11);
            --line-strong: rgba(31, 27, 22, 0.22);
            --brass: #8a5a24;
        }

        html[data-theme="dark"] {
            color-scheme: dark;
            --bg: #141311;
            --surface: #1b1917;
            --surface-2: #24211d;
            --cream: #efe9de;
            --cream-dim: #d8d0c4;
            --muted: #aaa398;
            --muted-2: #8a847a;
            --line: rgba(239, 233, 222, 0.1);
            --line-strong: rgba(239, 233, 222, 0.2);
            --brass: #d6b276;
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            min-height: 100%;
        }

        body {
            display: grid;
            place-items: center;
            min-height: 100dvh;
            margin: 0;
            padding: calc(24px + env(safe-area-inset-top)) 20px calc(24px + env(safe-area-inset-bottom));
            background: var(--bg);
            color: var(--cream);
            font-family: "Golos Text", system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        main {
            width: min(100%, 420px);
            padding: 32px 28px 28px;
            border: 1px solid var(--line);
            border-radius: 12px;
            background: var(--surface);
        }

        img {
            display: block;
            width: 64px;
            height: 64px;
            margin-bottom: 24px;
            border-radius: 12px;
        }

        .eyebrow {
            color: var(--muted-2);
            font-size: 12px;
        }

        h1 {
            margin: 4px 0 0;
            font-family: Georgia, "Times New Roman", serif;
            font-size: clamp(32px, 8vw, 42px);
            font-weight: 500;
            line-height: 1.05;
            letter-spacing: -0.02em;
        }

        p {
            margin: 14px 0 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.55;
        }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 24px;
        }

        button,
        a {
            min-height: 40px;
            padding: 9px 16px;
            border: 1px solid var(--line-strong);
            border-radius: 8px;
            background: transparent;
            color: var(--cream-dim);
            font: inherit;
            font-size: 13px;
            text-decoration: none;
            cursor: pointer;
            touch-action: manipulation;
        }

        button {
            border-color: var(--cream);
            background: var(--cream);
            color: var(--bg);
            font-weight: 500;
        }

        button:hover,
        a:hover {
            border-color: var(--cream);
            color: var(--cream);
        }

        button:hover {
            background: var(--cream-dim);
            color: var(--bg);
        }

        button:focus-visible,
        a:focus-visible {
            outline: 2px solid var(--brass);
            outline-offset: 2px;
        }

        @media (prefers-reduced-motion: no-preference) {
            main {
                animation: rise 0.2s ease-out both;
            }
        }

        @keyframes rise {
            from {
                opacity: 0;
                transform: translateY(4px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
<main>
    <img src="/icons/icon-512.png" alt="" width="64" height="64">
    <span class="eyebrow">Гамбит · офлайн</span>
    <h1>Нет соединения</h1>
    <p>Похоже, интернет пропал. Партия и турнир не потеряются — вернитесь, когда связь появится.</p>
    <div class="actions">
        <button type="button" data-retry>Повторить</button>
        <a href="/">На главную</a>
    </div>
</main>
<script nonce="{{ request()->attributes->get('csp_nonce') }}">
    document.querySelector('[data-retry]')?.addEventListener('click', function () {
        window.location.reload();
    });
</script>
</body>
</html>
