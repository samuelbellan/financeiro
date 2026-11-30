// Caneta na tela de refazer questões: rabiscar por cima do enunciado e das alternativas (contas,
// setas, observações) e num espaço em branco que dá para acrescentar embaixo. Com a caneta ligada,
// caneta e mouse desenham; o dedo continua rolando e tocando. Toque sem arrastar vale como clique
// (escolher alternativa, certeza). Os traços são salvos por questão, em unidades da largura da área
// (1000), no mesmo formato da tinta do livro (Documento::limparTinta no servidor).
import { segurarCaneta } from './segurar.js';
import { LARGURA, TINTAS, caminho, svgEl, arred } from './tinta.js';

const area = document.querySelector('[data-q-area]');
if (area) montar(area);

function montar(area) {
    const extraEl = area.querySelector('[data-q-extra]');
    const botao = document.querySelector('[data-caneta]');
    const paleta = document.querySelector('[data-caneta-paleta]');
    const qed = document.querySelector('[data-qed]');
    const token = document.querySelector('input[name=_token]')?.value;
    const MOVER = 5; // px: menos que isso é toque
    const RAIO_BORRACHA = 14;
    const TINTAS_USADAS = ['preto', 'azul', 'vermelho', 'verde', 'marca'];

    const ler = (k, padrao) => { try { return localStorage.getItem(k) ?? padrao; } catch (e) { return padrao; } };
    const guardar = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* sem armazenamento */ } };

    let ligado = ler('refazer-caneta', '0') === '1';
    let tinta = TINTAS_USADAS.includes(ler('refazer-caneta-tinta')) ? ler('refazer-caneta-tinta') : 'azul';
    let borracha = false;
    let q = null;             // questão atual (q.tinta = { tracos, extra })
    let historico = [];       // estados anteriores para desfazer
    let atual = null;         // gesto em andamento
    let timer = null, pendente = null;

    const svg = svgEl('svg', { class: 'q-tinta', 'aria-hidden': 'true' });
    const gTracos = svgEl('g');
    const vivo = svgEl('path');
    svg.append(gTracos, vivo);
    area.append(svg);

    // ---- paleta ----
    const botoesTinta = TINTAS_USADAS.map(k => {
        const b = paleta.querySelector(`[data-tinta="${k}"]`);
        b?.addEventListener('click', () => { tinta = k; borracha = false; guardar('refazer-caneta-tinta', k); pintarBarra(); });
        return [k, b];
    });
    const bBorracha = paleta.querySelector('[data-borracha]');
    const bDesfazer = paleta.querySelector('[data-desfazer]');
    bBorracha.addEventListener('click', () => { borracha = !borracha; pintarBarra(); });
    bDesfazer.addEventListener('click', () => { if (historico.length) { definir(historico.pop(), false); } });
    paleta.querySelector('[data-espaco]').addEventListener('click', () => mudar({ extra: Math.min(4000, dados().extra + 300) }));
    paleta.querySelector('[data-limpar]').addEventListener('click', () => {
        if ((dados().tracos.length || dados().extra) && confirm('Apagar todos os rabiscos desta questão?')) mudar({ tracos: [], extra: 0 });
    });
    botao?.addEventListener('click', () => { ligado = !ligado; guardar('refazer-caneta', ligado ? '1' : '0'); pintarBarra(); });

    function pintarBarra() {
        paleta.hidden = !ligado;
        botao?.setAttribute('aria-pressed', String(ligado));
        area.classList.toggle('caneta-ligada', ligado);
        botoesTinta.forEach(([k, b]) => b?.setAttribute('aria-pressed', String(!borracha && k === tinta)));
        bBorracha.setAttribute('aria-pressed', String(borracha));
        bDesfazer.disabled = !historico.length;
    }

    // ---- estado ----
    const dados = () => ({ tracos: q?.tinta?.tracos ?? [], extra: q?.tinta?.extra ?? 0 });
    function mudar(parcial) { definir({ ...dados(), ...parcial }, true); }
    function definir(novo, guardarHistorico) {
        if (!q) return;
        if (guardarHistorico) { historico.push(dados()); if (historico.length > 60) historico.shift(); }
        q.tinta = novo;
        desenhar();
        pintarBarra();
        agendar(q);
    }
    function agendar(questao) {
        pendente = questao;
        clearTimeout(timer);
        timer = setTimeout(salvar, 700);
    }
    async function salvar() {
        clearTimeout(timer);
        const questao = pendente;
        pendente = null;
        if (!questao) return;
        const t = questao.tinta ?? { tracos: [], extra: 0 };
        try {
            const resp = await fetch(questao.tinta_url, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ tracos: t.tracos, extra: t.extra }),
                keepalive: true,
            });
            if (!resp.ok) throw new Error(resp.status);
        } catch (err) {
            alert('Não consegui salvar os rabiscos da questão.');
        }
    }
    window.addEventListener('pagehide', () => { if (pendente) salvar(); });

    function carregar(nova) {
        if (pendente && pendente !== nova) salvar();
        q = nova;
        historico = [];
        atual = null;
        vivo.removeAttribute('d');
        desenhar();
        pintarBarra();
    }

    // ---- desenho ----
    const escala = () => LARGURA / (area.clientWidth || LARGURA); // unidades por px
    function desenhar() {
        const { tracos, extra } = dados();
        extraEl.style.height = `${extra / escala()}px`;
        extraEl.classList.toggle('vazio', !extra);
        ajustar();
        gTracos.replaceChildren(...tracos.map((t, i) => svgEl('path', { d: caminho(t), class: `tinta ${t.c}`, 'data-i': i })));
    }
    function ajustar() {
        const k = escala();
        svg.setAttribute('viewBox', `0 0 ${LARGURA} ${Math.max(1, area.clientHeight * k)}`);
        extraEl.style.height = `${dados().extra / k}px`;
    }
    new ResizeObserver(ajustar).observe(area);

    // Editando a questão, a tinta some (o texto vira campos de edição).
    if (qed) new MutationObserver(() => svg.classList.toggle('oculta', !qed.hidden)).observe(qed, { attributes: true, attributeFilter: ['hidden'] });

    const ponto = e => {
        const r = area.getBoundingClientRect();
        const k = escala();
        return [Math.round((e.clientX - r.left) * k * 10) / 10, Math.round((e.clientY - r.top) * k * 10) / 10];
    };
    const podeDesenhar = e => ligado && q && qed?.hidden !== false && (e.pointerType === 'pen' || (e.pointerType === 'mouse' && e.button === 0));

    segurarCaneta(e => ligado && area.contains(e.target));

    area.addEventListener('pointerdown', e => {
        if (!podeDesenhar(e) && !(ligado && e.pointerType === 'pen' && e.buttons & 34)) return;
        // Botão lateral (2) ou ponta de borracha (32) apagam, como no livro.
        atual = { id: e.pointerId, x0: e.clientX, y0: e.clientY, moveu: false, apagar: borracha || !!(e.buttons & 34), primeiro: e };
        e.preventDefault(); // sem seleção de texto ao arrastar (o clique de um toque continua)
    }, true);

    area.addEventListener('pointermove', e => {
        if (!atual || e.pointerId !== atual.id) return;
        if (!atual.moveu) {
            if (Math.hypot(e.clientX - atual.x0, e.clientY - atual.y0) < MOVER) return;
            atual.moveu = true;
            try { area.setPointerCapture(e.pointerId); } catch (err) { /* ponteiro já solto */ }
            window.getSelection()?.removeAllRanges();
            if (atual.apagar) { atual.apagando = new Set(); apagarEm(ponto(atual.primeiro)); }
            else {
                const s = e.pointerType !== 'pen';
                const [x, y] = ponto(atual.primeiro);
                atual.traco = { c: tinta, p: [x, y, s ? 0.5 : arred(atual.primeiro.pressure)] };
                if (s) atual.traco.s = 1;
                vivo.setAttribute('class', `tinta ${tinta}`);
            }
        }
        e.preventDefault();
        if (atual.apagando) { apagarEm(ponto(e)); return; }
        const juntos = e.getCoalescedEvents?.();
        for (const ev of juntos?.length ? juntos : [e]) {
            const [x, y] = ponto(ev);
            const p = atual.traco.p;
            if (Math.hypot(x - p[p.length - 3], y - p[p.length - 2]) < 1) continue;
            p.push(x, y, atual.traco.s ? 0.5 : arred(ev.pressure));
        }
        vivo.setAttribute('d', caminho(atual.traco, false));
    });

    const fim = e => {
        if (!atual || e.pointerId !== atual.id) return;
        const a = atual;
        atual = null;
        vivo.removeAttribute('d');
        if (!a.moveu) return; // toque: segue como clique normal
        engolirClique();
        if (a.apagando) {
            if (a.apagando.size) mudar({ tracos: dados().tracos.filter((_, i) => !a.apagando.has(i)) });
            return;
        }
        if (a.traco.p.length < 6) return;
        // Escreveu perto do fim da área: abre mais espaço embaixo para continuar a conta.
        const fundo = Math.max(...a.traco.p.filter((_, i) => i % 3 === 1));
        const altura = area.clientHeight * escala();
        const extra = fundo > altura - 30 ? Math.min(4000, dados().extra + 300) : dados().extra;
        mudar({ tracos: [...dados().tracos, a.traco], extra });
    };
    area.addEventListener('pointerup', fim);
    area.addEventListener('pointercancel', fim);

    // O clique que o navegador dispara ao fim de um traço não pode escolher a alternativa.
    function engolirClique() {
        const parar = ev => { ev.stopPropagation(); ev.preventDefault(); };
        document.addEventListener('click', parar, { capture: true, once: true });
        setTimeout(() => document.removeEventListener('click', parar, { capture: true }), 350);
    }

    function apagarEm([x, y]) {
        dados().tracos.forEach((t, i) => {
            if (atual.apagando.has(i)) return;
            for (let j = 0; j < t.p.length; j += 3) {
                if (Math.hypot(t.p[j] - x, t.p[j + 1] - y) <= RAIO_BORRACHA + (TINTAS[t.c]?.tam ?? 4) / 2) {
                    atual.apagando.add(i);
                    gTracos.querySelector(`[data-i="${i}"]`)?.classList.add('apagando');
                    return;
                }
            }
        });
    }

    // A tela de refazer avisa quando troca de questão (script da página, que roda antes deste módulo).
    window.addEventListener('questao:mostrada', e => carregar(e.detail));
    if (window.questaoAtual) carregar(window.questaoAtual);
    pintarBarra();
}
