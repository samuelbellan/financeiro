// Widget flutuante do cronômetro (Document Picture-in-Picture, Chrome/Edge no PC).
// widgetView() é lógica pura (testada em tests/js/estudos/widget.test.js); createWidget() cuida da janela.
// O relógio roda dentro da janela do widget: ela fica visível, então o Chrome não desacelera o timer
// mesmo com o app minimizado.

import {
    buildDaily, dayBounds, dayStats, formatDuration, isReforcoSession, lastStopped,
    reforcoAlertStage, reforcoLimitMinutes, restAlertStage, restMaxGapMs, studyDayOf, studyTypeName, toMs,
} from './metrics.js';

// Altura útil do conteúdo; o Chrome desconta ~56 px da altura pedida para a própria barra da janela.
const SIZE = { width: 260, height: 112 };
const WINDOW_CHROME_HEIGHT = 56;
const HINT_EXTRA_HEIGHT = 34;

export const widgetSupported = () => typeof window !== 'undefined' && 'documentPictureInPicture' in window;

/**
 * O que o widget mostra no instante nowMs.
 * mode: 'running' (sessão aberta), 'rest' (até 6h depois da última sessão do cronômetro) ou 'idle'.
 * resumeId: matéria que o "Retomar" inicia; null se a última foi arquivada/excluída (o botão vira "Abrir app").
 * restLimitMs/alert: duração do descanso configurada e o estágio do aviso ('none', 'soon', 'due', 'over').
 * Com descanso configurado, a pausa deixa de ser descanso 3 min depois do tempo (vira 'idle').
 */
export function widgetView({ sessions, subjects, settings }, nowMs) {
    const live = sessions.filter((s) => !s.deleted_at);
    const day = studyDayOf(nowMs, settings);
    const [dayStart] = dayBounds(day, settings);
    const stats = dayStats(buildDaily(live.filter((s) => !s.fim || toMs(s.fim) > dayStart), settings, nowMs), day);
    const todayMs = stats.totalMs;
    const subjectOf = (id) => subjects.find((x) => x.id === id) ?? null;
    const subjectTodayOf = (session) => {
        if (!session) return null;
        if (session.tipo) return stats.bySubjectType[session.subject_id]?.[session.tipo] ?? 0;
        return stats.bySubject[session.subject_id] ?? 0;
    };

    const running = live.find((s) => !s.fim);
    if (running) {
        const isRef = isReforcoSession(running);
        const reforcoGrau = running.reforco_grau ?? settings?.reforco_padrao_grau ?? 'medio';
        const reforcoLimitMin = isRef ? (running.reforco_limite_min ?? reforcoLimitMinutes(settings, reforcoGrau)) : null;
        const sessionMs = nowMs - toMs(running.inicio);
        const reforcoAlert = reforcoLimitMin ? reforcoAlertStage(sessionMs, reforcoLimitMin) : 'none';
        const studyType = running.tipo ? studyTypeName(running.tipo) : null;
        return {
            mode: 'running',
            subject: subjectOf(running.subject_id),
            subjectId: running.subject_id,
            studyType,
            sessionMs,
            subjectTodayMs: subjectTodayOf(running),
            todayMs,
            isReforco: isRef,
            reforcoGrau,
            reforcoLimitMin,
            reforcoAlert,
        };
    }

    let last = null;
    for (const s of live) {
        if (s.origem === 'timer' && (!last || toMs(s.fim) > toMs(last.fim))) last = s;
    }
    const subject = last ? subjectOf(last.subject_id) : null;
    const resumeId = subject && !subject.deleted_at && !subject.arquivada_em ? subject.id : null;
    const rest = lastStopped(live, nowMs, restMaxGapMs(settings));
    const restMs = rest?.sinceMs ?? null;
    const restSession = rest?.session ?? null;
    const studyType = restSession?.tipo ? studyTypeName(restSession.tipo) : null;
    return {
        mode: rest ? 'rest' : 'idle',
        subject,
        subjectId: last?.subject_id ?? null,
        studyType,
        restMs,
        restLimitMs: settings.descanso_min ? settings.descanso_min * 60_000 : null,
        alert: rest ? restAlertStage(restMs, settings.descanso_min) : 'none',
        subjectTodayMs: subjectTodayOf(restSession),
        todayMs,
        resumeId,
    };
}

const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/**
 * @param {{ getState: () => object, onToggle: (subjectId: string) => void, onClose?: () => void,
 *   onTick?: () => void, onInteract?: () => void }} options
 * onTick roda a cada segundo pelo relógio do widget (confiável mesmo com o app minimizado);
 * onInteract, a cada clique dentro do widget.
 */
export function createWidget({ getState, onToggle, onClose, onTick, onInteract }) {
    let win = null;
    let opening = null;
    let shapeKey = null;

    function shape(view, hint) {
        const color = view.mode === 'running' ? (view.subject?.cor ?? '#888') : 'var(--muted)';
        let name = view.mode === 'running'
            ? (view.subject?.nome ?? 'Matéria')
            : (view.mode === 'rest' ? `Descanso${view.restLimitMs ? ` · ${view.restLimitMs / 60_000} min` : ''}` : 'Pronto para estudar');
        if (view.mode === 'running' && view.isReforco && view.reforcoLimitMin) {
            name = `${name} · Reforço (${view.reforcoLimitMin}m)`;
        } else if (view.mode === 'running' && view.studyType) {
            name = `${name} · ${view.studyType}`;
        }
        let subjectStat = '';
        if (view.subjectTodayMs !== null) {
            const subjectName = view.subject?.nome ?? 'Matéria';
            const label = view.mode === 'running'
                ? (view.studyType ?? 'Matéria')
                : (view.studyType ? `${subjectName} · ${view.studyType}` : subjectName);
            const fullLabel = view.studyType ? `${subjectName} · ${view.studyType}` : subjectName;
            subjectStat = `<span class="w-stat" title="${esc(fullLabel)} (hoje)"><span class="w-stat-label">${esc(label)}</span> <b data-w-subject>--</b></span>`;
        }
        let button;
        if (view.mode === 'running') {
            button = `<button type="button" class="w-btn" data-w="toggle" data-id="${esc(view.subjectId)}">⏸ Parar</button>`;
        } else if (view.resumeId) {
            button = `<button type="button" class="w-btn" data-w="toggle" data-id="${esc(view.resumeId)}" title="Retomar ${esc(view.subject.nome)}">▶ Retomar</button>`;
        } else {
            button = '<button type="button" class="w-btn" data-w="app">Abrir app</button>';
        }
        return `<div class="w" style="--c:${esc(color)}">
            <div class="w-top"><span class="w-name">${esc(name)}</span>
                <button type="button" class="w-app" data-w="app" title="Voltar ao app" aria-label="Voltar ao app">↗</button></div>
            <div class="w-time ${view.mode === 'running' ? '' : 'rest'}" data-w-time>--</div>
            <div class="w-bottom"><div class="w-stats">${subjectStat}<span class="w-today">Hoje <b data-w-today>--</b></span></div>${button}</div>
            ${hint ? '<p class="w-hint">Minimize o app em vez de fechar: fechar o app fecha o widget.</p>' : ''}
        </div>`;
    }

    function refresh() {
        if (!win) return;
        win.document.documentElement.dataset.theme = document.documentElement.dataset.theme ?? 'auto';
        const view = widgetView(getState(), Date.now());
        const key = [
            view.mode, view.subjectId, view.resumeId, view.subject?.nome, view.subject?.cor,
            view.studyType, view.restLimitMs, view.isReforco, view.reforcoLimitMin,
        ].join('|');
        if (key !== shapeKey) {
            shapeKey = key;
            win.document.body.innerHTML = shape(view, win.showHint);
        }
        const time = view.mode === 'running' ? view.sessionMs : view.restMs;
        const timeEl = win.document.querySelector('[data-w-time]');
        if (timeEl) {
            const isOver = Boolean(view.isReforco && view.reforcoLimitMin && view.sessionMs >= view.reforcoLimitMin * 60_000);
            timeEl.classList.toggle('reforco-overdue', isOver);
            timeEl.textContent = time === null ? '--:--:--' : formatDuration(time, { seconds: true });
        }
        const subjectEl = win.document.querySelector('[data-w-subject]');
        if (subjectEl && view.subjectTodayMs !== null) {
            subjectEl.textContent = formatDuration(view.subjectTodayMs);
        }
        win.document.querySelector('[data-w-today]').textContent = formatDuration(view.todayMs);
    }

    function copyStyles(target) {
        for (const sheet of document.styleSheets) {
            try {
                const style = target.document.createElement('style');
                style.textContent = [...sheet.cssRules].map((rule) => rule.cssText).join('\n');
                target.document.head.append(style);
            } catch {
                if (!sheet.href) continue;
                const link = target.document.createElement('link');
                link.rel = 'stylesheet';
                link.href = sheet.href;
                target.document.head.append(link);
            }
        }
    }

    /** Precisa ser chamada dentro de um clique (exigência do Chrome). */
    function open(options) {
        opening ??= openWindow(options).finally(() => { opening = null; });
        return opening;
    }

    async function openWindow({ hint = false } = {}) {
        if (!widgetSupported()) return false;
        if (win) return true;
        try {
            win = await window.documentPictureInPicture.requestWindow({
                width: SIZE.width,
                height: SIZE.height + WINDOW_CHROME_HEIGHT + (hint ? HINT_EXTRA_HEIGHT : 0),
            });
        } catch (error) {
            console.warn('Widget:', error);
            win = null;
            return false;
        }
        win.showHint = hint;
        win.document.title = 'Estudos';
        win.document.body.classList.add('widget-body');
        copyStyles(win);
        win.document.addEventListener('click', (event) => {
            onInteract?.();
            const button = event.target.closest('[data-w]');
            if (!button) return;
            if (button.dataset.w === 'toggle') onToggle(button.dataset.id);
            if (button.dataset.w === 'app') window.focus();
        });
        win.addEventListener('pagehide', () => {
            win = null;
            shapeKey = null;
            onClose?.();
        });
        shapeKey = null;
        refresh();
        win.setInterval(() => { refresh(); onTick?.(); }, 1000);
        return true;
    }

    /** Liga/desliga classes de alerta no corpo do widget (mesmas do app: rest-soon, rest-due, rest-over). */
    function setClasses(classes) {
        if (!win) return;
        for (const [name, on] of Object.entries(classes)) win.document.body.classList.toggle(name, on);
    }

    return { open, refresh, setClasses, isOpen: () => win !== null };
}
