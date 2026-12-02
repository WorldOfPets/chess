(() => {
    'use strict';

    const app = document.querySelector('[data-game-app]');
    if (!app) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const stateUrl = app.dataset.stateUrl;
    const loginUrl = app.dataset.loginUrl || '/login';
    const glyphs = {
        p: '♟', n: '♞', b: '♝', r: '♜', q: '♛', k: '♚',
    };
    const capturedGlyphs = {
        w: { q: '♛', r: '♜', b: '♝', n: '♞', p: '♟' },
        b: { q: '♕', r: '♖', b: '♗', n: '♘', p: '♙' },
    };
    const pieceNames = {
        p: 'пешка', n: 'конь', b: 'слон', r: 'ладья', q: 'ферзь', k: 'король',
    };
    const promotionNames = {
        q: 'Ферзь', r: 'Ладья', b: 'Слон', n: 'Конь',
    };

    const toast = (message, type = '') => window.Gambit?.toast?.(message, type) ?? console.warn(message);
    const confirmAction = (message) => window.Gambit?.confirmAction?.(message) ?? Promise.resolve(window.confirm(message));

    function extractError(data, fallback = 'Не удалось выполнить действие.') {
        if (data && data.errors) {
            const first = Object.values(data.errors)[0];
            if (Array.isArray(first) && first[0]) return first[0];
            if (typeof first === 'string') return first;
        }

        return data?.message || fallback;
    }

    class ApiError extends Error {
        constructor(message, status, data) {
            super(message);
            this.name = 'ApiError';
            this.status = status;
            this.data = data;
        }
    }

    async function fetchJson(url, options = {}) {
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(options.method && options.method !== 'GET' ? { 'X-CSRF-TOKEN': csrf } : {}),
            ...(options.headers || {}),
        };

        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            ...options,
            headers,
        });

        if (response.status === 304) return null;

        let data = null;

        try {
            data = await response.json();
        } catch {
            data = null;
        }

        if (!response.ok) {
            if (response.status === 401) {
                window.location.assign(loginUrl);
                throw new ApiError('Нужен вход.', 401, data);
            }

            throw new ApiError(extractError(data), response.status, data);
        }

        return data;
    }

    function setWaitingRoom() {
        let stopped = false;
        let timer = null;

        const label = app.querySelector('[data-waiting-label]');

        const poll = async () => {
            if (stopped) return;

            if (document.hidden) {
                timer = window.setTimeout(poll, 4000);
                return;
            }

            try {
                const data = await fetchJson(stateUrl);

                if (data.status !== 'waiting') {
                    stopped = true;
                    window.location.reload();
                    return;
                }

                if (label) label.textContent = 'ждём подключения…';
            } catch (error) {
                if (error instanceof ApiError && [401, 403, 404].includes(error.status)) {
                    stopped = true;
                    toast(error.message, 'error');
                    return;
                }
            }

            timer = window.setTimeout(poll, 2500);
        };

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !stopped) {
                window.clearTimeout(timer);
                poll();
            }
        });

        poll();
    }

    if (app.hasAttribute('data-waiting-room')) {
        setWaitingRoom();
        return;
    }

    const boardStage = app.querySelector('[data-board]');
    const boardEl = boardStage?.querySelector('.board') || null;
    const statusEl = app.querySelector('[data-game-status]');
    const statusTextEl = app.querySelector('[data-status-text]');
    const announcer = app.querySelector('[data-game-announcer]');
    const boardCaptionEl = app.querySelector('[data-board-caption]');
    const thinkingEl = app.querySelector('[data-thinking]');
    const movesEl = app.querySelector('[data-moves-list]');
    const moveCountEl = app.querySelector('[data-move-count]');
    const drawBanner = app.querySelector('[data-draw-banner]');
    const drawText = app.querySelector('[data-draw-text]');
    const readyBanner = app.querySelector('[data-ready-banner]');
    const readyText = app.querySelector('[data-ready-text]');
    const reactionToggle = app.querySelector('[data-reaction-toggle]');
    const reactionPanel = app.querySelector('[data-reaction-panel]');
    const reactionLayer = app.querySelector('[data-reaction-layer]');
    const premoveNote = app.querySelector('[data-premove-note]');
    const premoveText = app.querySelector('[data-premove-text]');
    const arrowLayer = app.querySelector('[data-board-arrows]');
    const evalBar = app.querySelector('[data-board-eval]');
    const evalFill = app.querySelector('[data-board-eval-fill]');
    const reviewBar = app.querySelector('[data-review-bar]');
    const reviewLabel = app.querySelector('[data-review-label]');
    const reviewComment = app.querySelector('[data-review-comment]');
    const reviewPrev = app.querySelector('[data-review-prev]');
    const reviewNext = app.querySelector('[data-review-next]');
    const reviewExit = app.querySelector('[data-review-exit]');
    const reviewStart = app.querySelector('[data-review-start]');
    const analysisRows = Array.from(app.querySelectorAll('[data-analysis-fen]'));
    const resultBanner = app.querySelector('[data-result-banner]');
    const resultTitle = app.querySelector('[data-result-title]');
    const resultReason = app.querySelector('[data-result-reason]');
    const resultOverlay = app.querySelector('[data-result-overlay]');
    const resultHeading = app.querySelector('[data-result-heading]');
    const resultOverlayScore = app.querySelector('[data-result-overlay-score]');
    const resultOverlaySep = app.querySelector('[data-result-overlay-sep]');
    const resultOverlayReason = app.querySelector('[data-result-overlay-reason]');
    const moveUrl = app.dataset.moveUrl;
    const botMoveUrl = app.dataset.botMoveUrl;
    const readyUrl = app.dataset.readyUrl;
    const reactionUrl = app.dataset.reactionUrl;
    const resignUrl = app.dataset.resignUrl;
    const drawOfferUrl = app.dataset.drawOfferUrl;
    const drawRespondUrl = app.dataset.drawRespondUrl;

    let state = null;
    let orientation = app.dataset.orientation === 'b' ? 'b' : 'w';
    let selected = null;
    let focusSquare = null;
    let busy = false;
    let actionBusy = false;
    let botThinking = false;
    let botAttempts = 0;
    let pollTimer = null;
    let pollInFlight = false;
    let finished = false;
    let finishNotified = false;
    let boardSignature = '';
    let lastMoveSignature = '';
    let connectionNotified = false;
    let announcedMoveCount = null;
    let announcedDrawOffer = null;
    let pendingMoveAnimation = null;
    let activeMoveAnimations = [];
    let resultDismissed = false;
    let reactionsInitialized = false;
    let reactionSending = false;
    let lastRevision = app.dataset.initialRevision || '';
    let premove = null;
    let previewingMove = false;
    let boardInitialized = false;
    let review = null;
    let reviewIndex = -1;
    const seenReactions = new Set();
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    try {
        const raw = document.querySelector('[data-game-state]')?.textContent;
        if (raw) state = JSON.parse(raw);
    } catch {
        state = null;
    }

    function isParticipant() {
        return Boolean(state?.your_side);
    }

    function isTerminalStatus(status = state?.status) {
        return status === 'finished' || status === 'aborted';
    }

    function outcomeHeadline(data = state) {
        if (!data) return 'Партия завершена';

        if (data.status === 'aborted') {
            return 'Партия отменена';
        }

        if (!data.result) {
            return 'Партия завершена';
        }

        return {
            win: 'Победа',
            loss: 'Поражение',
            draw: 'Ничья',
        }[data.outcome] || data.result_for_you || data.result_label || 'Партия завершена';
    }

    function outcomeClass(data = state) {
        if (!data) return 'is-neutral';
        if (data.status === 'aborted') return 'is-aborted';

        return {
            win: 'is-win',
            loss: 'is-loss',
            draw: 'is-draw',
        }[data.outcome] || 'is-neutral';
    }

    function resultScoreLabel(data = state) {
        if (!data?.result) return '';

        return data.result === '1/2-1/2' ? '½–½' : (data.result_label || '');
    }

    function announce(message) {
        if (!announcer || !message) return;

        announcer.textContent = message;
    }

    function pieceAt(square) {
        const position = String(state?.fen || '').split(' ')[0];

        if (!position || !/^[a-h][1-8]$/.test(square)) return null;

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
                return {
                    code: char,
                    color: char === char.toUpperCase() ? 'w' : 'b',
                    type: char.toLowerCase(),
                };
            }

            index++;
        }

        return null;
    }

    function isOwnPiece(square) {
        const piece = pieceAt(square);

        return Boolean(piece && state?.your_side && piece.color === state.your_side);
    }

    function updatePremoveNote() {
        if (!premoveNote) return;

        const visible = Boolean(premove) && state?.status === 'active';
        premoveNote.hidden = !visible;

        if (!visible || !premoveText) return;

        const promotion = premove.promotion === 'q' ? ' с превращением в ферзя' : '';
        premoveText.textContent = `Премов ${premove.from}→${premove.to}${promotion}. Отправим автоматически, когда придёт ваш ход.`;
    }

    function applyPremoveMarkers() {
        if (!boardEl) return;

        boardEl.querySelectorAll('.is-premove-from, .is-premove-to').forEach((square) => {
            square.classList.remove('is-premove-from', 'is-premove-to');
        });

        if (!premove) return;

        const piece = pieceAt(premove.from);

        if (!piece || piece.color !== state?.your_side) {
            premove = null;
            updatePremoveNote();
            toast('Премов отменён: фигура больше не на доске.', 'error');
            return;
        }

        boardEl.querySelector(`.sq[data-square="${premove.from}"]`)?.classList.add('is-premove-from');
        boardEl.querySelector(`.sq[data-square="${premove.to}"]`)?.classList.add('is-premove-to');
    }

    function clearPremove() {
        premove = null;
        applyPremoveMarkers();
        updatePremoveNote();
    }

    function previewMove(from, to, promotion = null) {
        if (!boardEl) return;

        const fromNode = boardEl.querySelector(`.sq[data-square="${from}"]`);
        const toNode = boardEl.querySelector(`.sq[data-square="${to}"]`);
        const piece = fromNode?.querySelector('.piece');

        if (!fromNode || !toNode || !piece) return;

        const fromPiece = pieceAt(from);
        const targetPiece = toNode.querySelector('.piece');

        if (fromPiece?.type === 'p' && !targetPiece && from[0] !== to[0]) {
            const capturedSquare = `${to[0]}${from[1]}`;
            boardEl.querySelector(`.sq[data-square="${capturedSquare}"] .piece`)?.remove();
        }

        targetPiece?.remove();

        if (promotion && glyphs[promotion]) {
            piece.textContent = glyphs[promotion];
        }

        piece.remove();
        toNode.appendChild(piece);

        if (fromPiece?.type === 'k' && Math.abs('abcdefgh'.indexOf(from[0]) - 'abcdefgh'.indexOf(to[0])) === 2) {
            const rank = to[1];
            const rookFrom = to[0] === 'g' ? `h${rank}` : `a${rank}`;
            const rookTo = to[0] === 'g' ? `f${rank}` : `d${rank}`;
            const rook = boardEl.querySelector(`.sq[data-square="${rookFrom}"] .piece`);

            if (rook) {
                rook.remove();
                boardEl.querySelector(`.sq[data-square="${rookTo}"]`)?.appendChild(rook);
            }
        }

        boardEl.querySelectorAll('.is-last, .is-pending').forEach((square) => {
            square.classList.remove('is-last', 'is-pending');
        });
        fromNode.classList.add('is-last');
        toNode.classList.add('is-last', 'is-pending');
        previewingMove = true;
    }

    function queuePremove(from, to) {
        if (!isOwnPiece(from) || !state?.your_side) return;

        const piece = pieceAt(from);
        const lastRank = state.your_side === 'w' ? '8' : '1';
        premove = {
            from,
            to,
            promotion: piece?.type === 'p' && to[1] === lastRank ? 'q' : null,
        };

        selected = null;
        applySelection();
        applyPremoveMarkers();
        updatePremoveNote();
        announce(`Премов ${from}—${to}.`);
    }

    function spawnReactionBubble(reaction) {
        if (!reactionLayer || !reaction?.label) return;

        const bubble = document.createElement('span');
        bubble.className = `reaction-bubble reaction-bubble-${reaction.side === 'b' ? 'black' : 'white'}`;
        bubble.textContent = reaction.label;
        bubble.dataset.reactionId = String(reaction.id);
        reactionLayer.appendChild(bubble);

        while (reactionLayer.children.length > 4) {
            reactionLayer.firstElementChild?.remove();
        }

        window.setTimeout(() => bubble.remove(), 4400);
    }

    function renderReactions() {
        const reactions = Array.isArray(state?.reactions) ? state.reactions : [];
        const initial = !reactionsInitialized;
        reactionsInitialized = true;

        reactions.forEach((reaction) => {
            if (seenReactions.has(reaction.id)) return;
            seenReactions.add(reaction.id);

            if (!initial) spawnReactionBubble(reaction);
        });
    }

    async function sendReaction(key) {
        if (!reactionUrl || reactionSending || !key) return;

        reactionSending = true;
        const buttons = reactionPanel?.querySelectorAll('[data-reaction-key]') || [];

        buttons.forEach((button) => {
            button.disabled = true;
        });

        try {
            const data = await fetchJson(reactionUrl, {
                method: 'POST',
                body: JSON.stringify({ reaction: key }),
            });

            if (data) {
                boardSignature = '';
                renderFromServer(data);
            }

            if (reactionPanel) reactionPanel.hidden = true;
            reactionToggle?.setAttribute('aria-expanded', 'false');
            reactionToggle?.focus({ preventScroll: true });
        } catch (error) {
            if (error instanceof ApiError && error.status === 419) {
                toast('Сессия истекла. Обновите страницу.', 'error');
            } else if (!(error instanceof ApiError && error.status === 401)) {
                toast(error.message || 'Не удалось отправить реакцию.', 'error');
            }
        } finally {
            reactionSending = false;

            buttons.forEach((button) => {
                button.disabled = false;
            });
        }
    }

    function initReactions() {
        if (!reactionToggle || !reactionPanel) return;

        reactionToggle.addEventListener('click', () => {
            const open = reactionPanel.hidden;

            reactionPanel.hidden = !open;
            reactionToggle.setAttribute('aria-expanded', open ? 'true' : 'false');

            if (open) {
                reactionPanel.querySelector('[data-reaction-key]')?.focus({ preventScroll: true });
            }
        });

        reactionPanel.addEventListener('click', (event) => {
            const button = event.target.closest('[data-reaction-key]');

            if (button) void sendReaction(button.dataset.reactionKey);
        });
    }

    function clearMoveGhosts() {
        activeMoveAnimations.forEach((animation) => {
            try {
                animation.cancel();
            } catch {
                // The animation may already be finished.
            }
        });
        activeMoveAnimations = [];
        boardEl?.querySelectorAll('.move-ghost').forEach((ghost) => ghost.remove());
    }

    function createMoveGhost(pieceNode, rect, boardRect, zIndex = 9) {
        const ghost = document.createElement('div');
        ghost.className = 'move-ghost';
        ghost.setAttribute('aria-hidden', 'true');
        ghost.style.left = `${rect.left - boardRect.left}px`;
        ghost.style.top = `${rect.top - boardRect.top}px`;
        ghost.style.width = `${rect.width}px`;
        ghost.style.height = `${rect.height}px`;
        ghost.style.zIndex = String(zIndex);
        ghost.style.willChange = 'transform, filter';
        ghost.appendChild(pieceNode.cloneNode(true));
        boardEl.appendChild(ghost);

        return ghost;
    }

    function trackAnimation(animation, cleanup) {
        activeMoveAnimations.push(animation);
        animation.onfinish = cleanup;
        animation.oncancel = cleanup;
    }

    function animatePiece(pieceNode, fromSquare, toSquare, options = {}) {
        if (!boardEl || !pieceNode) return;

        const fromNode = boardEl.querySelector(`.sq[data-square="${fromSquare}"]`);
        const toNode = boardEl.querySelector(`.sq[data-square="${toSquare}"]`);
        if (!fromNode || !toNode) return;

        const boardRect = boardEl.getBoundingClientRect();
        const fromRect = fromNode.getBoundingClientRect();
        const targetRect = toNode.getBoundingClientRect();
        const destinationPiece = toNode.querySelector('.piece');

        if (options.hideDestination !== false && destinationPiece) {
            destinationPiece.style.opacity = '0';
        }

        const ghost = createMoveGhost(pieceNode, fromRect, boardRect, options.zIndex ?? 9);
        const dx = targetRect.left - fromRect.left;
        const dy = targetRect.top - fromRect.top;
        const animation = ghost.animate([
            {
                transform: 'translate3d(0, 0, 0) scale(1)',
                filter: 'drop-shadow(0 3px 4px rgba(0, 0, 0, 0.18))',
            },
            {
                transform: `translate3d(${dx * 0.52}px, ${dy * 0.52 - 4}px, 0) scale(1.055)`,
                filter: 'drop-shadow(0 14px 14px rgba(0, 0, 0, 0.32))',
                offset: 0.52,
            },
            {
                transform: `translate3d(${dx}px, ${dy}px, 0) scale(1)`,
                filter: 'drop-shadow(0 2px 3px rgba(0, 0, 0, 0.14))',
            },
        ], {
            duration: options.duration ?? 380,
            easing: 'cubic-bezier(.16, 1, .3, 1)',
            fill: 'forwards',
        });

        trackAnimation(animation, () => {
            ghost.remove();

            if (destinationPiece && destinationPiece.isConnected) {
                destinationPiece.style.opacity = '';
                destinationPiece.animate([
                    { transform: 'scale(.9)', opacity: 0.35 },
                    { transform: 'scale(1)', opacity: 1 },
                ], {
                    duration: 150,
                    easing: 'cubic-bezier(.2, .9, .2, 1)',
                });
            }
        });
    }

    function fadeCapturedPiece(pieceNode, rect, boardRect) {
        if (!boardEl || !pieceNode) return;

        const ghost = createMoveGhost(pieceNode, rect, boardRect, 7);
        const animation = ghost.animate([
            { opacity: 1, transform: 'scale(1) rotate(0deg)' },
            { opacity: 0.45, transform: 'scale(.86) rotate(-5deg)', offset: 0.45 },
            { opacity: 0, transform: 'scale(.62) rotate(-12deg)' },
        ], {
            duration: 260,
            easing: 'cubic-bezier(.2, .8, .2, 1)',
            fill: 'forwards',
        });

        trackAnimation(animation, () => ghost.remove());
    }

    function captureMoveAnimation(move) {
        if (reducedMotion.matches || !move?.from || !move?.to) return null;

        const fromNode = boardEl?.querySelector(`.sq[data-square="${move.from}"]`);
        const toNode = boardEl?.querySelector(`.sq[data-square="${move.to}"]`);
        const fromPiece = fromNode?.querySelector('.piece');

        if (!fromNode || !toNode || !fromPiece) return null;

        const san = String(move.san || '');
        const snapshot = {
            move,
            piece: fromPiece.cloneNode(true),
            captured: null,
            castlingRook: null,
        };

        const targetPiece = toNode.querySelector('.piece');

        if (targetPiece) {
            snapshot.captured = {
                piece: targetPiece.cloneNode(true),
                square: move.to,
            };
        } else if (san.includes('x') && fromNode.dataset.piece === 'p') {
            const toRank = Number(move.to[1]);
            const capturedSquare = `${move.to[0]}${toRank === 6 ? 5 : 4}`;
            const capturedNode = boardEl.querySelector(`.sq[data-square="${capturedSquare}"]`);
            const capturedPiece = capturedNode?.querySelector('.piece');

            if (capturedPiece) {
                snapshot.captured = {
                    piece: capturedPiece.cloneNode(true),
                    square: capturedSquare,
                };
            }
        }

        if (san.startsWith('O-O') && move.to) {
            const kingSide = !san.startsWith('O-O-O');
            const rank = move.to[1];
            const rookFrom = `${kingSide ? 'h' : 'a'}${rank}`;
            const rookTo = `${kingSide ? 'f' : 'd'}${rank}`;
            const rookPiece = boardEl.querySelector(`.sq[data-square="${rookFrom}"] .piece`);

            if (rookPiece) {
                snapshot.castlingRook = {
                    from: rookFrom,
                    to: rookTo,
                    piece: rookPiece.cloneNode(true),
                };
            }
        }

        return snapshot;
    }

    function animateMove(snapshot) {
        if (!snapshot || !boardEl) return;

        const boardRect = boardEl.getBoundingClientRect();
        animatePiece(snapshot.piece, snapshot.move.from, snapshot.move.to, {
            zIndex: 9,
            duration: 400,
        });

        if (snapshot.captured) {
            const capturedNode = boardEl.querySelector(`.sq[data-square="${snapshot.captured.square}"]`);
            const capturedRect = capturedNode?.getBoundingClientRect();

            if (capturedRect) {
                fadeCapturedPiece(snapshot.captured.piece, capturedRect, boardRect);
            }
        }

        if (snapshot.castlingRook) {
            animatePiece(snapshot.castlingRook.piece, snapshot.castlingRook.from, snapshot.castlingRook.to, {
                zIndex: 8,
                duration: 370,
            });
        }
    }

    function squarePoint(square) {
        if (!/^[a-h][1-8]$/.test(square)) return null;

        const file = 'abcdefgh'.indexOf(square[0]);
        const rank = Number(square[1]);
        const column = orientation === 'b' ? 7 - file : file;
        const row = orientation === 'b' ? rank - 1 : 8 - rank;

        return {
            x: (column + 0.5) * 12.5,
            y: (row + 0.5) * 12.5,
        };
    }

    function reviewArrow(uci, color, width, markerId) {
        const from = squarePoint((uci || '').slice(0, 2));
        const to = squarePoint((uci || '').slice(2, 4));

        if (!from || !to) return '';

        const dx = to.x - from.x;
        const dy = to.y - from.y;
        const length = Math.hypot(dx, dy);

        if (length < 1) return '';

        const startX = from.x + (dx / length) * 5;
        const startY = from.y + (dy / length) * 5;
        const endX = to.x - (dx / length) * 7;
        const endY = to.y - (dy / length) * 7;

        return `<line x1="${startX}" y1="${startY}" x2="${endX}" y2="${endY}" stroke="${color}" stroke-width="${width}" stroke-linecap="round" marker-end="url(#${markerId})" />`;
    }

    function renderReviewOverlay() {
        if (!arrowLayer || !evalBar) return;

        if (!review) {
            arrowLayer.hidden = true;
            arrowLayer.innerHTML = '';
            evalBar.hidden = true;
            return;
        }

        arrowLayer.hidden = false;
        evalBar.hidden = review.eval === null || review.eval === undefined || review.eval === '';

        const best = review.best || '';
        const played = review.played || '';
        const arrows = [];

        if (best) {
            arrows.push(reviewArrow(best, '#e6bd73', 1.3, 'review-best'));
        }

        if (played && played !== best) {
            arrows.push(reviewArrow(played, '#f1ead9', 0.8, 'review-played'));
        }

        arrowLayer.innerHTML = `
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <defs>
                    <marker id="review-best" markerUnits="userSpaceOnUse" markerWidth="4" markerHeight="4" refX="3.4" refY="2" orient="auto">
                        <path d="M0,0 L4,2 L0,4 Z" fill="#e6bd73" />
                    </marker>
                    <marker id="review-played" markerUnits="userSpaceOnUse" markerWidth="4" markerHeight="4" refX="3.4" refY="2" orient="auto">
                        <path d="M0,0 L4,2 L0,4 Z" fill="#f1ead9" opacity="0.8" />
                    </marker>
                </defs>
                ${arrows.join('')}
            </svg>
        `;

        if (evalFill && evalBar.hidden === false) {
            const value = Math.max(-2000, Math.min(2000, Number(review.eval) || 0));
            const percent = 50 + 45 * Math.tanh(value / 600);
            evalFill.style.height = `${percent}%`;
        }
    }

    function updateReviewBar() {
        if (!reviewBar) return;

        reviewBar.hidden = !review;

        if (!review) return;

        if (reviewLabel) {
            reviewLabel.textContent = review.label || 'Просмотр позиции';
        }

        if (reviewComment) {
            reviewComment.textContent = review.comment || '';
        }

        if (reviewPrev) {
            reviewPrev.disabled = reviewIndex <= 0;
        }

        if (reviewNext) {
            reviewNext.disabled = reviewIndex < 0 || reviewIndex >= analysisRows.length - 1;
        }
    }

    function startReview(row, scroll = true) {
        const fen = row.dataset.analysisFen;

        if (!fen) return;

        reviewIndex = analysisRows.indexOf(row);
        review = {
            fen,
            best: row.dataset.analysisBest || '',
            played: row.dataset.analysisPlayed || '',
            eval: row.dataset.analysisEval ?? '',
            label: row.dataset.analysisLabel || 'Просмотр позиции',
            comment: row.dataset.analysisComment || '',
        };
        app.querySelectorAll('[data-analysis-fen].is-active').forEach((item) => {
            item.classList.remove('is-active');
        });
        row.classList.add('is-active');
        boardSignature = '';
        renderBoard(true);
        updateReviewBar();

        if (scroll) {
            boardStage?.scrollIntoView({
                behavior: reducedMotion.matches ? 'auto' : 'smooth',
                block: 'start',
            });
        }
    }

    function stepReview(direction) {
        if (!review || analysisRows.length === 0) return;

        const nextIndex = Math.max(0, Math.min(analysisRows.length - 1, reviewIndex + direction));

        if (nextIndex === reviewIndex) return;

        startReview(analysisRows[nextIndex], false);
    }

    function clearReview() {
        if (!review) return;

        review = null;
        reviewIndex = -1;
        app.querySelectorAll('[data-analysis-fen].is-active').forEach((item) => {
            item.classList.remove('is-active');
        });
        boardSignature = '';
        renderBoard(true);
        updateReviewBar();
    }

    function renderBoard(force = false) {
        if (!state || !boardStage || !boardEl) return;

        const viewing = review !== null;
        const fen = viewing && review.fen ? review.fen : state.fen;
        const focusable = !viewing && state.status === 'active' && isParticipant();
        const canInteract = focusable && Boolean(state.can_move);
        const check = viewing ? '' : state.check_square || '';
        const played = viewing ? (review.played || '') : '';
        const lastFrom = viewing ? played.slice(0, 2) : (state.last_move?.from || '');
        const lastTo = viewing ? played.slice(2, 4) : (state.last_move?.to || '');
        const reviewMove = viewing ? (review.best || '') + '|' + played : '';
        const signature = [fen, orientation, focusable ? '1' : '0', canInteract ? '1' : '0', check, lastFrom, lastTo, reviewMove].join('|');

        if (!force && signature === boardSignature) return;

        const serverRendered = !boardInitialized
            && !force
            && !viewing
            && boardStage.dataset.fen === fen
            && boardStage.dataset.orientation === orientation;

        boardInitialized = true;

        if (serverRendered) {
            boardSignature = signature;
            boardStage.dataset.interactive = canInteract ? '1' : '0';
            boardEl.querySelectorAll('.sq').forEach((square) => {
                if (!square.dataset.baseLabel) {
                    square.dataset.baseLabel = square.getAttribute('aria-label') || '';
                }
            });
            if (!viewing) applyPremoveMarkers();
            renderReviewOverlay();
            updateReviewBar();

            if (focusable) {
                setRovingFocus(focusSquare || Object.keys(state.legal_moves || {})[0] || 'e2');
            }

            return;
        }

        previewingMove = false;
        const hadFocus = boardEl.contains(document.activeElement);
        const moveSnapshot = !viewing && pendingMoveAnimation ? captureMoveAnimation(pendingMoveAnimation) : null;
        pendingMoveAnimation = null;

        clearMoveGhosts();
        boardSignature = signature;
        boardStage.dataset.orientation = orientation;
        boardStage.dataset.interactive = canInteract ? '1' : '0';
        boardStage.dataset.fen = fen;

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
                    const file = 'abcdefgh'[fileIndex];
                    const rank = 8 - rowIndex;
                    grid[`${file}${rank}`] = char;
                }

                fileIndex++;
            }
        });

        const files = orientation === 'b'
            ? ['h', 'g', 'f', 'e', 'd', 'c', 'b', 'a']
            : ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        const ranks = orientation === 'b'
            ? [1, 2, 3, 4, 5, 6, 7, 8]
            : [8, 7, 6, 5, 4, 3, 2, 1];

        const fragment = document.createDocumentFragment();

        ranks.forEach((rank) => {
            files.forEach((file) => {
                const square = `${file}${rank}`;
                const code = grid[square];
                const isWhitePiece = code && code === code.toUpperCase();
                const typeChar = code ? code.toLowerCase() : null;
                const fileIndex = 'abcdefgh'.indexOf(file);
                const isLight = (fileIndex + rank) % 2 === 0;

                const node = document.createElement(focusable ? 'button' : 'div');
                node.className = `sq ${isLight ? 'sq-light' : 'sq-dark'}`;
                node.dataset.square = square;

                if (focusable) {
                    node.type = 'button';
                } else {
                    node.setAttribute('role', 'img');
                }

                if (square === check) node.classList.add('is-check');
                if (square === lastFrom || square === lastTo) node.classList.add('is-last');

                let label = code
                    ? `${pieceNames[typeChar] || 'Фигура'}, ${square} (${isWhitePiece ? 'белые' : 'чёрные'})`
                    : `Пустая клетка ${square}`;

                if (square === check) label += ' — шах';
                if (square === lastFrom || square === lastTo) label += ' — последний ход';

                node.setAttribute('aria-label', label);
                node.dataset.baseLabel = label;

                if (code) {
                    node.dataset.piece = typeChar;
                    node.dataset.pieceColor = isWhitePiece ? 'w' : 'b';

                    const piece = document.createElement('span');
                    piece.className = `piece piece-${isWhitePiece ? 'w' : 'b'}`;
                    piece.setAttribute('aria-hidden', 'true');
                    piece.textContent = glyphs[typeChar] || '';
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
        selected = null;
        if (!viewing) applyPremoveMarkers();
        renderReviewOverlay();
        updateReviewBar();

        if (focusable) {
            setRovingFocus(focusSquare || Object.keys(state.legal_moves || {})[0] || 'e2');

            if (hadFocus) {
                boardEl.querySelector('.sq[tabindex="0"]')?.focus({ preventScroll: true });
            }
        }

        if (moveSnapshot) {
            animateMove(moveSnapshot);
        }
    }

    function setRovingFocus(square) {
        if (!boardEl) return;

        const squares = boardEl.querySelectorAll('.sq');
        squares.forEach((node) => {
            node.tabIndex = -1;
        });

        const target = boardEl.querySelector(`.sq[data-square="${square}"]`) || squares[0];

        if (target) {
            target.tabIndex = 0;
            focusSquare = target.dataset.square;
        }
    }

    function onBoardKeydown(event) {
        if (review || !state?.can_move || !boardEl) return;

        const node = event.target.closest('.sq');
        if (!node || !boardEl.contains(node)) return;

        if (event.key === 'Escape') {
            clearSelection();
            return;
        }

        const files = orientation === 'b'
            ? ['h', 'g', 'f', 'e', 'd', 'c', 'b', 'a']
            : ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];
        const ranks = orientation === 'b'
            ? [1, 2, 3, 4, 5, 6, 7, 8]
            : [8, 7, 6, 5, 4, 3, 2, 1];

        const square = node.dataset.square;
        let fileIndex = files.indexOf(square[0]);
        let rankIndex = ranks.indexOf(Number(square[1]));

        if (fileIndex === -1 || rankIndex === -1) return;

        if (event.key === 'ArrowLeft') fileIndex = Math.max(0, fileIndex - 1);
        else if (event.key === 'ArrowRight') fileIndex = Math.min(7, fileIndex + 1);
        else if (event.key === 'ArrowUp') rankIndex = Math.max(0, rankIndex - 1);
        else if (event.key === 'ArrowDown') rankIndex = Math.min(7, rankIndex + 1);
        else return;

        event.preventDefault();

        const nextSquare = `${files[fileIndex]}${ranks[rankIndex]}`;
        const next = boardEl.querySelector(`.sq[data-square="${nextSquare}"]`);

        if (!next) return;

        squaresRoving(node, next);
        next.focus();
        focusSquare = nextSquare;
    }

    function squaresRoving(current, next) {
        current.tabIndex = -1;
        next.tabIndex = 0;
    }

    function applySelection() {
        if (!boardEl) return;

        boardEl.querySelectorAll('.sq').forEach((square) => {
            square.classList.remove('is-selected', 'is-hint', 'is-capture');

            if (square.dataset.baseLabel) {
                square.setAttribute('aria-label', square.dataset.baseLabel);
            }
        });

        if (!selected) return;

        if (state?.can_move && state.legal_moves?.[selected]) {
            const selectedNode = boardEl.querySelector(`.sq[data-square="${selected}"]`);
            selectedNode?.classList.add('is-selected');
            selectedNode?.setAttribute('aria-label', `${selectedNode.dataset.baseLabel || ''} — выбрано`);

            state.legal_moves[selected].forEach((move) => {
                const target = boardEl.querySelector(`.sq[data-square="${move.to}"]`);
                if (!target) return;

                if (target.dataset.piece) {
                    target.classList.add('is-capture');
                    target.setAttribute('aria-label', `${target.dataset.baseLabel || ''} — взятие`);
                } else {
                    target.classList.add('is-hint');
                    target.setAttribute('aria-label', `${target.dataset.baseLabel || ''} — доступный ход`);
                }
            });

            return;
        }

        if (state?.status === 'active' && isParticipant() && !state.can_move) {
            const selectedNode = boardEl.querySelector(`.sq[data-square="${selected}"]`);

            if (!selectedNode) return;

            selectedNode.classList.add('is-selected');
            selectedNode.setAttribute('aria-label', `${selectedNode.dataset.baseLabel || ''} — выбран для премова`);
        }
    }

    function reorderPlayerCards() {
        const boardArea = app.querySelector('.board-area');
        if (!boardArea) return;

        const topSide = orientation === 'w' ? 'b' : 'w';
        const bottomSide = topSide === 'w' ? 'b' : 'w';
        const topCard = app.querySelector(`[data-player="${topSide}"]`);
        const bottomCard = app.querySelector(`[data-player="${bottomSide}"]`);

        if (!topCard || !bottomCard || topCard === bottomCard) return;

        boardArea.before(topCard);
        boardArea.after(bottomCard);
    }

    function clearSelection() {
        selected = null;
        applySelection();
    }

    function selectSquare(square) {
        selected = square;
        applySelection();
    }

    function onBoardClick(event) {
        if (review || !state || busy || state.status !== 'active') return;

        const square = event.target.closest('.sq');
        if (!square || !boardEl?.contains(square)) return;

        const name = square.dataset.square;
        focusSquare = name;
        setRovingFocus(name);

        if (!state.can_move) {
            if (!isParticipant()) return;

            if (selected === name) {
                clearSelection();
                return;
            }

            if (selected) {
                if (isOwnPiece(name)) {
                    selectSquare(name);
                } else {
                    queuePremove(selected, name);
                }

                return;
            }

            if (isOwnPiece(name)) {
                selectSquare(name);
            } else {
                clearSelection();
            }

            return;
        }

        if (selected === name) {
            clearSelection();
            return;
        }

        if (selected && state.legal_moves?.[selected]?.some((move) => move.to === name)) {
            void handleTarget(selected, name);
            return;
        }

        if (state.legal_moves?.[name]) {
            selectSquare(name);
        } else {
            clearSelection();
        }
    }

    async function handleTarget(from, to) {
        const candidates = (state.legal_moves?.[from] || []).filter((move) => move.to === to);
        if (candidates.length === 0) return;

        const promotion = candidates.find((move) => move.promotion);

        if (promotion) {
            const piece = await askPromotion();
            if (!piece) return;
            await submitMove(from, to, piece);
            return;
        }

        await submitMove(from, to, null);
    }

    function askPromotion() {
        return new Promise((resolve) => {
            const dialog = document.createElement('dialog');
            dialog.className = 'dialog';
            dialog.setAttribute('aria-labelledby', 'promotion-title');

            const card = document.createElement('div');
            card.className = 'dialog-card';

            const title = document.createElement('h2');
            title.id = 'promotion-title';
            title.textContent = 'Превращение пешки';
            card.appendChild(title);

            const text = document.createElement('p');
            text.textContent = 'Выберите фигуру, в которую превратится пешка.';
            card.appendChild(text);

            const grid = document.createElement('div');
            grid.style.display = 'grid';
            grid.style.gridTemplateColumns = 'repeat(4, 1fr)';
            grid.style.gap = '8px';
            grid.style.marginTop = '20px';

            let resolved = false;

            Object.keys(promotionNames).forEach((key) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-outline';
                button.style.flexDirection = 'column';
                button.style.minHeight = '70px';
                button.innerHTML = `<span style="font-size:24px;line-height:1;" aria-hidden="true">${glyphs[key]}</span><span style="font-size:10px;">${promotionNames[key]}</span>`;

                button.addEventListener('click', () => {
                    resolved = true;
                    dialog.close();
                    resolve(key);
                });

                grid.appendChild(button);
            });

            card.appendChild(grid);
            dialog.appendChild(card);
            document.body.appendChild(dialog);

            dialog.addEventListener('close', () => {
                if (!resolved) resolve(null);
                dialog.remove();
            });

            dialog.showModal();
        });
    }

    function setThinking(visible) {
        if (!thinkingEl) return;
        thinkingEl.hidden = !visible;
    }

    function setBusy(value) {
        busy = value;
        app.classList.toggle('is-busy', value);

        app.querySelectorAll('[data-action="offer-draw"], [data-action="resign"], [data-action="accept-draw"], [data-action="decline-draw"]').forEach((button) => {
            if (value) {
                button.setAttribute('disabled', 'disabled');
            } else {
                button.removeAttribute('disabled');
            }
        });
    }

    function formatClock(ms) {
        const value = Math.max(0, Math.floor(ms));

        if (value < 10000) {
            const tenths = Math.floor(value / 100) / 10;
            return `0:${tenths.toFixed(1).padStart(4, '0')}`;
        }

        const totalSeconds = Math.floor(value / 1000);
        const minutes = Math.floor(totalSeconds / 60);
        const seconds = totalSeconds % 60;

        return `${minutes}:${String(seconds).padStart(2, '0')}`;
    }

    function tickClocks() {
        if (!state) return;

        let elapsed = 0;

        if (state.status === 'active' && state.server_now) {
            elapsed = Math.max(0, Date.now() - Date.parse(state.server_now));
        }

        ['w', 'b'].forEach((side) => {
            const clock = app.querySelector(`[data-clock="${side}"]`);
            if (!clock) return;

            let time = Number(state[side === 'w' ? 'white' : 'black']?.time_ms ?? 0);

            if (state.status === 'active' && state.turn === side) {
                time = Math.max(0, time - elapsed);
            }

            const text = formatClock(time);
            const low = state.status === 'active' && time > 0 && time < 10000;
            if (clock.textContent.trim() !== text) clock.textContent = text;
            clock.setAttribute('aria-label', `Время: ${text}${low ? ', мало времени' : ''}`);
            clock.classList.toggle('is-low', low);
        });
    }

    function renderMoves() {
        if (!movesEl || !state) return;

        const moves = state.moves || [];
        const signature = `${state.move_count}:${moves.join('|')}`;

        if (signature === lastMoveSignature) return;
        lastMoveSignature = signature;

        movesEl.replaceChildren();

        if (moves.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'moves-empty';
            empty.textContent = 'Ходов пока нет. Белые начинают.';
            movesEl.appendChild(empty);
        } else {
            const lastIndex = moves.length - 1;

            for (let index = 0; index < moves.length; index += 2) {
                const row = document.createElement('div');
                row.className = 'move-row';

                const number = document.createElement('span');
                number.className = 'move-no';
                number.textContent = `${Math.floor(index / 2) + 1}.`;
                row.appendChild(number);

                const white = document.createElement('span');
                white.className = `move-san ${lastIndex === index ? 'is-last' : ''}`;
                white.textContent = moves[index];
                row.appendChild(white);

                const black = document.createElement('span');
                black.className = `move-san ${lastIndex === index + 1 ? 'is-last' : ''}`;
                black.textContent = moves[index + 1] ?? '';
                row.appendChild(black);

                movesEl.appendChild(row);
            }

            if (reducedMotion.matches) {
                movesEl.scrollTop = movesEl.scrollHeight;
            } else {
                movesEl.scrollTo({ top: movesEl.scrollHeight, behavior: 'smooth' });
            }
        }

        if (moveCountEl) {
            moveCountEl.textContent = `Ходов: ${moves.length}`;
        }
    }

    function renderStatus() {
        if (!state || !statusEl || !statusTextEl) return;

        const active = state.status === 'active';
        const myTurn = active && isParticipant() && state.turn === state.your_side;
        const botTurnNow = active && state.auto_bot_side && state.turn === state.auto_bot_side;

        let text = state.status === 'finished' ? outcomeHeadline() : 'Партия завершена';
        let caption = state.status === 'finished' ? outcomeHeadline() : 'Партия завершена';

        if (state.status === 'aborted') {
            text = 'Партия отменена';
            caption = 'Партия отменена';
        } else if (state.status === 'waiting' && state.is_tournament) {
            text = 'Ожидание подтверждения игроков';
            caption = 'Партия начнётся после подтверждения';
        } else if (state.status === 'waiting') {
            text = 'Ожидаем соперника';
            caption = 'Ожидаем соперника';
        } else if (active) {
            if (!isParticipant()) {
                text = 'Идёт партия · вы наблюдаете';
                caption = 'Наблюдение за партией';
            } else if (myTurn) {
                text = 'Ваш ход';
                caption = 'Ваш ход — выберите фигуру';
            } else if (botTurnNow) {
                text = 'Бот думает';
                caption = 'Бот обдумывает ход';
            } else if (premove) {
                text = `Премов ${premove.from}→${premove.to}`;
                caption = 'Премов отправится автоматически';
            } else {
                text = 'Ход соперника';
                caption = 'Ход соперника';
            }
        }

        if (stateTextDifferent(statusTextEl.textContent, text)) statusTextEl.textContent = text;
        if (boardCaptionEl && boardCaptionEl.textContent.trim() !== caption) boardCaptionEl.textContent = caption;

        statusEl.classList.toggle('is-live', active);
        statusEl.classList.toggle('is-finished', !active);
        setThinking(Boolean(active && botTurnNow && isParticipant()));
    }

    function stateTextDifferent(nodeText, text) {
        return String(nodeText || '').trim() !== text;
    }

    function renderPlayers() {
        if (!state) return;

        ['w', 'b'].forEach((side) => {
            const card = app.querySelector(`[data-player="${side}"]`);
            if (!card) return;
            card.classList.toggle('is-turn', state.status === 'active' && state.turn === side);

            const captured = side === 'w' ? state.captured_by_white : state.captured_by_black;
            const glyphMap = capturedGlyphs[side];
            let capturedText = '';

            ['q', 'r', 'b', 'n', 'p'].forEach((type) => {
                capturedText += (glyphMap[type] || '').repeat(Math.max(0, Number(captured?.[type] || 0)));
            });

            const holder = card.querySelector(`[data-captured="${side}"]`);
            const pieces = card.querySelector('[data-captured-pieces]');
            const score = card.querySelector('[data-captured-score]');
            const balance = Number(state.material_balance || 0);
            const advantage = side === 'w' ? balance : -balance;

            if (pieces) pieces.textContent = capturedText;
            if (holder) {
                holder.classList.toggle('has-pieces', capturedText !== '');
                holder.setAttribute('aria-label', `Взятые фигуры: ${capturedText || 'нет'}`);
            }
            if (score) {
                score.textContent = advantage > 0 ? `+${advantage}` : '';
                score.classList.toggle('is-plus', advantage > 0);
            }
        });
    }

    function renderReady() {
        if (!readyBanner || !state) return;

        const waiting = state.status === 'waiting' && state.is_tournament;
        readyBanner.classList.toggle('is-visible', waiting);

        if (!waiting) return;

        if (readyText) {
            if (!isParticipant()) {
                readyText.textContent = 'Партия начнётся после подтверждения обоих игроков.';
            } else if (state.ready_for_you) {
                readyText.textContent = 'Вы готовы. Ждём соперника.';
            } else {
                readyText.textContent = 'Подтвердите готовность, чтобы начать партию.';
            }
        }

        const readyButton = readyBanner.querySelector('[data-action="ready"]');
        if (readyButton) readyButton.hidden = !state.can_ready;
    }

    function renderDrawBanner() {
        if (!drawBanner || !state) return;

        const opponentOffer = state.draw_offer_by && isParticipant() && state.draw_offer_by !== state.your_side;
        const myOffer = state.draw_offer_by && isParticipant() && state.draw_offer_by === state.your_side;
        const visible = state.status === 'active' && Boolean(state.draw_offer_by) && isParticipant();

        drawBanner.classList.toggle('is-visible', visible);

        if (drawText) {
            if (opponentOffer) {
                drawText.textContent = 'Соперник предлагает ничью.';
            } else if (myOffer) {
                drawText.textContent = 'Вы предложили ничью. Ждём ответа соперника.';
            }
        }

        const accept = drawBanner.querySelector('[data-action="accept-draw"]');
        const decline = drawBanner.querySelector('[data-action="decline-draw"]');

        if (accept) accept.hidden = !opponentOffer;
        if (decline) decline.hidden = !opponentOffer;

        if (visible && state.draw_offer_by !== announcedDrawOffer) {
            announcedDrawOffer = state.draw_offer_by;
            announce(opponentOffer ? 'Соперник предлагает ничью.' : 'Вы предложили ничью.');
        }

        if (!visible) announcedDrawOffer = null;
    }

    function renderResult() {
        if (!state) return;

        const complete = state.status === 'finished' || state.status === 'aborted';
        const outcomeClasses = ['is-win', 'is-loss', 'is-draw', 'is-aborted', 'is-neutral'];

        [resultBanner, resultOverlay].forEach((element) => {
            element?.classList.remove('is-visible', ...outcomeClasses);
        });

        if (!complete) return;

        const headline = outcomeHeadline();
        const reason = state.reason_label || 'Партия завершена';
        const className = outcomeClass();

        if (resultTitle) resultTitle.textContent = headline;
        if (resultReason) resultReason.textContent = reason;
        if (resultHeading) resultHeading.textContent = headline;
        if (resultOverlayReason) resultOverlayReason.textContent = reason;

        if (resultOverlayScore) {
            resultOverlayScore.textContent = resultScoreLabel();
            resultOverlayScore.hidden = state.status === 'aborted' || !state.result;
        }

        if (resultOverlaySep) {
            resultOverlaySep.hidden = state.status === 'aborted' || !state.result || !state.reason_label;
        }

        resultBanner?.classList.add('is-visible', className);

        if (resultOverlay && !resultDismissed) {
            resultOverlay.classList.add('is-visible', className);
        }
    }

    function renderActions() {
        if (!state) return;

        const active = state.status === 'active';

        const offer = app.querySelector('[data-action="offer-draw"]');
        if (offer) offer.hidden = !(active && state.can_offer_draw);

        const resign = app.querySelector('[data-action="resign"]');
        if (resign) resign.hidden = !(active && state.can_resign);
    }

    function renderAll(forceBoard = false) {
        if (!state) return;

        const wasFinished = finished;
        finished = isTerminalStatus();

        renderBoard(forceBoard);
        renderPlayers();
        renderMoves();
        renderStatus();
        renderReady();
        renderDrawBanner();
        renderResult();
        renderActions();
        renderReactions();
        updatePremoveNote();
        tickClocks();

        if (finished && !wasFinished) {
            window.clearTimeout(pollTimer);
            clearPremove();
        }
    }

    function renderFromServer(data, options = {}) {
        if (!data) return;

        const previousStatus = state?.status;
        const previousMoveCount = state?.move_count;

        if (
            previousMoveCount !== null
            && previousMoveCount !== undefined
            && data.move_count > previousMoveCount
            && data.last_move
        ) {
            pendingMoveAnimation = { ...data.last_move };
        }

        state = data;
        app.dataset.initialRevision = data.revision;
        lastRevision = data.revision || lastRevision;

        try {
            renderAll(Boolean(options.forceBoard));
        } finally {
            pendingMoveAnimation = null;
        }

        if (previousStatus === 'active' && state.status === 'finished') {
            window.clearTimeout(pollTimer);
        }

        let resultAnnounced = false;

        if (announcedMoveCount === null) {
            announcedMoveCount = data.move_count;
        } else if (data.move_count > announcedMoveCount) {
            let message = `Ход: ${data.moves[data.moves.length - 1]}.`;

            if (data.check_square) message += ' Шах.';

            if (data.status === 'finished') {
                message += ` ${outcomeHeadline(data)}.`;
                resultAnnounced = true;
            } else if (data.can_move) {
                message += ' Ваш ход.';
            }

            announce(message);
            announcedMoveCount = data.move_count;
        }

        if (previousStatus === 'active' && state.status === 'finished' && !finishNotified) {
            finishNotified = true;
            toast(`${outcomeHeadline()}${state.reason_label ? ' · ' + state.reason_label : ''}`);

            if (!resultAnnounced) {
                announce(`${outcomeHeadline()}. ${state.reason_label || ''}`.trim());
            }
        }

        if (previousStatus === 'active'
            && state.status === 'active'
            && previousMoveCount === state.move_count
            && state.check_square) {
            announce('Шах вашему королю.');
        }

        if (state.status === 'active') {
            if (premove && state.can_move) {
                const queued = premove;
                premove = null;
                applyPremoveMarkers();
                updatePremoveNote();
                window.setTimeout(() => {
                    void submitMove(queued.from, queued.to, queued.promotion, true);
                }, 0);
            } else {
                maybeBotMove();
            }
        }
    }

    async function submitMove(from, to, promotion, isPremove = false) {
        if (!moveUrl || busy) return;

        setBusy(true);
        previewMove(from, to, promotion);

        try {
            const data = await fetchJson(moveUrl, {
                method: 'POST',
                body: JSON.stringify({ from, to, promotion }),
            });

            selected = null;
            boardSignature = '';
            renderFromServer(data, { forceBoard: true });
            schedulePoll(150);
        } catch (error) {
            if (previewingMove) {
                previewingMove = false;
                boardSignature = '';
                renderBoard(true);
            }

            if (isPremove) {
                clearPremove();
            }

            if (error instanceof ApiError && error.status === 419) {
                toast('Сессия истекла. Обновите страницу.', 'error');
            } else if (error instanceof ApiError && error.status === 401) {
                return;
            } else if (isPremove) {
                toast(`Премов не принят: ${error.message || 'ход невозможен'}.`, 'error');
            } else {
                toast(error.message || 'Ход не принят.', 'error');
            }
        } finally {
            setBusy(false);
        }
    }

    function maybeBotMove() {
        const autoBotSide = state?.auto_bot_side || null;

        if (!autoBotSide || !botMoveUrl || !state || state.status !== 'active') return;
        if (!isParticipant() || state.turn !== autoBotSide || botThinking) return;

        botThinking = true;
        setThinking(true);

        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 20000);

        fetchJson(botMoveUrl, {
            method: 'POST',
            body: JSON.stringify({}),
            signal: controller.signal,
        })
            .then((data) => {
                botAttempts = 0;
                botThinking = false;
                boardSignature = '';
                renderFromServer(data, { forceBoard: true });
                schedulePoll(150);
            })
            .catch((error) => {
                botThinking = false;
                setThinking(false);

                if (error.name === 'AbortError') {
                    toast('Бот отвечает слишком долго. Попробуем ещё раз.', 'error');
                } else if (error instanceof ApiError && error.status === 401) {
                    return;
                } else {
                    toast(error.message || 'Бот не смог сделать ход.', 'error');
                }

                botAttempts++;

                if (state?.status === 'active' && botAttempts < 3) {
                    window.setTimeout(() => {
                        maybeBotMoveSoon();
                    }, 1800);
                }
            })
            .finally(() => {
                window.clearTimeout(timeout);
            });
    }

    function maybeBotMoveSoon() {
        botThinking = false;
        maybeBotMove();
    }

    function schedulePoll(delay = 2000) {
        window.clearTimeout(pollTimer);
        if (finished || !stateUrl) return;

        pollTimer = window.setTimeout(poll, delay);
    }

    function statePollUrl(longPoll = false) {
        const url = new URL(stateUrl, window.location.origin);

        if (lastRevision) url.searchParams.set('since', lastRevision);
        if (longPoll) url.searchParams.set('wait', '8');

        return url.toString();
    }

    async function poll() {
        if (finished) return;

        if (document.hidden) {
            schedulePoll(4000);
            return;
        }

        if (pollInFlight) {
            schedulePoll(1200);
            return;
        }

        pollInFlight = true;

        const longPoll = Boolean(
            state?.status === 'active'
            && state?.your_side
            && !state?.can_move
            && lastRevision
            && !finished
            && !document.hidden
        );
        const startedAt = performance.now();
        let requestTimeout = null;

        try {
            const controller = new AbortController();
            requestTimeout = window.setTimeout(
                () => controller.abort(),
                longPoll ? 12000 : 8000,
            );

            const data = await fetchJson(statePollUrl(longPoll), {
                signal: controller.signal,
            });
            connectionNotified = false;

            if (data) {
                renderFromServer(data);
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                if (error instanceof ApiError && error.status === 401) return;
                if (error instanceof ApiError && [403, 404].includes(error.status)) {
                    finished = true;
                    toast(error.message, 'error');
                    return;
                }

                if (!connectionNotified) {
                    connectionNotified = true;
                    toast('Нет связи с партией. Пробуем восстановить…', 'error');
                }
            }
        } finally {
            window.clearTimeout(requestTimeout);
            pollInFlight = false;

            const elapsed = performance.now() - startedAt;
            const waitingForOpponent = Boolean(
                state?.status === 'active'
                && state?.your_side
                && !state?.can_move
                && lastRevision
                && !finished
            );

            let delay = 1800;

            if (finished || isTerminalStatus()) {
                delay = 10000;
            } else if (document.hidden) {
                delay = 4000;
            } else if (state?.can_move) {
                delay = 1200;
            } else if (waitingForOpponent) {
                delay = longPoll && elapsed > 1000 ? 120 : 800;
            }

            schedulePoll(delay);
        }
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !finished) {
            window.clearTimeout(pollTimer);
            void poll();
        }
    });

    async function postAction(url, body = {}) {
        if (!url || actionBusy) return null;

        actionBusy = true;

        try {
            const data = await fetchJson(url, {
                method: 'POST',
                body: JSON.stringify(body),
            });

            boardSignature = '';
            renderFromServer(data, { forceBoard: true });
            return data;
        } catch (error) {
            if (error instanceof ApiError && error.status === 419) {
                toast('Сессия истекла. Обновите страницу.', 'error');
            } else if (!(error instanceof ApiError && error.status === 401)) {
                toast(error.message || 'Не удалось выполнить действие.', 'error');
            }

            return null;
        } finally {
            actionBusy = false;
        }
    }

    if (boardEl) {
        boardEl.addEventListener('click', onBoardClick);
        boardEl.addEventListener('keydown', onBoardKeydown);
    }

    initReactions();

    app.addEventListener('click', (event) => {
        const row = event.target.closest('[data-analysis-fen]');

        if (row) {
            event.preventDefault();
            startReview(row);
        }
    });

    reviewExit?.addEventListener('click', clearReview);
    reviewPrev?.addEventListener('click', () => stepReview(-1));
    reviewNext?.addEventListener('click', () => stepReview(1));

    if (analysisRows.length > 0 && reviewStart) {
        reviewStart.hidden = false;
        reviewStart.addEventListener('click', () => startReview(analysisRows[0]));
    }

    app.querySelector('[data-premove-clear]')?.addEventListener('click', () => {
        clearPremove();
        clearSelection();
    });

    document.addEventListener('keydown', (event) => {
        if (document.querySelector('dialog[open]')) return;

        if (event.key === 'Escape') {
            if (review) {
                clearReview();
                return;
            }

            if (premove) {
                clearPremove();
                clearSelection();
            }

            return;
        }

        if (!review || event.ctrlKey || event.metaKey || event.altKey) return;

        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            if (event.target instanceof Element && event.target.closest('input, textarea, select')) return;

            event.preventDefault();
            stepReview(event.key === 'ArrowLeft' ? -1 : 1);
        }
    });

    const boardArea = app.querySelector('.board-area');
    const fullscreenButton = app.querySelector('[data-board-fullscreen]');
    const fullscreenExit = app.querySelector('[data-board-fullscreen-exit]');
    const fullscreenLabel = app.querySelector('[data-fullscreen-label]');

    if (fullscreenButton && boardArea?.requestFullscreen && document.fullscreenEnabled) {
        fullscreenButton.hidden = false;

        const updateFullscreenLabel = () => {
            const active = document.fullscreenElement === boardArea;

            if (fullscreenLabel) {
                fullscreenLabel.textContent = active ? 'Свернуть доску' : 'На весь экран';
            }

            if (fullscreenExit) fullscreenExit.hidden = !active;

            fullscreenButton.setAttribute(
                'aria-label',
                active ? 'Свернуть доску' : 'Открыть доску на весь экран',
            );
        };

        const toggleFullscreen = async () => {
            if (document.fullscreenElement === boardArea) {
                await document.exitFullscreen();
            } else {
                await boardArea.requestFullscreen();
            }
        };

        fullscreenButton.addEventListener('click', toggleFullscreen);
        fullscreenExit?.addEventListener('click', toggleFullscreen);

        document.addEventListener('fullscreenchange', () => {
            updateFullscreenLabel();

            if (document.fullscreenElement === boardArea) {
                boardSignature = '';
                renderBoard(true);
            }
        });

        updateFullscreenLabel();
    }

    app.querySelector('[data-flip-board]')?.addEventListener('click', () => {
        orientation = orientation === 'w' ? 'b' : 'w';
        renderBoard(true);
        reorderPlayerCards();
        announce(orientation === 'w'
            ? 'Доска перевёрнута: белые снизу.'
            : 'Доска перевёрнута: чёрные снизу.');
    });

    app.querySelector('[data-action="ready"]')?.addEventListener('click', async () => {
        await postAction(readyUrl);
    });

    app.querySelector('[data-action="resign"]')?.addEventListener('click', async () => {
        const ok = await confirmAction('Сдаться? Партия сразу завершится поражением.');
        if (!ok) return;
        await postAction(resignUrl);
    });

    app.querySelector('[data-action="offer-draw"]')?.addEventListener('click', async () => {
        const ok = await confirmAction('Предложить ничью? Соперник может принять или отклонить.');
        if (!ok) return;
        await postAction(drawOfferUrl);
    });

    app.querySelector('[data-action="accept-draw"]')?.addEventListener('click', async () => {
        await postAction(drawRespondUrl, { accept: true });
    });

    app.querySelector('[data-action="decline-draw"]')?.addEventListener('click', async () => {
        await postAction(drawRespondUrl, { accept: false });
    });

    app.querySelector('[data-result-dismiss]')?.addEventListener('click', () => {
        resultDismissed = true;
        resultOverlay?.classList.remove('is-visible');
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !resultOverlay?.classList.contains('is-visible')) return;

        resultDismissed = true;
        resultOverlay.classList.remove('is-visible');
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && state && !isTerminalStatus()) {
            window.clearTimeout(pollTimer);
            poll();
        }
    });

    async function init() {
        if (!state) {
            try {
                state = await fetchJson(stateUrl);
            } catch (error) {
                toast(error.message || 'Не удалось загрузить партию.', 'error');
                return;
            }
        }

        announcedMoveCount = state.move_count;
        lastRevision = lastRevision || state.revision || '';
        resultDismissed = isTerminalStatus();
        renderAll(false);

        window.setInterval(tickClocks, 100);

        if (!isTerminalStatus()) {
            schedulePoll(1500);
            maybeBotMove();
        }
    }

    void init();
})();
