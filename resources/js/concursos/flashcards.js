// Aba de Flashcards (Anki/SRS) no módulo /concursos.
// Permite sessões rápidas ("tempinho livre"), estudo por Matéria > Assunto,
// suporte a Cloze / Certo-Errado / Básico / Imagens e métricas avançadas de Anki.

import {
    ArcElement, BarController, BarElement, CategoryScale, Chart,
    DoughnutController, Legend, LinearScale, Tooltip,
} from 'chart.js';

Chart.register(
    ArcElement, BarController, BarElement, CategoryScale,
    DoughnutController, Legend, LinearScale, Tooltip,
);

const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const ORIGEM_LABELS = {
    '': 'Todas',
    esquematizaai: 'Esquematiza Aí',
    x_resumos: 'X Resumos',
    manual: 'Meus Cards',
    onde_erro: 'Onde erro',
};

// Cards da aba "Onde erro" do livro: o tópico é o papel do card.
const PAPEIS_ONDE_ERRO = { armadilha: 'Onde errei', nucleo: 'Núcleo', distratora: 'Pegadinha', ideia: 'Regra' };

const ORIGEM_BADGE = {
    esquematizaai: 'Esq',
    x_resumos: 'X-Res',
    manual: 'Manual',
    onde_erro: 'Onde erro',
};

function renderClozeHtml(html, revealed) {
    if (!html || !html.includes('{{c')) return html || '';
    return html.replace(/\{\{c\d+::([\s\S]*?)(?:::([\s\S]*?))?\}\}/gi, (_m, ans, hint) => {
        if (revealed) {
            return `<span class="fc-cloze-ans">${ans}</span>`;
        }
        const label = hint && hint.trim() ? hint.trim() : '...';
        return `<span class="fc-cloze-blank">[${label}]</span>`;
    });
}

function heatClass(count, max) {
    if (!count) return 0;
    if (max <= 4) return Math.min(5, count + 1);
    const ratio = count / max;
    if (ratio < 0.2) return 1;
    if (ratio < 0.45) return 2;
    if (ratio < 0.7) return 3;
    if (ratio < 0.9) return 4;
    return 5;
}

const root = document.getElementById('concursos-flashcards-app');

if (root) {
    const baseUrl = root.dataset.baseUrl || '/concursos/flashcards';
    const csrfToken = root.dataset.csrf || '';
    let charts = [];

    const st = {
        subtab: 'decks', // 'decks' | 'metrics' | 'new'
        origem: '',
        search: '',
        quickMode: 'mixed', // 'mixed' | 'due' | 'new' | 'leeches'
        expanded: new Set(),
        loading: false,
        error: null,
        overview: null,
        metrics: null,
        session: null,
        submitting: false,
        newMsg: null,
    };

    const getCssVar = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

    async function api(path, options = {}) {
        const method = options.method || 'GET';
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        let body;
        if (options.body !== undefined) {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = csrfToken;
            body = JSON.stringify(options.body);
        }
        const res = await fetch(`${baseUrl}${path}`, { method, headers, body, credentials: 'same-origin' });
        if (!res.ok) {
            const text = await res.text().catch(() => '');
            throw new Error(`Erro ${res.status}${text ? `: ${text.slice(0, 120)}` : ''}`);
        }
        return res.json();
    }

    async function loadOverview(force = false) {
        if (st.loading && !force) return;
        st.loading = true;
        st.error = null;
        render();
        try {
            const qs = st.origem ? `?origem=${encodeURIComponent(st.origem)}` : '';
            st.overview = await api(`/overview${qs}`);
        } catch (err) {
            st.error = err.message;
        } finally {
            st.loading = false;
            render();
        }
    }

    async function loadMetrics() {
        st.loading = true;
        st.error = null;
        render();
        try {
            st.metrics = await api('/metrics');
        } catch (err) {
            st.error = err.message;
        } finally {
            st.loading = false;
            render();
        }
    }

    async function startSession({ title, materia = '', deckId = 0, mode = st.quickMode, limit = 15 }) {
        st.loading = true;
        st.error = null;
        render();
        try {
            const p = new URLSearchParams();
            if (materia) p.set('materia', materia);
            if (deckId) p.set('deck_id', String(deckId));
            if (st.origem) p.set('origem', st.origem);
            p.set('mode', mode);
            p.set('limit', String(limit));
            const data = await api(`/queue?${p.toString()}`);
            if (!data.cards || data.cards.length === 0) {
                st.loading = false;
                st.error = mode === 'due'
                    ? 'Nenhuma revisão pendente neste filtro. Tente o modo "Misto" ou "Só Novos"!'
                    : mode === 'leeches'
                        ? 'Nenhum card difícil (≥ 3 lapsos) encontrado ainda.'
                        : 'Nenhum card encontrado neste filtro.';
                render();
                return;
            }
            st.resumable = null;
            st.session = {
                title,
                params: { title, materia, deckId, mode, limit },
                queue: data.cards,
                totalInitial: data.cards.length,
                flipped: false,
                showDica: false,
                showSaiba: false,
                cardShownAt: Date.now(),
                reviewed: 0,
                passed: 0,
                totalMs: 0,
                done: false,
                lastToast: null,
            };
        } catch (err) {
            st.error = err.message;
        } finally {
            st.loading = false;
            render();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    async function rateCurrent(rating) {
        const s = st.session;
        if (!s || s.done || !s.flipped || st.submitting) return;
        const card = s.queue[0];
        if (!card) return;
        const durationMs = Math.min(300000, Math.max(200, Date.now() - s.cardShownAt));
        st.submitting = true;
        render();
        try {
            const res = await api('/review', {
                method: 'POST',
                body: { card_id: card.id, rating, duration_ms: durationMs },
            });
            s.reviewed += 1;
            if (rating >= 2) s.passed += 1;
            s.totalMs += durationMs;
            s.lastToast = res.is_leech
                ? `⚠ Card difícil (${res.srs.lapses} lapsos) • próximo em ${res.next_label}`
                : `Próxima revisão: ${res.next_label}`;

            s.queue.shift();
            if (res.requeue) {
                const updatedCard = { ...card, srs: res.srs, previews: res.previews };
                const insertAt = Math.min(s.queue.length, 3);
                s.queue.splice(insertAt, 0, updatedCard);
            }
            if (s.queue.length === 0) {
                s.done = true;
            } else {
                s.flipped = false;
                s.showDica = false;
                s.showSaiba = false;
                s.cardShownAt = Date.now();
            }
        } catch (err) {
            st.error = err.message;
        } finally {
            st.submitting = false;
            render();
        }
    }

    async function suspendCurrent() {
        const s = st.session;
        if (!s || s.done || st.submitting) return;
        const card = s.queue[0];
        if (!card) return;
        st.submitting = true;
        render();
        try {
            await api('/suspend', { method: 'POST', body: { card_id: card.id, suspended: true } });
            s.queue.shift();
            s.lastToast = 'Card suspenso (não aparecerá mais nas revisões).';
            if (s.queue.length === 0) {
                s.done = true;
            } else {
                s.flipped = false;
                s.showDica = false;
                s.showSaiba = false;
                s.cardShownAt = Date.now();
            }
        } catch (err) {
            st.error = err.message;
        } finally {
            st.submitting = false;
            render();
        }
    }

    // Sessão guardada no aparelho: no celular o navegador descarta a aba ao trocar
    // de app e a página recarrega. Até RETOMAR_AUTO_MS a sessão volta sozinha;
    // depois disso (até SESSAO_VALIDA_MS) aparece o aviso "Continuar de onde parou".
    const SESSAO_KEY = 'concursos.flashcards.sessao.v1';
    const RETOMAR_AUTO_MS = 30 * 60 * 1000;
    const SESSAO_VALIDA_MS = 7 * 24 * 60 * 60 * 1000;

    function saveSession() {
        const s = st.session;
        try {
            if (!s || s.done || !s.queue.length) {
                localStorage.removeItem(SESSAO_KEY);
                return;
            }
            const { lastToast, ...rest } = s;
            localStorage.setItem(SESSAO_KEY, JSON.stringify({ savedAt: Date.now(), session: rest }));
        } catch {
            // armazenamento indisponível (aba anônima, cota): segue sem salvar
        }
    }

    function clearSavedSession() {
        try { localStorage.removeItem(SESSAO_KEY); } catch { /* ignora */ }
    }

    function readSavedSession() {
        try {
            const raw = localStorage.getItem(SESSAO_KEY);
            if (!raw) return null;
            const data = JSON.parse(raw);
            const age = Date.now() - Number(data?.savedAt || 0);
            if (!data?.session?.queue?.length || age < 0 || age > SESSAO_VALIDA_MS) {
                localStorage.removeItem(SESSAO_KEY);
                return null;
            }
            return { ...data, age };
        } catch {
            return null;
        }
    }

    function resumeSession(saved) {
        st.session = {
            ...saved.session,
            flipped: false,
            showDica: false,
            showSaiba: false,
            cardShownAt: Date.now(),
            done: false,
            lastToast: null,
        };
        st.resumable = null;
        render();
    }

    function tempoAtras(ms) {
        const min = Math.round(ms / 60000);
        if (min < 60) return `há ${min} min`;
        const h = Math.round(min / 60);
        if (h < 24) return `há ${h} h`;
        const d = Math.round(h / 24);
        return d === 1 ? 'ontem' : `há ${d} dias`;
    }

    function renderResumeBanner() {
        const r = st.resumable;
        if (!r) return '';
        return `
            <section class="card fc-resume">
                <div>
                    <strong>Continuar de onde parou</strong>
                    <p class="small muted" style="margin:0">${esc(r.session.title)} · ${r.session.queue.length} restantes · ${tempoAtras(r.age)}</p>
                </div>
                <div class="fc-resume-actions">
                    <button type="button" class="btn main" data-action="fc-resume">Continuar</button>
                    <button type="button" class="btn" data-action="fc-discard">Descartar</button>
                </div>
            </section>
        `;
    }

    function exitSession() {
        st.session = null;
        clearSavedSession();
        loadOverview(true);
    }

    function destroyCharts() {
        charts.forEach((c) => c.destroy());
        charts = [];
    }

    function mountCharts() {
        destroyCharts();
        if (st.subtab !== 'metrics' || !st.metrics) return;
        const m = st.metrics;
        const muted = getCssVar('--muted') || '#667085';
        const line = getCssVar('--line') || '#e3e6ec';
        const accent = getCssVar('--accent') || '#3b6fe0';

        const fCanvas = root.querySelector('#fc-chart-forecast');
        if (fCanvas && m.forecast_14d) {
            charts.push(new Chart(fCanvas, {
                type: 'bar',
                data: {
                    labels: m.forecast_14d.map((d) => d.label),
                    datasets: [{
                        label: 'Revisões previstas',
                        data: m.forecast_14d.map((d) => d.count),
                        backgroundColor: accent,
                        borderRadius: 6,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { ticks: { color: muted, font: { size: 11 } }, grid: { display: false } },
                        y: { beginAtZero: true, ticks: { color: muted, precision: 0, font: { size: 11 } }, grid: { color: line } },
                    },
                },
            }));
        }

        const rCanvas = root.querySelector('#fc-chart-ratings');
        if (rCanvas && m.rating_breakdown_30d) {
            const rb = m.rating_breakdown_30d;
            const totalR = rb.again + rb.hard + rb.good + rb.easy;
            if (totalR > 0) {
                charts.push(new Chart(rCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: ['Errei', 'Difícil', 'Bom', 'Fácil'],
                        datasets: [{
                            data: [rb.again, rb.hard, rb.good, rb.easy],
                            backgroundColor: ['#c0362c', '#f59e0b', '#12805c', '#3b6fe0'],
                            borderWidth: 0,
                        }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '62%',
                        plugins: {
                            legend: { position: 'bottom', labels: { color: muted, boxWidth: 10, font: { size: 12 } } },
                        },
                    },
                }));
            }
        }
    }

    function renderSession() {
        const s = st.session;
        if (s.done) {
            const acc = s.reviewed > 0 ? Math.round((s.passed / s.reviewed) * 100) : 100;
            const avgSec = s.reviewed > 0 ? (s.totalMs / s.reviewed / 1000).toFixed(1) : '0.0';
            return `
                <section class="card fc-done">
                    <div class="fc-done-emoji">🎉</div>
                    <h2>Sessão concluída!</h2>
                    <p class="muted">${esc(s.title)}</p>
                    <div class="fc-done-stats">
                        <div><strong>${s.reviewed}</strong><span>Revisões</span></div>
                        <div><strong>${acc}%</strong><span>Retenção</span></div>
                        <div><strong>${avgSec}s</strong><span>Tempo/card</span></div>
                    </div>
                    <div class="fc-done-actions">
                        <button type="button" class="btn main" data-action="fc-more">⚡ Mais ${s.params.limit} cards</button>
                        <button type="button" class="btn" data-action="fc-exit">Voltar aos baralhos</button>
                    </div>
                </section>
            `;
        }

        const card = s.queue[0];
        const doneCount = Math.max(0, s.totalInitial - s.queue.length);
        const pct = Math.min(100, Math.round((doneCount / Math.max(1, s.totalInitial)) * 100));
        const isCloze = card.tipo === 'cloze' || (card.frente && card.frente.includes('{{c'));
        const frontHtml = isCloze ? renderClozeHtml(card.frente, s.flipped) : card.frente;
        const srs = card.srs;
        const stateLabel = srs.state === 'new'
            ? 'Novo'
            : srs.state === 'learning'
                ? 'Aprendendo'
                : srs.state === 'relearning'
                    ? 'Reaprendendo'
                    : `Revisão · Ease ${Math.round(srs.ease_factor * 100)}%`;

        const respPlain = (card.resposta || '').replace(/<[^>]+>/g, '').trim().toLowerCase();
        const isCerto = respPlain === 'certo' || respPlain === 'correto';
        const isErrado = respPlain === 'errado' || respPlain === 'incorreto';

        return `
            <div class="fc-player">
                <div class="fc-player-bar">
                    <button type="button" class="btn fc-sm" data-action="fc-exit">← Sair</button>
                    <div class="fc-progress-wrap">
                        <div class="fc-progress-meta">
                            <span>${esc(s.title)}</span>
                            <strong>${s.queue.length} restante${s.queue.length === 1 ? '' : 's'}</strong>
                        </div>
                        <div class="fc-progress-track"><div class="fc-progress-fill" style="width:${pct}%"></div></div>
                    </div>
                    <button type="button" class="btn fc-sm" data-action="fc-suspend" title="Suspender card (S)" ${st.submitting ? 'disabled' : ''}>⊘ Suspender</button>
                </div>

                ${s.lastToast ? `<div class="fc-toast">${esc(s.lastToast)}</div>` : ''}

                <article class="card fc-card">
                    <header class="fc-card-head">
                        <div class="fc-crumb">
                            <span class="fc-crumb-mat">${esc(card.materia)}</span>
                            <span class="muted">›</span>
                            <span>${esc(card.assunto)}</span>
                        </div>
                        <div class="fc-badges">
                            <span class="fc-pill state-${esc(srs.state)}">${esc(stateLabel)}</span>
                            ${srs.lapses >= 8 ? `<span class="fc-pill leech">⚠ Difícil (${srs.lapses})</span>` : ''}
                            ${card.tags ? `<span class="fc-pill">${esc(card.tags)}</span>` : ''}
                        </div>
                    </header>

                    ${card.topico && card.topico !== card.assunto ? `<div class="fc-topico">${esc(PAPEIS_ONDE_ERRO[card.papel] || card.topico)}</div>` : ''}

                    <div class="fc-front">${frontHtml}</div>

                    ${!s.flipped && card.dica ? `
                        <div class="fc-extra-toggle">
                            ${s.showDica
                                ? `<div class="fc-dica-box"><strong>✚ Dica:</strong> ${card.dica}</div>`
                                : `<button type="button" class="btn fc-sm" data-action="fc-toggle-dica">💡 Ver dica (D)</button>`}
                        </div>
                    ` : ''}

                    ${s.flipped ? `
                        <hr class="fc-divider">
                        <div class="fc-back">
                            ${card.resposta ? `
                                <div class="fc-answer-banner ${isCerto ? 'is-certo' : isErrado ? 'is-errado' : ''}">
                                    ${card.resposta}
                                </div>
                            ` : ''}
                            ${card.verso && card.verso !== card.resposta ? `<div class="fc-verso">${card.verso}</div>` : ''}
                            ${card.dica ? `<div class="fc-dica-box"><strong>✚ Dica:</strong> ${card.dica}</div>` : ''}
                            ${card.saiba_mais ? `
                                <details class="fc-saiba" ${s.showSaiba ? 'open' : ''}>
                                    <summary>✚ Saiba mais / Esquema</summary>
                                    <div class="fc-saiba-body">${card.saiba_mais}</div>
                                </details>
                            ` : ''}
                        </div>
                    ` : ''}
                </article>

                <div class="fc-controls">
                    ${!s.flipped ? `
                        <button type="button" class="btn main fc-reveal-btn" data-action="fc-flip">
                            Mostrar resposta <span class="fc-kbd">Espaço</span>
                        </button>
                    ` : `
                        <div class="fc-rating-grid">
                            <button type="button" class="fc-rate r1" data-action="fc-rate" data-rating="1" ${st.submitting ? 'disabled' : ''}>
                                <span class="fc-rate-int">${esc(card.previews[1])}</span>
                                <strong>Errei</strong>
                                <span class="fc-kbd">1</span>
                            </button>
                            <button type="button" class="fc-rate r2" data-action="fc-rate" data-rating="2" ${st.submitting ? 'disabled' : ''}>
                                <span class="fc-rate-int">${esc(card.previews[2])}</span>
                                <strong>Difícil</strong>
                                <span class="fc-kbd">2</span>
                            </button>
                            <button type="button" class="fc-rate r3" data-action="fc-rate" data-rating="3" ${st.submitting ? 'disabled' : ''}>
                                <span class="fc-rate-int">${esc(card.previews[3])}</span>
                                <strong>Bom</strong>
                                <span class="fc-kbd">3</span>
                            </button>
                            <button type="button" class="fc-rate r4" data-action="fc-rate" data-rating="4" ${st.submitting ? 'disabled' : ''}>
                                <span class="fc-rate-int">${esc(card.previews[4])}</span>
                                <strong>Fácil</strong>
                                <span class="fc-kbd">4</span>
                            </button>
                        </div>
                    `}
                </div>
            </div>
        `;
    }

    function renderDecks() {
        if (!st.overview) {
            return `<section class="card center"><p class="muted">${st.loading ? 'Carregando baralhos...' : 'Nenhum dado carregado.'}</p></section>`;
        }
        const sum = st.overview.summary;
        const q = st.search.trim().toLowerCase();
        const filteredMaterias = st.overview.materias.map((m) => {
            if (!q) return m;
            const matMatch = m.materia.toLowerCase().includes(q);
            const matchingAssuntos = m.assuntos.filter((a) => a.assunto.toLowerCase().includes(q));
            if (matMatch) return m;
            if (matchingAssuntos.length) return { ...m, assuntos: matchingAssuntos };
            return null;
        }).filter(Boolean);

        return `
            <section class="card">
                <div class="fc-quick-head">
                    <div>
                        <h2 class="fc-title">Tempinho Livre</h2>
                        <p class="small muted" style="margin:0">Passe pelos cards com repetição espaçada (Anki/SRS)</p>
                    </div>
                    <div class="fc-streak-pill" title="Sequência de dias revisando flashcards">🔥 ${sum.streak_days}d</div>
                </div>

                <div class="fc-kpis">
                    <div class="fc-kpi"><strong class="c-due">${sum.due_today + sum.learning_now}</strong><span>Pendentes</span></div>
                    <div class="fc-kpi"><strong class="c-new">${sum.new_cards.toLocaleString('pt-BR')}</strong><span>Novos</span></div>
                    <div class="fc-kpi"><strong>${sum.reviewed_today}</strong><span>Hoje</span></div>
                    <div class="fc-kpi"><strong>${sum.retention_today !== null ? `${sum.retention_today}%` : '—'}</strong><span>Retenção</span></div>
                </div>

                <div class="fc-mode-row">
                    ${[
                        ['mixed', 'Misto'],
                        ['due', 'Só Revisões'],
                        ['new', 'Só Novos'],
                        ['leeches', `Difíceis (${sum.leeches})`],
                    ].map(([val, label]) => `
                        <button type="button" class="fc-chip ${st.quickMode === val ? 'active' : ''}" data-action="fc-mode" data-mode="${val}">${esc(label)}</button>
                    `).join('')}
                </div>

                <div class="fc-quick-btns">
                    ${[5, 10, 15, 25].map((n) => `
                        <button type="button" class="btn main fc-go-btn" data-action="fc-quick" data-limit="${n}">⚡ ${n} cards</button>
                    `).join('')}
                </div>
            </section>

            <div class="fc-filters">
                <div class="fc-origin-row">
                    ${Object.entries(ORIGEM_LABELS).map(([val, label]) => `
                        <button type="button" class="fc-chip ${st.origem === val ? 'active' : ''}" data-action="fc-origem" data-origem="${val}">${esc(label)}</button>
                    `).join('')}
                </div>
                <input type="search" class="fc-search" placeholder="Buscar matéria ou assunto..." value="${esc(st.search)}" data-fc-search>
            </div>

            <div class="fc-list">
                ${filteredMaterias.length === 0 ? `<section class="card center muted">Nenhuma matéria ou assunto encontrado.</section>` : filteredMaterias.map((m) => {
                    const isOpen = st.expanded.has(m.materia) || Boolean(q);
                    return `
                        <section class="card fc-materia">
                            <div class="fc-materia-row">
                                <button type="button" class="fc-materia-toggle" data-action="fc-toggle-mat" data-materia="${esc(m.materia)}">
                                    <span class="fc-chevron ${isOpen ? 'open' : ''}">▸</span>
                                    <div class="fc-materia-info">
                                        <strong>${esc(m.materia)}</strong>
                                        <span class="small muted">${m.assuntos.length} assunto${m.assuntos.length === 1 ? '' : 's'} · ${m.total_cards} cards · ${m.mastery_pct}% dominado</span>
                                    </div>
                                </button>
                                <div class="fc-anki-counts" title="Novos / Aprendendo / Revisar">
                                    <span class="c-new" title="Novos">${m.new_count}</span>
                                    <span class="c-learn" title="Aprendendo">${m.learning_count}</span>
                                    <span class="c-due" title="Para revisar">${m.due_count}</span>
                                </div>
                                <button type="button" class="btn main fc-sm" data-action="fc-study-mat" data-materia="${esc(m.materia)}" title="Estudar esta matéria">▶</button>
                            </div>
                            <div class="fc-mastery-bar"><div style="width:${Math.min(100, m.mastery_pct)}%"></div></div>
                            ${isOpen ? `
                                <div class="fc-assuntos">
                                    ${m.assuntos.map((a) => `
                                        <div class="fc-assunto-row">
                                            <div class="fc-assunto-name">
                                                <span>${esc(a.assunto)}</span>
                                                <span class="fc-src-badge src-${esc(a.origem)}">${esc(ORIGEM_BADGE[a.origem] || a.origem)}</span>
                                            </div>
                                            <div class="fc-anki-counts">
                                                <span class="c-new">${a.new_count}</span>
                                                <span class="c-learn">${a.learning_count}</span>
                                                <span class="c-due">${a.due_count}</span>
                                            </div>
                                            <button type="button" class="btn fc-sm" data-action="fc-study-deck" data-deck-id="${a.id}" data-title="${esc(m.materia + ' · ' + a.assunto)}">▶</button>
                                        </div>
                                    `).join('')}
                                </div>
                            ` : ''}
                        </section>
                    `;
                }).join('')}
            </div>
        `;
    }

    function renderMetrics() {
        if (!st.metrics) {
            return `<section class="card center"><p class="muted">${st.loading ? 'Calculando métricas Anki...' : 'Carregando...'}</p></section>`;
        }
        const m = st.metrics;
        const tr = m.true_retention;
        const tot = m.totals;
        const mat = m.maturity;
        const totalMat = Math.max(1, mat.new + mat.learning + mat.young + mat.mature + mat.suspended);
        const pctOf = (v) => ((v / totalMat) * 100).toFixed(2);
        const maxHeat = Math.max(1, ...m.heatmap_90d.map((d) => d.count));

        const retStatus = tr.all === null
            ? 'Comece a revisar para calcular sua Retenção Real (meta Anki: 85%–93%).'
            : tr.all >= 85 && tr.all <= 93
                ? '🎯 Zona ideal do Anki (85%–93%): equilíbrio ótimo entre memorização e tempo!'
                : tr.all < 85
                    ? '⚠ Retenção abaixo de 85%: revise cards difíceis (leeches) e reduza o volume de novos.'
                    : '⚡ Retenção acima de 93%: você está lembrando super bem — pode avançar mais rápido!';

        return `
            <section class="card">
                <h2 class="fc-title">True Retention (Retenção Real)</h2>
                <p class="small muted" style="margin:0 0 8px">${esc(retStatus)}</p>
                <div class="fc-kpis">
                    <div class="fc-kpi"><strong>${tr.all !== null ? `${tr.all}%` : '—'}</strong><span>Geral</span></div>
                    <div class="fc-kpi"><strong>${tr.mature !== null ? `${tr.mature}%` : '—'}</strong><span>Maduros (≥21d)</span></div>
                    <div class="fc-kpi"><strong>${tr.d30 !== null ? `${tr.d30}%` : '—'}</strong><span>Últimos 30d</span></div>
                    <div class="fc-kpi"><strong>${tr.d7 !== null ? `${tr.d7}%` : '—'}</strong><span>Últimos 7d</span></div>
                </div>
            </section>

            <section class="card">
                <h2 class="fc-title">Ritmo & Eficiência</h2>
                <div class="fc-kpis">
                    <div class="fc-kpi"><strong>🔥 ${tot.streak_days}d</strong><span>Sequência</span></div>
                    <div class="fc-kpi"><strong>${tot.total_reviews.toLocaleString('pt-BR')}</strong><span>Total revisões</span></div>
                    <div class="fc-kpi"><strong>${tot.avg_duration_sec !== null ? `${tot.avg_duration_sec}s` : '—'}</strong><span>Tempo/card</span></div>
                    <div class="fc-kpi"><strong>${tot.cards_per_min !== null ? `${tot.cards_per_min}` : '—'}</strong><span>Cards/min</span></div>
                </div>
                <div class="fc-kpis" style="margin-top:8px">
                    <div class="fc-kpi"><strong>${tot.avg_ease_pct}%</strong><span>Ease médio</span></div>
                    <div class="fc-kpi"><strong>${tot.avg_interval_days}d</strong><span>Intervalo médio</span></div>
                    <div class="fc-kpi"><strong>${tot.reviews_7d}</strong><span>Últimos 7d</span></div>
                    <div class="fc-kpi"><strong>${tot.reviews_30d}</strong><span>Últimos 30d</span></div>
                </div>
            </section>

            <section class="card">
                <h2 class="fc-title">Maturidade do Acervo (${tot.total_cards.toLocaleString('pt-BR')} cards)</h2>
                <div class="fc-stacked-bar">
                    <div class="seg-mature" style="width:${pctOf(mat.mature)}%" title="Maduros: ${mat.mature}"></div>
                    <div class="seg-young" style="width:${pctOf(mat.young)}%" title="Jovens: ${mat.young}"></div>
                    <div class="seg-learn" style="width:${pctOf(mat.learning)}%" title="Aprendendo: ${mat.learning}"></div>
                    <div class="seg-new" style="width:${pctOf(mat.new)}%" title="Novos: ${mat.new}"></div>
                    <div class="seg-susp" style="width:${pctOf(mat.suspended)}%" title="Suspensos: ${mat.suspended}"></div>
                </div>
                <div class="fc-legend">
                    <span><i class="dot seg-mature"></i>Maduros (≥21d): <b>${mat.mature}</b></span>
                    <span><i class="dot seg-young"></i>Jovens: <b>${mat.young}</b></span>
                    <span><i class="dot seg-learn"></i>Aprendendo: <b>${mat.learning}</b></span>
                    <span><i class="dot seg-new"></i>Novos: <b>${mat.new.toLocaleString('pt-BR')}</b></span>
                    <span><i class="dot seg-susp"></i>Suspensos: <b>${mat.suspended}</b></span>
                    <span><i class="dot seg-leech"></i>Difíceis: <b>${mat.leeches}</b></span>
                </div>
            </section>

            <section class="card">
                <h2 class="fc-title">Previsão de Revisões (Próximos 14 dias)</h2>
                <div class="fc-chart-box"><canvas id="fc-chart-forecast"></canvas></div>
            </section>

            <section class="card">
                <h2 class="fc-title">Heatmap de Consistência (90 dias)</h2>
                <div class="fc-heatmap">
                    ${m.heatmap_90d.map((d) => `<span class="fc-heat h${heatClass(d.count, maxHeat)}" title="${d.date}: ${d.count} revisões"></span>`).join('')}
                </div>
            </section>

            <section class="card">
                <h2 class="fc-title">Distribuição de Notas (30 dias)</h2>
                ${(m.rating_breakdown_30d.again + m.rating_breakdown_30d.hard + m.rating_breakdown_30d.good + m.rating_breakdown_30d.easy) > 0
                    ? `<div class="fc-chart-box sm"><canvas id="fc-chart-ratings"></canvas></div>`
                    : `<p class="small muted center">Faça algumas revisões para ver a distribuição Errei / Difícil / Bom / Fácil.</p>`}
            </section>

            ${m.by_materia.length > 0 ? `
                <section class="card">
                    <h2 class="fc-title">Retenção por Matéria</h2>
                    <div class="fc-mat-rank">
                        ${m.by_materia.map((r) => `
                            <div class="fc-rank-row">
                                <div class="fc-rank-head">
                                    <span>${esc(r.materia)}</span>
                                    <strong>${r.retention_pct}% <span class="small muted">(${r.reviews} rev)</span></strong>
                                </div>
                                <div class="fc-mastery-bar"><div style="width:${r.retention_pct}%"></div></div>
                            </div>
                        `).join('')}
                    </div>
                </section>
            ` : ''}

            ${m.leeches.length > 0 ? `
                <section class="card">
                    <div class="fc-quick-head">
                        <div>
                            <h2 class="fc-title">⚠ Cards Difíceis (Leeches)</h2>
                            <p class="small muted" style="margin:0">Cards com 3+ lapsos — foco máximo para destravar!</p>
                        </div>
                        <button type="button" class="btn main fc-sm" data-action="fc-study-leeches">▶ Revisar difíceis</button>
                    </div>
                    <div class="fc-leeches">
                        ${m.leeches.map((l) => `
                            <div class="fc-leech-item">
                                <div class="small muted">${esc(l.materia)} › ${esc(l.assunto)} · <b>${l.lapses} lapsos</b> · Ease ${l.ease_pct}%</div>
                                <div>${esc(l.preview)}</div>
                            </div>
                        `).join('')}
                    </div>
                </section>
            ` : ''}
        `;
    }

    function renderNewCardForm() {
        const materias = st.overview?.materias?.map((m) => m.materia) || [];
        return `
            <section class="card">
                <h2 class="fc-title">Criar Flashcard Manual</h2>
                <p class="small muted">Dica: para Cloze, use <code>@{{c1::resposta::dica opcional}}</code> ou <code>{{c1::resposta::dica opcional}}</code> na Frente.</p>
                ${st.newMsg ? `<div class="fc-toast">${esc(st.newMsg)}</div>` : ''}
                <form class="fc-form" data-form="fc-new">
                    <label>Matéria
                        <input name="materia" list="fc-materias-list" required placeholder="Ex.: Direito Tributário">
                        <datalist id="fc-materias-list">${materias.map((m) => `<option value="${esc(m)}">`).join('')}</datalist>
                    </label>
                    <label>Assunto
                        <input name="assunto" required placeholder="Ex.: Limitações ao Poder de Tributar">
                    </label>
                    <label>Tipo
                        <select name="tipo">
                            <option value="basico">Pergunta & Resposta</option>
                            <option value="certo_errado">Certo ou Errado</option>
                            <option value="cloze">Cloze (lacuna {{c1::...}})</option>
                        </select>
                    </label>
                    <label>Frente (Pergunta / Afirmação)
                        <textarea name="frente" rows="3" required placeholder="Digite a pergunta ou afirmação..."></textarea>
                    </label>
                    <label>Resposta curta (opcional — ex.: Certo / Errado)
                        <input name="resposta" placeholder="Ex.: Errado">
                    </label>
                    <label>Verso (Explicação / Embasamento)
                        <textarea name="verso" rows="4" required placeholder="Explicação completa, artigo de lei, jurisprudência..."></textarea>
                    </label>
                    <label>Dica (opcional)
                        <input name="dica" placeholder="Pista curta antes de virar o card">
                    </label>
                    <button type="submit" class="btn main">Salvar Flashcard</button>
                </form>
            </section>
        `;
    }

    function render() {
        destroyCharts();
        if (st.session) {
            saveSession();
            root.innerHTML = renderSession();
            return;
        }
        root.innerHTML = `
            <div class="fc-subtabs">
                <button type="button" class="${st.subtab === 'decks' ? 'active' : ''}" data-action="fc-subtab" data-subtab="decks">📚 Baralhos</button>
                <button type="button" class="${st.subtab === 'metrics' ? 'active' : ''}" data-action="fc-subtab" data-subtab="metrics">📊 Métricas Anki</button>
                <button type="button" class="${st.subtab === 'new' ? 'active' : ''}" data-action="fc-subtab" data-subtab="new">＋ Novo Card</button>
            </div>
            ${renderResumeBanner()}
            ${st.error ? `<div class="fc-error">${esc(st.error)}</div>` : ''}
            ${st.subtab === 'decks' ? renderDecks() : st.subtab === 'metrics' ? renderMetrics() : renderNewCardForm()}
        `;
        if (st.subtab === 'metrics') mountCharts();
    }

    root.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const { action } = button.dataset;

        if (action === 'fc-subtab') {
            st.subtab = button.dataset.subtab;
            st.error = null;
            st.newMsg = null;
            render();
            if (st.subtab === 'metrics') await loadMetrics();
            else if (st.subtab === 'decks' && !st.overview) await loadOverview();
        } else if (action === 'fc-origem') {
            st.origem = button.dataset.origem ?? '';
            await loadOverview(true);
        } else if (action === 'fc-mode') {
            st.quickMode = button.dataset.mode;
            render();
        } else if (action === 'fc-quick') {
            const limit = Number(button.dataset.limit) || 15;
            await startSession({ title: `Tempinho Livre (${limit})`, limit, mode: st.quickMode });
        } else if (action === 'fc-toggle-mat') {
            const mat = button.dataset.materia;
            if (st.expanded.has(mat)) st.expanded.delete(mat);
            else st.expanded.add(mat);
            render();
        } else if (action === 'fc-study-mat') {
            const mat = button.dataset.materia;
            await startSession({ title: mat, materia: mat, limit: 20, mode: st.quickMode });
        } else if (action === 'fc-study-deck') {
            const deckId = Number(button.dataset.deckId);
            const title = button.dataset.title || 'Assunto';
            await startSession({ title, deckId, limit: 25, mode: st.quickMode });
        } else if (action === 'fc-study-leeches') {
            await startSession({ title: 'Cards Difíceis (Leeches)', mode: 'leeches', limit: 20 });
        } else if (action === 'fc-flip') {
            if (st.session && !st.session.flipped) {
                st.session.flipped = true;
                render();
            }
        } else if (action === 'fc-toggle-dica') {
            if (st.session) {
                st.session.showDica = !st.session.showDica;
                render();
            }
        } else if (action === 'fc-rate') {
            await rateCurrent(Number(button.dataset.rating));
        } else if (action === 'fc-suspend') {
            await suspendCurrent();
        } else if (action === 'fc-more') {
            if (st.session?.params) await startSession(st.session.params);
        } else if (action === 'fc-exit') {
            exitSession();
        } else if (action === 'fc-resume') {
            if (st.resumable) resumeSession(st.resumable);
        } else if (action === 'fc-discard') {
            st.resumable = null;
            clearSavedSession();
            render();
        }
    });

    root.addEventListener('input', (event) => {
        const search = event.target.closest('[data-fc-search]');
        if (!search) return;
        st.search = search.value;
        render();
        const el = root.querySelector('[data-fc-search]');
        if (el) {
            el.focus();
            el.setSelectionRange(st.search.length, st.search.length);
        }
    });

    root.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-form="fc-new"]');
        if (!form) return;
        event.preventDefault();
        const formData = new FormData(form);
        st.error = null;
        st.newMsg = null;
        try {
            await api('/cards', {
                method: 'POST',
                body: {
                    materia: String(formData.get('materia') || '').trim(),
                    assunto: String(formData.get('assunto') || '').trim(),
                    tipo: String(formData.get('tipo') || 'basico'),
                    frente: String(formData.get('frente') || '').trim(),
                    resposta: String(formData.get('resposta') || '').trim() || null,
                    verso: String(formData.get('verso') || '').trim(),
                    dica: String(formData.get('dica') || '').trim() || null,
                },
            });
            st.newMsg = '✓ Flashcard salvo com sucesso!';
            st.overview = null;
            form.reset();
            render();
        } catch (err) {
            st.error = err.message;
            render();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (!st.session || st.session.done) return;
        const tag = event.target?.tagName;
        if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
        if (event.code === 'Space' || event.key === 'Enter') {
            if (!st.session.flipped) {
                event.preventDefault();
                st.session.flipped = true;
                render();
            }
        } else if (st.session.flipped && ['1', '2', '3', '4'].includes(event.key)) {
            event.preventDefault();
            rateCurrent(Number(event.key));
        } else if (event.key.toLowerCase() === 'd' && !st.session.flipped) {
            st.session.showDica = !st.session.showDica;
            render();
        } else if (event.key.toLowerCase() === 's') {
            suspendCurrent();
        } else if (event.key === 'Escape') {
            exitSession();
        }
    });

    const saved = readSavedSession();
    if (saved && saved.age <= RETOMAR_AUTO_MS) {
        resumeSession(saved);
    } else {
        st.resumable = saved;
        loadOverview();
    }
}
