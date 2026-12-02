(() => {
    'use strict';

    const app = document.querySelector('[data-lesson-app]');
    if (!app) return;

    const stateEl = app.querySelector('[data-lesson-state]');
    if (!stateEl) return;

    let data;

    try {
        data = JSON.parse(stateEl.textContent || '{}');
    } catch {
        return;
    }

    if (!data.steps || !data.steps.length) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const boardStage = app.querySelector('[data-lesson-board]');
    const boardEl = boardStage?.querySelector('.board');
    const arrowLayer = app.querySelector('[data-lesson-arrows]');
    const coachEl = app.querySelector('[data-lesson-coach]');
    const coachText = app.querySelector('[data-lesson-coach-text]');
    const counterEl = app.querySelector('[data-lesson-counter]');
    const progressEl = app.querySelector('[data-lesson-progress]');
    const kickerEl = app.querySelector('[data-lesson-kicker]');
    const titleEl = app.querySelector('[data-lesson-title]');
    const textEl = app.querySelector('[data-lesson-text]');
    const benefitBox = app.querySelector('.lesson-benefit');
    const benefitEl = app.querySelector('[data-lesson-benefit]');
    const demoBar = app.querySelector('[data-lesson-demo-bar]');
    const demoButton = app.querySelector('[data-lesson-demo-play]');
    const demoStatus = app.querySelector('[data-lesson-demo-status]');
    const hintEl = app.querySelector('[data-lesson-hint]');
    const hintTextEl = app.querySelector('[data-lesson-hint-text]');
    const feedbackEl = app.querySelector('[data-lesson-feedback]');
    const hintButton = app.querySelector('[data-lesson-hint-button]');
    const nextButton = app.querySelector('[data-lesson-next]');
    const stepsEl = app.querySelector('[data-lesson-steps]');
    const statusEl = app.querySelector('[data-lesson-board-status]');

    const glyphs = {
        p: '♟', n: '♞', b: '♝', r: '♜', q: '♛', k: '♚',
    };
    const pieceNames = {
        p: 'пешка', n: 'конь', b: 'слон', r: 'ладья', q: 'ферзь', k: 'король',
    };

    let stepIndex = Math.max(0, Math.min(Number(data.initialStep) || 0, data.steps.length - 1));
    let step = data.steps[stepIndex];
    let fen = step.fen;
    let legalMoves = step.legal_moves || {};
    let selected = null;
    let orientation = 'w';
    let stepDone = false;
    let busy = false;
    let finishedLesson = false;
    let lastMove = null;
    let coachTimer = null;
    let demoTimer = null;
    let demoFrames = [];
    let demoIndex = 0;
    let demoPlaying = false;
    let demoPaused = false;
    const completedSteps = new Set();

    for (let index = 0; index < (Number(data.progress?.last_step) || 0); index++) {
        if (index < data.steps.length) completedSteps.add(index);
    }

    function showCoach(message, tone = '', persist = false) {
        if (!coachEl || !coachText || !message) return;

        coachText.textContent = message;
        coachEl.hidden = false;
        coachEl.classList.toggle('is-error', tone === 'error');
        coachEl.classList.toggle('is-ok', tone === 'ok');

        window.clearTimeout(coachTimer);

        if (persist) return;

        coachTimer = window.setTimeout(() => {
            coachEl.hidden = true;
        }, 6500);
    }

    function squarePoint(square) {
        if (!/^[a-h][1-8]$/.test(square)) return null;

        const file = 'abcdefgh'.indexOf(square[0]);
        const rank = Number(square[1]);
        const column = orientation === 'b' ? 7 - file : file;
        const row = orientation === 'b' ? rank - 1 : 8 - rank;

        return { x: (column + 0.5) * 12.5, y: (row + 0.5) * 12.5 };
    }

    function arrow(uci, color, width, markerId) {
        const from = squarePoint((uci || '').slice(0, 2));
        const to = squarePoint((uci || '').slice(2, 4));

        if (!from || !to) return '';

        const dx = to.x - from.x;
        const dy = to.y - from.y;
        const length = Math.hypot(dx, dy);

        if (!length) return '';

        const startX = from.x + (dx / length) * 5;
        const startY = from.y + (dy / length) * 5;
        const endX = to.x - (dx / length) * 7;
        const endY = to.y - (dy / length) * 7;

        return `<line x1="${startX}" y1="${startY}" x2="${endX}" y2="${endY}" stroke="${color}" stroke-width="${width}" stroke-linecap="round" marker-end="url(#${markerId})" />`;
    }

    function renderArrows(arrows = []) {
        if (!arrowLayer) return;

        if (!arrows.length) {
            arrowLayer.hidden = true;
            arrowLayer.innerHTML = '';
            return;
        }

        arrowLayer.hidden = false;
        arrowLayer.innerHTML = `
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <marker id="lesson-arrow" markerUnits="userSpaceOnUse" markerWidth="4" markerHeight="4" refX="3.4" refY="2" orient="auto">
                        <path d="M0,0 L4,2 L0,4 Z" fill="#e6bd73" />
                    </marker>
                </defs>
                ${arrows.map(([from, to]) => arrow(from + to, '#e6bd73', 1.2, 'lesson-arrow')).join('')}
            </svg>
        `;
    }

    function pieceAt(square) {
        const position = String(fen || '').split(' ')[0];
        const file = 'abcdefgh'.indexOf(square[0]);
        const rank = Number(square[1]);
        const row = position.split('/')[8 - rank];

        if (!row) return null;

        let index = 0;

        for (const char of row) {
            if (/[1-8]/.test(char)) {
                index += Number(char);
                continue;
            }

            if (index === file) {
                return { code: char, color: char === char.toUpperCase() ? 'w' : 'b', type: char.toLowerCase() };
            }

            index++;
        }

        return null;
    }

    function renderBoard() {
        if (!boardEl) return;

        const interactive = step.type === 'move' && !stepDone;
        const position = String(fen || '').split(' ')[0];
        const rows = position.split('/');
        const grid = {};

        rows.forEach((row, rowIndex) => {
            let fileIndex = 0;

            for (const char of row) {
                if (/[1-8]/.test(char)) {
                    fileIndex += Number(char);
                    continue;
                }

                if (fileIndex < 8) {
                    grid[`${'abcdefgh'[fileIndex]}${8 - rowIndex}`] = char;
                }

                fileIndex++;
            }
        });

        const files = orientation === 'b' ? ['h', 'g', 'f', 'e', 'd', 'c', 'b', 'a'] : ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        const ranks = orientation === 'b' ? [1, 2, 3, 4, 5, 6, 7, 8] : [8, 7, 6, 5, 4, 3, 2, 1];
        const highlights = new Set(step.highlights || []);
        const fragment = document.createDocumentFragment();

        ranks.forEach((rank) => {
            files.forEach((file) => {
                const square = `${file}${rank}`;
                const code = grid[square];
                const isWhite = code && code === code.toUpperCase();
                const type = code ? code.toLowerCase() : null;
                const fileIndex = 'abcdefgh'.indexOf(file);
                const isLight = (fileIndex + rank) % 2 === 0;
                const node = document.createElement(interactive ? 'button' : 'div');
                node.className = `sq ${isLight ? 'sq-light' : 'sq-dark'}`;
                node.dataset.square = square;

                if (interactive) {
                    node.type = 'button';
                } else {
                    node.setAttribute('role', 'img');
                }

                if (highlights.has(square)) node.classList.add('is-highlight');

                if (lastMove?.from === square || lastMove?.to === square) {
                    node.classList.add('is-lesson-last');
                }

                let label = code
                    ? `${pieceNames[type] || 'Фигура'}, ${square} (${isWhite ? 'белые' : 'чёрные'})`
                    : `Пустая клетка ${square}`;

                if (highlights.has(square)) label += ' — ключевое поле';

                node.setAttribute('aria-label', label);
                node.dataset.baseLabel = label;

                if (code) {
                    node.dataset.piece = type;
                    node.dataset.pieceColor = isWhite ? 'w' : 'b';

                    const piece = document.createElement('span');
                    piece.className = `piece piece-${isWhite ? 'w' : 'b'}`;
                    piece.setAttribute('aria-hidden', 'true');
                    piece.textContent = glyphs[type] || '';
                    node.appendChild(piece);
                }

                const showFile = (orientation === 'w' && rank === 1) || (orientation === 'b' && rank === 8);
                const showRank = (orientation === 'w' && file === 'a') || (orientation === 'b' && file === 'h');

                if (showFile) {
                    const coord = document.createElement('span');
                    coord.className = 'coord coord-file';
                    coord.setAttribute('aria-hidden', 'true');
                    coord.textContent = file;
                    node.appendChild(coord);
                }

                if (showRank) {
                    const coord = document.createElement('span');
                    coord.className = 'coord coord-rank';
                    coord.setAttribute('aria-hidden', 'true');
                    coord.textContent = rank;
                    node.appendChild(coord);
                }

                fragment.appendChild(node);
            });
        });

        boardEl.replaceChildren(fragment);
        boardStage.dataset.interactive = interactive ? '1' : '0';
        boardStage.dataset.orientation = orientation;
        applySelection();
        renderArrows(step.arrows || []);
    }

    function applySelection() {
        if (!boardEl) return;

        boardEl.querySelectorAll('.sq').forEach((square) => {
            square.classList.remove('is-selected', 'is-hint', 'is-capture');

            if (square.dataset.baseLabel) {
                square.setAttribute('aria-label', square.dataset.baseLabel);
            }
        });

        if (!selected || !legalMoves[selected]) return;

        const selectedNode = boardEl.querySelector(`.sq[data-square="${selected}"]`);
        selectedNode?.classList.add('is-selected');

        legalMoves[selected].forEach((move) => {
            const target = boardEl.querySelector(`.sq[data-square="${move.to}"]`);

            if (!target) return;

            target.classList.add(target.dataset.piece ? 'is-capture' : 'is-hint');
        });
    }

    function updateStepUi() {
        if (counterEl) counterEl.textContent = `${stepIndex + 1} / ${data.steps.length}`;
        if (progressEl) progressEl.style.width = `${((stepIndex + 1) / data.steps.length) * 100}%`;
        if (kickerEl) kickerEl.textContent = step.type === 'move' ? 'Задание' : 'Теория';
        if (titleEl) titleEl.textContent = step.title;
        if (textEl) textEl.textContent = step.text;
        if (statusEl) {
            statusEl.textContent = step.type === 'move'
                ? (stepDone ? 'Ход сделан' : 'Ваш ход')
                : (step.type === 'demo' ? 'Продолжение' : 'Изучите позицию');
        }

        if (benefitEl) benefitEl.textContent = data.benefit || step.benefit || '';
        if (benefitBox) benefitBox.hidden = step.title === 'Что это даёт';

        demoFrames = Array.isArray(step.demo) ? step.demo : [];
        demoIndex = 0;
        demoPlaying = false;
        demoPaused = false;
        window.clearTimeout(demoTimer);
        window.clearTimeout(coachTimer);
        if (coachEl) coachEl.hidden = true;

        if (demoBar && demoButton) {
            demoBar.hidden = step.type !== 'demo' || demoFrames.length === 0;
            demoButton.disabled = false;
            demoButton.innerHTML = '<svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 5 11 7-11 7V5Z"/></svg> Показать продолжение';

            if (demoStatus) {
                demoStatus.textContent = demoFrames.length ? `${demoFrames.length} ходов` : '';
            }
        }

        if (hintEl) hintEl.hidden = true;
        if (feedbackEl) {
            feedbackEl.hidden = true;
            feedbackEl.className = 'lesson-feedback';
            feedbackEl.textContent = '';
        }

        if (hintButton) hintButton.hidden = !step.hint;
        if (nextButton) {
            const canContinue = step.type === 'explain' || stepDone;
            nextButton.hidden = !canContinue;
            nextButton.innerHTML = stepIndex >= data.steps.length - 1
                ? 'Завершить <svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>'
                : 'Далее <svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
        }

        renderSteps();
    }

    function renderSteps() {
        if (!stepsEl) return;

        stepsEl.replaceChildren();

        data.steps.forEach((item, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'lesson-step-button';

            if (index === stepIndex) button.classList.add('is-current');
            if (completedSteps.has(index)) button.classList.add('is-done');
            button.innerHTML = `<span>${index + 1}</span><span>${item.title}</span>`;
            button.addEventListener('click', () => goToStep(index));
            stepsEl.appendChild(button);
        });
    }

    function goToStep(index) {
        const nextIndex = Math.max(0, Math.min(data.steps.length - 1, index));
        window.clearTimeout(demoTimer);
        demoPlaying = false;
        demoPaused = false;
        demoFrames = [];
        demoIndex = 0;
        stepIndex = nextIndex;
        step = data.steps[stepIndex];
        fen = step.fen;
        legalMoves = step.legal_moves || {};
        selected = null;
        stepDone = false;
        lastMove = null;
        finishedLesson = false;
        updateStepUi();
        renderBoard();
    }

    function showHint() {
        if (!step.hint) return;

        if (hintEl) hintEl.hidden = false;
        if (hintTextEl) hintTextEl.textContent = step.hint;
        showCoach(step.hint);
    }

    function demoDelay(note) {
        const length = Array.from(note || '').length;

        return Math.max(2400, Math.min(5200, 1500 + length * 45));
    }

    function pauseDemo() {
        if (!demoPlaying || demoPaused) return;

        demoPaused = true;
        window.clearTimeout(demoTimer);

        if (demoButton) {
            demoButton.disabled = false;
            demoButton.textContent = 'Продолжить';
        }

        if (demoStatus) demoStatus.textContent = 'Пауза';
    }

    function resumeDemo() {
        if (!demoPlaying || !demoPaused) return;

        demoPaused = false;

        if (demoButton) {
            demoButton.disabled = false;
            demoButton.textContent = 'Пауза';
        }

        if (demoStatus) demoStatus.textContent = `Ход ${demoIndex} / ${demoFrames.length}`;
        demoTimer = window.setTimeout(tick, 900);
    }

    function playDemo() {
        if (demoPlaying) {
            if (demoPaused) {
                resumeDemo();
            } else {
                pauseDemo();
            }

            return;
        }

        if (demoFrames.length === 0) return;

        demoPlaying = true;
        demoPaused = false;
        demoIndex = 0;
        stepDone = true;
        completedSteps.add(stepIndex);

        if (demoButton) {
            demoButton.disabled = false;
            demoButton.textContent = 'Пауза';
        }

        tick();
    }

    function tick() {
        if (!demoPlaying || demoPaused) return;

        const frame = demoFrames[demoIndex];

        if (!frame) {
            demoPlaying = false;
            demoPaused = false;
            if (demoButton) {
                demoButton.disabled = false;
                demoButton.innerHTML = '<svg class="icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 5 11 7-11 7V5Z"/></svg> Повторить';
            }
            if (demoStatus) demoStatus.textContent = 'Продолжение показано';
            if (statusEl) statusEl.textContent = 'Продолжение показано';
            if (nextButton) nextButton.hidden = false;
            showCoach('Продолжение закончено. Теперь сформулируйте, какое преимущество вы получили.', 'ok', true);
            return;
        }

        fen = frame.fen;
        lastMove = { from: frame.from, to: frame.to };
        demoIndex++;
        renderBoard();

        const note = frame.note || frame.san;

        if (demoStatus) demoStatus.textContent = `Ход ${demoIndex} / ${demoFrames.length}: ${frame.san}`;
        showCoach(note, '', true);

        demoTimer = window.setTimeout(tick, demoDelay(note));
    }

    function showFeedback(message, tone) {
        if (!feedbackEl) return;

        feedbackEl.hidden = false;
        feedbackEl.className = `lesson-feedback is-${tone}`;
        feedbackEl.textContent = message;
    }

    async function submitMove(from, to) {
        if (busy || stepDone) return;

        const candidates = (legalMoves[from] || []).filter((move) => move.to === to);
        if (!candidates.length) return;

        busy = true;
        if (statusEl) statusEl.textContent = 'Проверяем…';

        try {
            const response = await fetch(data.moveUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({
                    step: stepIndex,
                    from,
                    to,
                    promotion: candidates.find((move) => move.promotion)?.promotion || null,
                }),
            });

            const payload = await response.json().catch(() => ({}));

            if (!response.ok) {
                throw new Error(payload.message || 'Ход не принят.');
            }

            fen = payload.fen || fen;
            lastMove = payload.move || null;
            stepDone = true;
            selected = null;
            completedSteps.add(stepIndex);
            if (statusEl) statusEl.textContent = 'Верно';
            showFeedback(payload.message || 'Верно.', 'ok');
            showCoach(payload.message || 'Верно.', 'ok');
            renderBoard();
            updateStepUi();
            showFeedback(payload.message || 'Верно.', 'ok');
            if (!payload.is_last && nextButton) {
                nextButton.hidden = false;
            }
        } catch (error) {
            selected = null;
            if (statusEl) statusEl.textContent = 'Попробуйте ещё раз';
            showFeedback(error.message || 'Ход не принят.', 'error');
            showCoach(error.message || 'Ход не принят.', 'error');
            renderBoard();

            if (step.hint) {
                window.setTimeout(showHint, 500);
            }
        } finally {
            busy = false;
        }
    }

    function saveProgress(index) {
        if (!data.progressUrl) return;

        fetch(data.progressUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ step: index }),
        }).catch(() => undefined);
    }

    function next() {
        if (finishedLesson) {
            window.location.assign(data.next?.url || data.catalogUrl);
            return;
        }

        window.clearTimeout(demoTimer);
        demoPlaying = false;

        if (stepDone || step.type === 'explain' || step.type === 'demo') {
            completedSteps.add(stepIndex);
            saveProgress(stepIndex);
        }

        if (stepIndex >= data.steps.length - 1) {
            finishedLesson = true;
            showFeedback('Урок завершён. Следующий урок продолжает тему и добавляет новый приём.', 'ok');
            showCoach('Урок завершён.', 'ok');
            if (nextButton) {
                nextButton.hidden = false;
                nextButton.textContent = data.next ? 'Следующий урок' : 'К урокам';
            }
            if (statusEl) statusEl.textContent = 'Урок завершён';
            return;
        }

        goToStep(stepIndex + 1);
    }

    boardEl?.addEventListener('click', (event) => {
        if (busy || step.type !== 'move' || stepDone) return;

        const square = event.target.closest('.sq');

        if (!square || !boardEl.contains(square)) return;

        const name = square.dataset.square;

        if (selected === name) {
            selected = null;
            applySelection();
            return;
        }

        if (selected && (legalMoves[selected] || []).some((move) => move.to === name)) {
            void submitMove(selected, name);
            return;
        }

        if (legalMoves[name]) {
            selected = name;
            applySelection();
        } else {
            selected = null;
            applySelection();
        }
    });

    hintButton?.addEventListener('click', showHint);
    nextButton?.addEventListener('click', next);
    demoButton?.addEventListener('click', playDemo);

    app.querySelector('[data-lesson-flip]')?.addEventListener('click', () => {
        orientation = orientation === 'w' ? 'b' : 'w';
        renderBoard();
    });

    app.querySelector('[data-lesson-reset]')?.addEventListener('click', () => {
        goToStep(stepIndex);
    });

    updateStepUi();
    renderBoard();
})();
