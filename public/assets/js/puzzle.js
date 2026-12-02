(() => {
    'use strict';

    const app = document.querySelector('[data-puzzle-app]');
    if (!app) return;

    const stateEl = app.querySelector('[data-puzzle-state]');
    if (!stateEl) return;

    let data;

    try {
        data = JSON.parse(stateEl.textContent || '{}');
    } catch {
        return;
    }

    const boardHost = app.querySelector('[data-puzzle-board]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const coachEl = app.querySelector('[data-puzzle-coach]');
    const coachText = app.querySelector('[data-puzzle-coach-text]');
    const hintEl = app.querySelector('[data-puzzle-hint]');
    const hintButton = app.querySelector('[data-puzzle-hint-button]');
    const feedbackEl = app.querySelector('[data-puzzle-feedback]');
    const solutionEl = app.querySelector('[data-puzzle-solution]');
    const solutionText = app.querySelector('[data-puzzle-solution-text]');
    const lineButton = app.querySelector('[data-puzzle-line-play]');
    const lineStatus = app.querySelector('[data-puzzle-line-status]');
    const revealButton = app.querySelector('[data-puzzle-reveal]');
    const nextLink = app.querySelector('[data-puzzle-next]');
    const statusEl = app.querySelector('[data-puzzle-board-status]');

    let legalMoves = data.legalMoves || {};
    let selected = null;
    let locked = false;
    let busy = false;
    let coachTimer = null;
    let solvedBoardHtml = '';
    let solvedFirst = null;
    let lineFrames = [];
    let lineIndex = 0;
    let lineTimer = null;
    let linePlaying = false;
    let linePaused = false;
    let lineFinished = false;

    function showCoach(message, tone = '') {
        if (!coachEl || !coachText || !message) return;

        coachText.textContent = message;
        coachEl.hidden = false;
        coachEl.classList.toggle('is-error', tone === 'error');
        coachEl.classList.toggle('is-ok', tone === 'ok');

        window.clearTimeout(coachTimer);
        coachTimer = window.setTimeout(() => {
            coachEl.hidden = true;
        }, 7000);
    }

    function showFeedback(message, tone = '') {
        if (!feedbackEl) return;

        feedbackEl.hidden = false;
        feedbackEl.className = `puzzle-feedback ${tone === 'ok' ? 'is-ok' : 'is-error'}`;
        feedbackEl.textContent = message;
    }

    function boardOrientation() {
        return boardHost?.querySelector('.board-stage')?.dataset.orientation || data.side || 'w';
    }

    function squarePoint(square) {
        if (!/^[a-h][1-8]$/.test(square)) return null;

        const file = 'abcdefgh'.indexOf(square[0]);
        const rank = Number(square[1]);
        const orientation = boardOrientation();
        const column = orientation === 'b' ? 7 - file : file;
        const row = orientation === 'b' ? rank - 1 : 8 - rank;

        return { x: (column + 0.5) * 12.5, y: (row + 0.5) * 12.5 };
    }

    function drawArrow(from, to) {
        const layer = boardHost?.querySelector('[data-board-arrows]');

        if (!layer) return;

        if (!/^[a-h][1-8]$/.test(from || '') || !/^[a-h][1-8]$/.test(to || '')) {
            layer.hidden = true;
            layer.innerHTML = '';
            return;
        }

        const start = squarePoint(from);
        const end = squarePoint(to);

        if (!start || !end) return;

        const dx = end.x - start.x;
        const dy = end.y - start.y;
        const length = Math.hypot(dx, dy);

        if (length < 1) return;

        const x1 = start.x + (dx / length) * 5;
        const y1 = start.y + (dy / length) * 5;
        const x2 = end.x - (dx / length) * 7;
        const y2 = end.y - (dy / length) * 7;

        layer.hidden = false;
        layer.innerHTML = `
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <marker id="puzzle-arrow-outline" markerUnits="userSpaceOnUse" markerWidth="4" markerHeight="4" refX="3.4" refY="2" orient="auto">
                        <path d="M0,0 L4,2 L0,4 Z" fill="#f7f4ee" />
                    </marker>
                    <marker id="puzzle-arrow" markerUnits="userSpaceOnUse" markerWidth="4" markerHeight="4" refX="3.4" refY="2" orient="auto">
                        <path d="M0,0 L4,2 L0,4 Z" fill="#8a5a24" />
                    </marker>
                </defs>
                <line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="#f7f4ee" stroke-width="2.6" stroke-linecap="round" marker-end="url(#puzzle-arrow-outline)" />
                <line x1="${x1}" y1="${y1}" x2="${x2}" y2="${y2}" stroke="#8a5a24" stroke-width="1.35" stroke-linecap="round" marker-end="url(#puzzle-arrow)" />
            </svg>
        `;
    }

    function setBoardHtml(html, from, to) {
        if (!boardHost || !html) return;

        boardHost.innerHTML = html;
        drawArrow(from, to);
    }

    function renderSolutionLine(line) {
        if (!solutionText) return;

        solutionText.replaceChildren();

        if (!Array.isArray(line)) return;

        line.forEach((san) => {
            const chip = document.createElement('span');
            chip.className = 'puzzle-line-move';
            chip.textContent = san;
            solutionText.append(chip);
        });
    }

    function clearLineTimer() {
        window.clearTimeout(lineTimer);
        lineTimer = null;
    }

    function setLineButton(text) {
        if (!lineButton) return;

        lineButton.textContent = text;
        lineButton.disabled = lineFrames.length === 0;
    }

    function showSolution(line, frames, first) {
        if (!solutionEl) return;

        solutionEl.hidden = false;
        renderSolutionLine(line);
        lineFrames = Array.isArray(frames) ? frames : [];
        solvedFirst = first || null;
        lineIndex = 0;
        linePlaying = false;
        linePaused = false;
        lineFinished = false;
        clearLineTimer();
        setLineButton('Показать на доске');

        if (lineButton) {
            lineButton.hidden = lineFrames.length === 0;
        }

        if (lineStatus) {
            lineStatus.textContent = lineFrames.length ? `${lineFrames.length} ходов` : '';
        }
    }

    function resetLineBoard() {
        if (!solvedBoardHtml) return;

        setBoardHtml(solvedBoardHtml, solvedFirst?.from, solvedFirst?.to);
        lineIndex = 0;
        lineFinished = false;
        linePaused = false;

        if (lineStatus) {
            lineStatus.textContent = `${lineFrames.length} ходов`;
        }
    }

    function pauseLine() {
        if (!linePlaying || linePaused) return;

        linePaused = true;
        clearLineTimer();
        setLineButton('Продолжить');

        if (lineStatus) lineStatus.textContent = 'Пауза';
    }

    function resumeLine() {
        if (!linePlaying || !linePaused) return;

        linePaused = false;
        setLineButton('Пауза');

        if (lineStatus) lineStatus.textContent = 'Продолжение';
        lineTimer = window.setTimeout(stepLine, 800);
    }

    function stepLine() {
        if (!linePlaying || linePaused) return;

        if (lineIndex >= lineFrames.length) {
            linePlaying = false;
            lineFinished = true;
            setLineButton('Повторить');

            if (lineStatus) lineStatus.textContent = 'Продолжение показано';
            return;
        }

        const frame = lineFrames[lineIndex];
        setBoardHtml(frame.board_html, frame.from, frame.to);
        lineIndex++;

        if (lineStatus) {
            lineStatus.textContent = `Ход ${lineIndex} / ${lineFrames.length}: ${frame.san}`;
        }

        lineTimer = window.setTimeout(stepLine, 1800);
    }

    function playLine() {
        if (lineFrames.length === 0) return;

        if (linePlaying) {
            if (linePaused) {
                resumeLine();
            } else {
                pauseLine();
            }

            return;
        }

        if (lineIndex >= lineFrames.length || lineFinished) {
            resetLineBoard();
        }

        linePlaying = true;
        linePaused = false;
        lineFinished = false;
        setLineButton('Пауза');

        if (lineStatus) lineStatus.textContent = 'Продолжение';
        lineTimer = window.setTimeout(stepLine, 700);
    }

    function clearSelection() {
        selected = null;
        boardHost?.querySelectorAll('.sq.is-selected, .sq.is-hint, .sq.is-capture').forEach((square) => {
            square.classList.remove('is-selected', 'is-hint', 'is-capture');
        });
    }

    function selectSquare(square) {
        if (!legalMoves[square]) return;

        clearSelection();
        selected = square;

        const selectedNode = boardHost?.querySelector(`.sq[data-square="${square}"]`);
        selectedNode?.classList.add('is-selected');

        const targets = new Set();

        (legalMoves[square] || []).forEach((move) => {
            if (targets.has(move.to)) return;
            targets.add(move.to);

            const target = boardHost?.querySelector(`.sq[data-square="${move.to}"]`);

            if (!target) return;

            target.classList.add(target.dataset.piece ? 'is-capture' : 'is-hint');
        });

        if (statusEl) statusEl.textContent = 'Выберите поле';
    }

    function setBusy(value) {
        busy = value;
        if (hintButton) hintButton.disabled = value || locked;
        if (revealButton) revealButton.disabled = value || locked;
    }

    function applySolvedBoard(payload) {
        if (!boardHost) return;

        solvedBoardHtml = payload.board_html || '';
        solvedFirst = payload.first || null;

        if (payload.board_html) {
            setBoardHtml(payload.board_html, solvedFirst?.from, solvedFirst?.to);
        }

        locked = true;
        legalMoves = {};
        clearSelection();
        setBusy(false);

        if (hintButton) hintButton.disabled = true;
        if (revealButton) revealButton.disabled = true;

        if (statusEl) statusEl.textContent = payload.revealed ? 'Ответ показан' : 'Ход сделан';
        if (payload.next_url && nextLink) nextLink.href = payload.next_url;

        showSolution(payload.line, payload.frames, payload.first);
    }

    async function sendMove(from, to, promotion) {
        if (busy || locked) return;

        setBusy(true);

        try {
            const response = await fetch(data.moveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ from, to, promotion }),
            });
            const payload = await response.json();

            if (payload.correct) {
                showFeedback(payload.message, 'ok');
                showCoach(payload.message, 'ok');
                applySolvedBoard(payload);
                return;
            }

            showFeedback(payload.message || 'Это не лучший ход.', 'error');
            if (payload.hint) showCoach(payload.hint);
            if (statusEl) statusEl.textContent = 'Попробуйте ещё';
        } catch {
            showFeedback('Не удалось проверить ход. Попробуйте ещё раз.', 'error');
        } finally {
            setBusy(false);
        }
    }

    async function reveal() {
        if (busy || locked) return;

        setBusy(true);

        try {
            const response = await fetch(data.revealUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
            });
            const payload = await response.json();

            if (!response.ok) {
                showFeedback(payload.message || 'Не удалось показать ответ.', 'error');
                return;
            }

            showFeedback(payload.message, 'ok');
            showCoach(payload.message);
            applySolvedBoard(payload);
        } catch {
            showFeedback('Не удалось показать ответ. Попробуйте ещё раз.', 'error');
        } finally {
            setBusy(false);
        }
    }

    function handleSquare(square) {
        if (locked || busy) return;

        if (!selected) {
            selectSquare(square);
            return;
        }

        if (selected === square) {
            clearSelection();
            if (statusEl) statusEl.textContent = 'Ваш ход';
            return;
        }

        const move = (legalMoves[selected] || []).find((item) => item.to === square);

        if (move) {
            sendMove(selected, square, move.promotion);
            return;
        }

        if (legalMoves[square]) {
            selectSquare(square);
            return;
        }

        clearSelection();
        showFeedback('Так ходить нельзя. Проверьте правила фигуры.', 'error');
    }

    app.addEventListener('click', (event) => {
        const square = event.target.closest('.sq');

        if (!square || !app.contains(square)) return;

        event.preventDefault();
        handleSquare(square.dataset.square);
    });

    hintButton?.addEventListener('click', () => {
        if (!hintEl) return;

        hintEl.hidden = false;
        hintButton.disabled = true;
        if (statusEl) statusEl.textContent = 'Подсказка открыта';
        showCoach(data.hint || 'Проверьте взятия, шахи и угрозы.');
    });

    revealButton?.addEventListener('click', reveal);
    lineButton?.addEventListener('click', playLine);
})();
