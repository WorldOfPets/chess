(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const csrf = $('meta[name="csrf-token"]')?.content || '';

    let toastTimer = {};

    function toast(message, type = '') {
        const region = $('#toast-region');
        if (!region) return;

        const node = document.createElement('div');
        node.className = `toast ${type === 'error' ? 'is-error' : ''}`;
        node.textContent = message;
        region.appendChild(node);

        window.clearTimeout(toastTimer[node]);
        toastTimer[node] = window.setTimeout(() => {
            node.style.opacity = '0';
            node.style.transform = 'translateY(6px)';
            node.style.transition = 'opacity .2s ease, transform .2s ease';
            window.setTimeout(() => node.remove(), 220);
        }, 3200);
    }

    async function copyText(text) {
        const value = String(text ?? '').trim();
        if (!value) return false;

        try {
            await navigator.clipboard.writeText(value);
            toast('Скопировано');
            return true;
        } catch {
            const area = document.createElement('textarea');
            area.value = value;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            let ok = false;
            try {
                ok = document.execCommand('copy');
            } catch {
                ok = false;
            }
            area.remove();
            if (ok) toast('Скопировано');
            return ok;
        }
    }

    let confirmResolver = null;

    function confirmAction(message) {
        const dialog = $('#confirm-dialog');
        if (!dialog || typeof dialog.showModal !== 'function') {
            return Promise.resolve(window.confirm(message));
        }

        $('[data-confirm-message]', dialog).textContent = message;
        dialog.returnValue = '';
        dialog.showModal();

        return new Promise((resolve) => {
            confirmResolver = resolve;
        });
    }

    const confirmDialog = $('#confirm-dialog');
    if (confirmDialog) {
        confirmDialog.addEventListener('close', () => {
            if (confirmResolver) {
                confirmResolver(confirmDialog.returnValue === 'confirm');
                confirmResolver = null;
            }
        });
    }

    function initMobileMenu() {
        const toggle = $('[data-nav-toggle]');
        const menu = $('[data-mobile-menu]');
        if (!toggle || !menu) return;

        const close = (focusToggle = false) => {
            menu.hidden = true;
            menu.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Открыть меню');

            if (focusToggle) toggle.focus();
        };

        toggle.addEventListener('click', () => {
            const open = menu.hidden;
            menu.hidden = !open;
            menu.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Закрыть меню' : 'Открыть меню');
        });

        $$('a, button', menu).forEach((link) => {
            link.addEventListener('click', () => {
                if (link.tagName === 'BUTTON' && link.type === 'submit') return;
                close();
            });
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !menu.hidden) close(true);
        });

        window.addEventListener('resize', () => {
            if (window.innerWidth > 960 && !menu.hidden) close();
        });
    }

    function initCopyButtons() {
        document.addEventListener('click', (event) => {
            const direct = event.target.closest('[data-copy-text]');
            if (direct) {
                event.preventDefault();
                copyText(direct.dataset.copyText);
                return;
            }

            const from = event.target.closest('[data-copy-from]');
            if (from) {
                event.preventDefault();
                const source = $(from.dataset.copyFrom);
                copyText(source?.value ?? source?.textContent ?? '');
            }
        });
    }

    function initNativeShare() {
        document.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-native-share]');
            if (!button) return;
            event.preventDefault();

            const url = button.dataset.nativeShare;
            const title = button.dataset.shareTitle || document.title;

            if (navigator.share) {
                try {
                    await navigator.share({ title, url });
                    return;
                } catch (error) {
                    if (error?.name === 'AbortError') return;
                }
            }

            copyText(url);
        });
    }

    function initShareDialogs() {
        $$('[data-open-share]').forEach((button) => {
            button.addEventListener('click', () => {
                const dialog = $('[data-share-dialog]');
                if (dialog && typeof dialog.showModal === 'function') {
                    dialog.showModal();
                }
            });
        });

        $$('[data-close-dialog]').forEach((button) => {
            button.addEventListener('click', () => {
                button.closest('dialog')?.close();
            });
        });

        $$('dialog').forEach((dialog) => {
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) dialog.close();
            });
        });
    }

    function initConfirmForms() {
        document.addEventListener('submit', async (event) => {
            const form = event.target;
            if (!(form instanceof HTMLFormElement)) return;
            if (!form.dataset.confirm || form.dataset.confirmed === '1') return;

            event.preventDefault();
            const ok = await confirmAction(form.dataset.confirm);
            if (!ok) return;

            form.dataset.confirmed = '1';
            form.submit();
        });
    }

    function initFlash() {
        $$('[data-dismiss-flash]').forEach((button) => {
            button.addEventListener('click', () => button.closest('.flash')?.remove());
        });

        $$('.flash-success').forEach((flash) => {
            window.setTimeout(() => {
                if (!flash.isConnected) return;
                flash.style.opacity = '0';
                flash.style.transform = 'translateY(-4px)';
                flash.style.transition = 'opacity .3s ease, transform .3s ease';
                window.setTimeout(() => flash.remove(), 320);
            }, 9000);
        });

        const summary = $('[data-error-summary]');

        if (summary) {
            summary.focus({ preventScroll: false });
        }

        $$('.error-text').forEach((error, index) => {
            const field = error.closest('.field')?.querySelector('input, select, textarea');

            if (!field || field.getAttribute('aria-describedby')) return;

            const id = error.id || `field-error-${index}`;
            error.id = id;
            field.setAttribute('aria-describedby', id);
            field.setAttribute('aria-invalid', 'true');
        });
    }

    function initTimePresets() {
        $$('[data-presets]').forEach((group) => {
            const form = group.closest('form') || document;
            const minutesInput = form.querySelector('[name="initial_minutes"]');
            const incrementInput = form.querySelector('[name="increment"]');
            if (!minutesInput || !incrementInput) return;

            const buttons = $$('.time-preset', group);

            const sync = () => {
                const minutes = String(minutesInput.value);
                const increment = String(incrementInput.value);
                buttons.forEach((button) => {
                    const active = button.dataset.minutes === minutes && button.dataset.increment === increment;
                    button.classList.toggle('is-active', active);
                    button.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
            };

            buttons.forEach((button) => {
                button.addEventListener('click', () => {
                    minutesInput.value = button.dataset.minutes;
                    incrementInput.value = button.dataset.increment;
                    sync();
                    minutesInput.dispatchEvent(new Event('change', { bubbles: true }));
                    incrementInput.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });

            minutesInput.addEventListener('input', sync);
            incrementInput.addEventListener('input', sync);
            sync();
        });
    }

    function initTournamentForm() {
        const form = $('[data-tournament-form]');
        if (!form) return;

        const format = $('[data-tournament-format]', form);
        const maxPlayers = $('[data-tournament-max]', form);
        const rounds = $('[data-tournament-rounds]', form);
        const thirdPlace = $('[data-third-place]', form);
        const options = $('[data-knockout-options]', form);
        const bracketPresets = $('[data-bracket-presets]', form);
        const formatHint = $('[data-format-hint]', form);
        const maxLabel = $('[data-max-label]', form);
        const maxHint = $('[data-max-hint]', form);
        const roundsHint = $('[data-rounds-hint]', form);

        if (!format || !maxPlayers || !rounds) return;

        const allowedSizes = [4, 8, 16, 32, 64];

        const apply = () => {
            const knockout = format.value === 'knockout';

            if (options) options.hidden = !knockout;
            if (bracketPresets) bracketPresets.hidden = !knockout;

            if (knockout) {
                let size = Number(maxPlayers.value);

                if (!allowedSizes.includes(size)) {
                    size = 32;
                    maxPlayers.value = '32';
                }

                maxPlayers.min = 4;
                maxPlayers.max = 64;
                maxPlayers.setAttribute('step', '1');
                rounds.min = '2';
                if (maxLabel) maxLabel.textContent = 'Размер сетки';
                if (maxHint) maxHint.textContent = '4, 8, 16, 32 или 64 участника. Свободные места заполнят боты.';
                if (formatHint) formatHint.textContent = 'Плей-офф: проигравший выбывает. 32 участника — 5 туров + матч за 3-е место.';
                rounds.readOnly = true;
                rounds.setAttribute('aria-readonly', 'true');
                rounds.value = String(Math.round(Math.log2(size)) + (thirdPlace?.checked ? 1 : 0));
                if (roundsHint) roundsHint.textContent = 'Рассчитывается автоматически по размеру сетки и матчу за 3-е место.';
            } else {
                maxPlayers.min = 2;
                maxPlayers.max = 120;
                rounds.min = '3';
                if (maxLabel) maxLabel.textContent = 'Максимум участников';
                if (maxHint) maxHint.textContent = 'Жёсткий предел платформы — 120 человек.';
                if (formatHint) formatHint.textContent = 'Швейцарка: все играют одинаковое число туров, пары формируются по очкам.';
                rounds.readOnly = false;
                rounds.removeAttribute('aria-readonly');
                if (roundsHint) roundsHint.textContent = 'Обычно 7 туров для 60–120 игроков.';
            }

            form.querySelectorAll('[data-bracket-size]').forEach((button) => {
                button.classList.toggle('is-active', knockout && Number(button.dataset.bracketSize) === Number(maxPlayers.value));
            });
        };

        format.addEventListener('change', apply);
        maxPlayers.addEventListener('input', () => {
            if (format.value === 'knockout') apply();
        });
        thirdPlace?.addEventListener('change', apply);

        form.querySelectorAll('[data-bracket-size]').forEach((button) => {
            button.addEventListener('click', () => {
                maxPlayers.value = button.dataset.bracketSize;
                apply();
            });
        });

        apply();
    }

    function initSkipLink() {
        const link = $('.skip-link');
        const main = $('#main');

        if (!link || !main) return;

        link.addEventListener('click', (event) => {
            event.preventDefault();
            main.focus();
            main.scrollIntoView();
        });
    }

    function initTheme() {
        const root = document.documentElement;
        const toggle = $('[data-theme-toggle]');
        const themeMeta = $('meta[name="theme-color"]');
        const apply = (theme, persist = true) => {
            root.dataset.theme = theme;
            root.style.colorScheme = theme;

            if (themeMeta) {
                themeMeta.setAttribute('content', theme === 'light' ? '#f7f4ee' : '#141311');
            }

            if (toggle) {
                toggle.setAttribute('aria-pressed', theme === 'light' ? 'true' : 'false');
                toggle.setAttribute('aria-label', theme === 'light' ? 'Тёмная тема' : 'Светлая тема');
            }

            if (persist) {
                try {
                    window.localStorage.setItem('gambit.theme', theme);
                } catch {
                    // Storage can be unavailable in private mode.
                }
            }
        };

        apply(root.dataset.theme === 'light' ? 'light' : 'dark', false);

        toggle?.addEventListener('click', () => {
            apply(root.dataset.theme === 'light' ? 'dark' : 'light');
        });

        window.addEventListener('storage', (event) => {
            if (event.key === 'gambit.theme' && (event.newValue === 'light' || event.newValue === 'dark')) {
                apply(event.newValue, false);
            }
        });
    }

    function initPwa() {
        const banner = $('[data-pwa-install]');
        const title = $('[data-pwa-install-title]');
        const text = $('[data-pwa-install-text]');
        const dismiss = $('[data-pwa-install-dismiss]');
        const installButtons = $$('[data-pwa-install-button]');
        const standalone = window.matchMedia('(display-mode: standalone)').matches
            || window.navigator.standalone === true;
        const compact = window.matchMedia('(max-width: 720px)').matches;
        const gamePage = $('.game-page');
        let deferredPrompt = null;
        let dismissed = false;

        try {
            dismissed = window.localStorage.getItem('gambit.pwa.dismissed') === '1';
        } catch {
            dismissed = false;
        }

        const hideBanner = (persist = false) => {
            if (banner) banner.hidden = true;
            document.body.classList.remove('has-pwa-install');

            if (persist) {
                dismissed = true;
                try {
                    window.localStorage.setItem('gambit.pwa.dismissed', '1');
                } catch {
                    // Storage can be unavailable in private mode.
                }
            }
        };

        const showBanner = (mode = 'install') => {
            if (!banner || standalone || dismissed || !compact || gamePage) return;

            banner.hidden = false;
            document.body.classList.add('has-pwa-install');

            if (mode === 'ios') {
                if (title) title.textContent = 'Установить на iPhone';
                if (text) text.textContent = 'Поделиться → «На экран Домой»';
                installButtons.forEach((button) => { button.hidden = true; });
            }
        };

        dismiss?.addEventListener('click', () => hideBanner(true));

        installButtons.forEach((button) => {
            button.addEventListener('click', async () => {
                if (!deferredPrompt) {
                    showBanner('install');
                    return;
                }

                deferredPrompt.prompt();
                const choice = await deferredPrompt.userChoice;
                deferredPrompt = null;

                if (choice.outcome === 'accepted') {
                    hideBanner(true);
                    toast('«Гамбит» установлен на устройство');
                } else {
                    hideBanner();
                }
            });
        });

        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            deferredPrompt = event;
            installButtons.forEach((button) => { button.hidden = false; });
            showBanner('install');
        });

        window.addEventListener('appinstalled', () => {
            deferredPrompt = null;
            installButtons.forEach((button) => { button.hidden = true; });
            hideBanner(true);
            toast('«Гамбит» установлен на устройство');
        });

        const ua = window.navigator.userAgent.toLowerCase();
        const isIos = /iphone|ipad|ipod/.test(ua)
            || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);

        if (isIos && !standalone) {
            showBanner('ios');
        }

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/sw.js').catch(() => undefined);
            });
        }
    }

    function initCodeInputs() {
        const input = $('#code');
        if (!input) return;

        const format = () => {
            const raw = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 8);
            const split = raw.length > 6 ? 4 : 3;
            input.value = raw.length > split ? `${raw.slice(0, split)} ${raw.slice(split)}` : raw;
        };

        input.addEventListener('input', format);
        input.addEventListener('blur', format);
        format();
    }

    document.addEventListener('DOMContentLoaded', () => {
        initMobileMenu();
        initCopyButtons();
        initNativeShare();
        initShareDialogs();
        initConfirmForms();
        initFlash();
        initTimePresets();
        initTournamentForm();
        initTheme();
        initPwa();
        initCodeInputs();
        initSkipLink();
    });

    window.Gambit = {
        toast,
        copyText,
        confirmAction,
    };
})();
