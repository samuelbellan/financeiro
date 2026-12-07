// Nota num ponto do texto (resumo do livro e lei seca): botão direito do mouse ou dois toques da
// caneta abrem um menu ali mesmo; "Adicionar nota" deixa só um ícone no texto, e o ícone abre a nota
// num modal. A nota tem texto e tinta: a caneta escreve/desenha em qualquer lugar da folha (por cima
// do texto também); o dedo rola e o teclado digita. "🎤 Falar" grava uma nota falada: o áudio vai
// para o servidor (NotaAudioController), que devolve a transcrição do Gemini; a nota guarda a lista.
// Formato: { texto, tracos, altura, audios: [{ id, dur, txt }] } (tinta.js).
import './nota-ponto.css';
import { LARGURA, caminho, svgEl, arred, tamanho } from './tinta.js';
import { montarEstojo, pintarPath, raioBorracha, seguirReta, tracoDa } from './pena.js';
import { segurarCaneta } from './segurar.js';
import { el } from './livro/util.js';

const ALTURA_MIN = 420; // em unidades da largura 1000
const ALTURA_MAX = 6000;
const LETRA = /[\p{L}\p{N}]/u;

/** Sem a nota estar vazia (sem texto e sem traço) ela não é guardada. */
export const notaVazia = d => !(d?.texto ?? '').trim() && !(d?.tracos ?? []).length && !(d?.audios ?? []).length;

/** Resumo da nota para o title do ícone. */
export function dicaDaNota(d) {
    const t = (d?.texto ?? '').trim().split('\n')[0].slice(0, 120);
    const n = (d?.tracos ?? []).length;
    const falada = (d?.audios ?? []).map(a => (a.txt ?? '').trim()).find(Boolean)?.split('\n')[0].slice(0, 120);
    if (t) return `Nota: ${t}`;
    if ((d?.audios ?? []).length) return falada ? `Nota falada: ${falada}` : 'Nota falada';
    return n ? 'Nota à mão' : 'Nota';
}

/** Avança a posição até o fim da palavra (a nota não parte uma palavra ao meio). */
export function fimDaPalavra(texto, i) {
    const cs = Array.from(texto);
    while (i < cs.length && LETRA.test(cs[i])) i++;
    return i;
}

// ---- menu (botão direito / dois toques da caneta) -----------------------------------------------
let menu = null;
function fecharMenu() { if (menu) { menu.remove(); menu = null; } }

function abrirMenu(x, y, itens) {
    fecharMenu();
    if (!itens.length) return;
    menu = el('div', { class: 'np-menu', role: 'menu' });
    for (const it of itens) {
        const b = el('button', { type: 'button', role: 'menuitem' }, el('span', { class: 'np-ico', 'aria-hidden': 'true' }, it.icone ?? ''), it.rotulo);
        b.addEventListener('click', () => { fecharMenu(); it.acao(); });
        menu.append(b);
    }
    document.body.append(menu);
    const larg = menu.offsetWidth, alt = menu.offsetHeight;
    const vw = document.documentElement.clientWidth, vh = window.innerHeight;
    menu.style.left = `${Math.max(8, Math.min(x, vw - larg - 8)) + window.scrollX}px`;
    menu.style.top = `${(y + alt + 8 > vh ? Math.max(8, y - alt) : y) + window.scrollY}px`;
    menu.querySelector('button')?.focus({ preventScroll: true });
}
document.addEventListener('pointerdown', e => { if (menu && !menu.contains(e.target)) fecharMenu(); }, true);
document.addEventListener('keydown', e => { if (e.key === 'Escape') fecharMenu(); });
window.addEventListener('scroll', fecharMenu, { passive: true });
window.addEventListener('resize', fecharMenu);

/**
 * Liga o menu num contêiner. itens({ x, y, alvo }) devolve [{ icone, rotulo, acao }] (vazio = não abre).
 * Shift + botão direito continua abrindo o menu do navegador.
 */
export function instalarMenuNota(container, itens) {
    container.addEventListener('contextmenu', e => {
        if (e.shiftKey || e.target.closest('input, textarea, select, .rascunho, .np-menu')) return;
        const lista = itens({ x: e.clientX, y: e.clientY, alvo: e.target });
        if (!lista.length) return;
        e.preventDefault();
        abrirMenu(e.clientX, e.clientY, lista);
    });

    // Dois toques da caneta: dois "taps" (sem arrastar) em menos de 400 ms, perto um do outro.
    let baixo = null;
    let ultimo = null;
    container.addEventListener('pointerdown', e => {
        if (e.pointerType === 'pen') baixo = { x: e.clientX, y: e.clientY, t: e.timeStamp };
    }, true);
    container.addEventListener('pointerup', e => {
        if (e.pointerType !== 'pen' || !baixo) return;
        const tap = Math.hypot(e.clientX - baixo.x, e.clientY - baixo.y) < 10 && e.timeStamp - baixo.t < 350;
        baixo = null;
        if (!tap || e.target.closest('input, textarea, select, button, a, .rascunho, .nota-ponto')) { ultimo = null; return; }
        if (ultimo && e.timeStamp - ultimo.t < 400 && Math.hypot(e.clientX - ultimo.x, e.clientY - ultimo.y) < 28) {
            ultimo = null;
            const lista = itens({ x: e.clientX, y: e.clientY, alvo: e.target });
            if (!lista.length) return;
            // O duplo toque também seleciona a palavra: limpa depois que o navegador terminar.
            setTimeout(() => window.getSelection()?.removeAllRanges(), 0);
            setTimeout(() => abrirMenu(e.clientX, e.clientY, lista), 0);
            return;
        }
        ultimo = { x: e.clientX, y: e.clientY, t: e.timeStamp };
    }, true);
}

// ---- modal da nota -------------------------------------------------------------------------------
// Enquanto a caneta encosta na folha, a página não rola (o dedo continua rolando).
segurarCaneta(e => !!e.target?.closest?.('.np-papel'));

let dlg = null;

function montarDialogo() {
    const d = el('dialog', { class: 'np-dlg', 'aria-labelledby': 'np-titulo' });
    d.innerHTML = `
        <header>
            <div><h2 id="np-titulo">Nota</h2><small class="np-onde"></small></div>
            <button type="button" class="np-x" aria-label="Fechar" title="Fechar (salva)">✕</button>
        </header>
        <div class="np-ferr" role="toolbar" aria-label="Tinta"></div>
        <div class="np-folha">
            <div class="np-audios" hidden></div>
            <div class="np-papel">
                <textarea class="np-texto" maxlength="5000" placeholder="Escreva com o teclado ou com a caneta em qualquer lugar da folha…" aria-label="Texto da nota"></textarea>
                <svg class="np-tinta" aria-hidden="true"><g></g><path class="vivo"></path></svg>
            </div>
        </div>
        <footer>
            <button type="button" class="btn np-apagar">Apagar nota</button>
            <span class="np-status" role="status"></span>
            <button type="button" class="btn main np-ok">Concluir</button>
        </footer>`;
    document.body.append(d);
    return d;
}

/**
 * Abre a nota. dados = { texto, tracos, altura }; onde = texto curto do lugar (ex.: "art. 5º").
 * aoSalvar(dados) → Promise<bool>; aoApagar() → Promise<bool>. Fechar (✕, Esc, Concluir, fora) salva.
 * falar: já abre gravando a nota falada (🎤 da caixa de seleção do refazer questões).
 * contexto: { trecho, questao_id, capitulo_id } do lugar da nota, para o Gemini verificar o raciocínio
 * (somado ao da página: questão aberta e capítulo do livro).
 */
export function abrirNota({ dados, titulo = 'Nota', onde = '', aoSalvar, aoApagar, falar = false, contexto = null }) {
    dlg ??= montarDialogo();
    const d = dlg;
    const area = d.querySelector('.np-texto');
    const papel = d.querySelector('.np-papel');
    const svg = d.querySelector('.np-tinta');
    const gTracos = svg.querySelector('g');
    const vivo = svg.querySelector('.vivo');
    const ferr = d.querySelector('.np-ferr');
    const status = d.querySelector('.np-status');

    const nota = { texto: dados?.texto ?? '', tracos: structuredClone(dados?.tracos ?? []), altura: Math.max(ALTURA_MIN, dados?.altura ?? ALTURA_MIN), audios: structuredClone(dados?.audios ?? []) };
    const comparar = () => JSON.stringify({ texto: nota.texto, tracos: nota.tracos, audios: nota.audios });
    const original = comparar();
    const listaAudios = d.querySelector('.np-audios');
    // Pena e borracha do estojo comum (pena.js), iguais às do resumo e das questões.
    let ferramenta = 'caneta';
    try { if (localStorage.getItem('nota-pena') === 'marca') ferramenta = 'marca'; } catch (err) { /* sem armazenamento */ }
    let borracha = false;
    let mouseDesenha = false;
    let fechando = false;

    d.querySelector('#np-titulo').textContent = titulo;
    d.querySelector('.np-onde').textContent = onde;
    area.value = nota.texto;
    status.textContent = '';

    // ---- ferramentas ----
    ferr.replaceChildren();
    const botao = (rotulo, dica, fn) => {
        const b = el('button', { type: 'button', title: dica, 'aria-label': dica }, rotulo);
        b.addEventListener('click', fn);
        ferr.append(b);
        return b;
    };
    d._estojo?.destruir(); // o diálogo é reaproveitado entre notas
    const estojo = d._estojo = montarEstojo({
        usar: f => {
            if (f === 'borracha') borracha = true;
            else { ferramenta = f; borracha = false; try { localStorage.setItem('nota-pena', f); } catch (err) { /* sem armazenamento */ } }
            pintar();
        },
        ativa: () => borracha ? 'borracha' : ferramenta,
        larguraPx: () => papel.clientWidth,
    });
    ferr.append(...estojo.botoes, estojo.borracha);
    const bDesfazer = botao('↶', 'Desfazer o último traço', () => { nota.tracos.pop(); desenhar(); });
    ferr.append(el('span', { class: 'np-esp' }));
    const bMouse = botao('✍ Mouse desenha', 'Desenhar também com o mouse ou o dedo (a caneta sempre desenha)', () => { mouseDesenha = !mouseDesenha; pintar(); });
    const bMais = botao('+ folha', 'Aumentar a folha', () => { nota.altura = Math.min(ALTURA_MAX, nota.altura + 300); ajustar(); });
    const gravador = montarGravador({ ferr, status, nota, aoMudar: () => mostrarAudios() });
    if (!gravador.disponivel) gravador.botao.title = 'Gravação indisponível aqui (precisa do endereço https e do microfone liberado)';
    const esp = ferr.querySelector('.np-esp');
    gravador.elementos.forEach(e => ferr.insertBefore(e, esp));
    const ctxNota = contextoDaNota({ onde, ...(contexto ?? {}) });
    function mostrarAudios() { pintarAudios(listaAudios, nota, area, status, () => mostrarAudios(), ctxNota); }
    mostrarAudios();
    function pintar() {
        estojo.pintar();
        bMouse.setAttribute('aria-pressed', String(mouseDesenha));
        papel.classList.toggle('desenhando', mouseDesenha);
    }
    pintar();

    // ---- tamanho: a folha é a maior entre o texto, o último traço e a altura mínima ----
    const escala = () => LARGURA / (papel.clientWidth || LARGURA);
    function ajustar() {
        const k = escala();
        area.style.height = 'auto';
        const fundoTinta = nota.tracos.reduce((m, t) => { for (let i = 1; i < t.p.length; i += 3) m = Math.max(m, t.p[i]); return m; }, 0);
        const alturaUn = Math.max(nota.altura, Math.ceil(area.scrollHeight * k) + 40, Math.ceil(fundoTinta) + 80);
        const px = alturaUn / k;
        papel.style.height = `${px}px`;
        area.style.height = `${px}px`;
        svg.setAttribute('viewBox', `0 0 ${LARGURA} ${alturaUn}`);
        nota.altura = Math.min(ALTURA_MAX, Math.max(nota.altura, Math.ceil(fundoTinta) + 80));
    }
    function desenhar() {
        gTracos.replaceChildren(...nota.tracos.map((t, i) => { const p = svgEl('path', { d: caminho(t), 'data-i': i }); pintarPath(p, t); return p; }));
        bDesfazer.disabled = !nota.tracos.length;
        ajustar();
    }

    // ---- traço ----
    const ponto = e => {
        const r = papel.getBoundingClientRect();
        const k = LARGURA / r.width;
        return [Math.round((e.clientX - r.left) * k * 10) / 10, Math.round((e.clientY - r.top) * k * 10) / 10];
    };
    let atual = null;
    const desenha = e => e.pointerType === 'pen' || (mouseDesenha && (e.pointerType !== 'mouse' || e.button === 0));

    const aoBaixar = e => {
        if (!desenha(e)) return;
        e.preventDefault();
        e.stopPropagation();
        try { papel.setPointerCapture(e.pointerId); } catch (err) { /* já solto */ }
        if (borracha || (e.buttons & 34)) {
            atual = { id: e.pointerId, apagando: new Set() };
            apagarEm(ponto(e));
            return;
        }
        const [x, y] = ponto(e);
        const simula = e.pointerType !== 'pen';
        const traco = { ...tracoDa(ferramenta), p: [x, y, simula ? 0.5 : arred(e.pressure)] };
        if (simula) traco.s = 1;
        atual = { id: e.pointerId, traco, reta: seguirReta(traco, () => vivo.setAttribute('d', caminho(traco, false))) };
        pintarPath(vivo, traco);
        vivo.classList.add('vivo');
        vivo.setAttribute('d', caminho(traco, false));
    };
    const aoMover = e => {
        if (!atual || e.pointerId !== atual.id) return;
        if (atual.apagando) { apagarEm(ponto(e)); return; }
        const juntos = e.getCoalescedEvents?.();
        for (const ev of juntos?.length ? juntos : [e]) {
            const [x, y] = ponto(ev);
            const p = atual.traco.p;
            if (Math.hypot(x - p[p.length - 3], y - p[p.length - 2]) < 1) continue;
            if (!atual.reta.reta) p.push(x, y, atual.traco.s ? 0.5 : arred(ev.pressure));
            atual.reta.mover(x, y);
        }
        vivo.setAttribute('d', caminho(atual.traco, false));
    };
    const aoSoltar = e => {
        if (!atual || e.pointerId !== atual.id) return;
        const a = atual;
        atual = null;
        a.reta?.fim();
        vivo.removeAttribute('d');
        if (a.apagando) {
            if (a.apagando.size) nota.tracos = nota.tracos.filter((_, i) => !a.apagando.has(i));
            desenhar();
            return;
        }
        if (e.type === 'pointercancel' && a.traco.p.length < 6) return;
        nota.tracos.push(a.traco);
        const fundo = Math.max(...a.traco.p.filter((_, i) => i % 3 === 1));
        const k = escala();
        if (fundo > papel.clientHeight * k - 80) nota.altura = Math.min(ALTURA_MAX, Math.max(nota.altura, Math.ceil(fundo)) + 300);
        desenhar();
    };
    function apagarEm([x, y]) {
        nota.tracos.forEach((t, i) => {
            if (atual.apagando.has(i)) return;
            for (let j = 0; j < t.p.length; j += 3) {
                if (Math.hypot(t.p[j] - x, t.p[j + 1] - y) <= raioBorracha() + tamanho(t) / 2) {
                    atual.apagando.add(i);
                    gTracos.querySelector(`[data-i="${i}"]`)?.classList.add('apagando');
                    return;
                }
            }
        });
    }
    // Um único conjunto de ouvintes por diálogo (o diálogo é reaproveitado entre notas).
    d._ouvintes?.forEach(([alvo, tipo, fn, opc]) => alvo.removeEventListener(tipo, fn, opc));
    d._ouvintes = [
        [papel, 'pointerdown', aoBaixar, true],
        [papel, 'pointermove', aoMover, false],
        [papel, 'pointerup', aoSoltar, false],
        [papel, 'pointercancel', aoSoltar, false],
        [area, 'input', ajustar, false],
    ];
    d._ouvintes.forEach(([alvo, tipo, fn, opc]) => alvo.addEventListener(tipo, fn, opc));

    // ---- salvar / fechar ----
    async function fechar() {
        if (fechando) return;
        fechando = true;
        if (!(await gravador.terminar())) { fechando = false; return; }
        nota.texto = area.value.replace(/\s+$/u, '');
        const mudou = comparar() !== original;
        if (notaVazia(nota)) {
            status.textContent = 'Apagando…';
            if (!(await aoApagar())) { fechando = false; status.textContent = 'Não consegui apagar.'; return; }
        } else if (mudou) {
            status.textContent = 'Salvando…';
            if (!(await aoSalvar({ texto: nota.texto, tracos: nota.tracos, altura: nota.altura, audios: nota.audios }))) { fechando = false; status.textContent = 'Não salvou. Tente de novo.'; return; }
        }
        d.close();
    }
    d.querySelector('.np-x').onclick = fechar;
    d.querySelector('.np-ok').onclick = fechar;
    d.querySelector('.np-apagar').onclick = async () => {
        if (!notaVazia({ texto: area.value, tracos: nota.tracos, audios: nota.audios }) && !confirm('Apagar esta nota?')) return;
        gravador.descartar();
        area.value = '';
        nota.tracos = [];
        nota.audios = [];
        await fechar();
    };
    d.oncancel = e => { e.preventDefault(); fechar(); };
    d.onclick = e => { if (e.target === d) fechar(); }; // clique no fundo
    area.onkeydown = e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); fechar(); } };

    d.showModal();
    desenhar();
    requestAnimationFrame(ajustar);
    if (falar && gravador.disponivel) gravador.botao.click();
    else if (!nota.tracos.length && matchMedia('(pointer: fine)').matches) area.focus();
}

// ---- nota falada ---------------------------------------------------------------------------------
const cfgAudio = () => {
    const m = document.querySelector('meta[name="nota-audio"]');
    return m ? { url: m.content, csrf: m.dataset.csrf } : null;
};
const tempo = seg => `${Math.floor(seg / 60)}:${String(Math.floor(seg % 60)).padStart(2, '0')}`;

async function enviarAudio(url, corpo) {
    const c = cfgAudio();
    try {
        const r = await fetch(url, { method: 'POST', body: corpo, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': c.csrf, 'X-Requested-With': 'XMLHttpRequest' } });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) return { erro: r.status === 419 ? 'Sua sessão expirou. Recarregue a página.' : (j.message || 'Não consegui enviar o áudio.') };
        return j;
    } catch (e) {
        return { erro: 'Sem conexão com o servidor.' };
    }
}

/**
 * Botão "🎤 Falar" do modal. Gravando, vira "⏹ Parar 0:12" com um medidor do nível do microfone; ao
 * parar, manda o áudio e acrescenta { id, dur, txt } em nota.audios. terminar() para e espera o envio
 * (fechar o modal salva junto). Gravação muda (comum com fone Bluetooth no Android, que entrega só
 * silêncio) não é enviada: avisa e oferece escolher outro microfone (guardado no aparelho).
 */
const MIC_SALVO = 'np-microfone';
const PICO_COM_SOM = 0.02; // ~ -34 dB: abaixo disso a gravação inteira é tratada como muda

export function montarGravador({ status, nota, aoMudar }) {
    const disponivel = !!(cfgAudio() && navigator.mediaDevices?.getUserMedia && window.MediaRecorder);
    const botao = el('button', { type: 'button', class: 'np-falar', title: 'Gravar uma nota falada (transcrita automaticamente)', 'aria-label': 'Gravar nota falada' }, '🎤 Falar');
    const nivel = el('span', { class: 'np-nivel', hidden: true, 'aria-hidden': 'true' }, el('i'));
    const seletor = el('select', { class: 'np-mic', hidden: true, title: 'Microfone da nota falada', 'aria-label': 'Microfone' });
    botao.disabled = !disponivel;
    let rec = null, stream = null, pedacos = [], inicio = 0, relogio = null, envio = null, descartado = false;
    let parada = null; // resolvida quando o onstop termina (e o envio, se houver, já começou)
    let ctx = null, pico = 0, avisouMudo = false;

    const pintar = () => {
        const gravando = rec?.state === 'recording';
        botao.classList.toggle('gravando', gravando);
        botao.setAttribute('aria-pressed', String(gravando));
        botao.textContent = gravando ? `⏹ Parar ${tempo((Date.now() - inicio) / 1000)}` : envio ? '⏳ Enviando…' : '🎤 Falar';
        botao.disabled = !disponivel || (!!envio && !gravando);
        nivel.hidden = !gravando;
        seletor.disabled = gravando || !!envio;
    };

    /** Lista os microfones (os nomes só aparecem depois da permissão) e mostra a escolha se houver mais de um. */
    async function listarMicrofones() {
        const mics = (await navigator.mediaDevices.enumerateDevices().catch(() => [])).filter(d => d.kind === 'audioinput' && d.deviceId);
        const salvo = localStorage.getItem(MIC_SALVO) || '';
        seletor.replaceChildren(el('option', { value: '' }, 'Microfone padrão'),
            ...mics.filter(d => d.deviceId !== 'default').map((d, i) => el('option', { value: d.deviceId, selected: d.deviceId === salvo }, d.label || `Microfone ${i + 1}`)));
        seletor.hidden = mics.length < 2;
    }
    seletor.addEventListener('change', () => {
        if (seletor.value) localStorage.setItem(MIC_SALVO, seletor.value); else localStorage.removeItem(MIC_SALVO);
        status.textContent = 'Microfone trocado. Toque em Falar para gravar.';
    });

    async function abrirMicrofone() {
        const base = { echoCancellation: true, noiseSuppression: true };
        const salvo = localStorage.getItem(MIC_SALVO);
        if (salvo) {
            try { return await navigator.mediaDevices.getUserMedia({ audio: { ...base, deviceId: { exact: salvo } } }); } catch (e) { localStorage.removeItem(MIC_SALVO); }
        }
        return navigator.mediaDevices.getUserMedia({ audio: base });
    }

    /** Mede o pico do microfone enquanto grava: anima o medidor e avisa se nada chega. */
    function medir() {
        pico = 0;
        avisouMudo = false;
        try {
            ctx = new (window.AudioContext || window.webkitAudioContext)();
            const an = ctx.createAnalyser();
            an.fftSize = 1024;
            ctx.createMediaStreamSource(stream).connect(an);
            const buf = new Float32Array(an.fftSize);
            const barra = nivel.firstChild;
            const passo = () => {
                if (!ctx) return;
                an.getFloatTimeDomainData(buf);
                let m = 0;
                for (const v of buf) m = Math.max(m, Math.abs(v));
                pico = Math.max(pico, m);
                barra.style.transform = `scaleX(${Math.min(1, m * 3).toFixed(3)})`;
                if (!avisouMudo && pico < PICO_COM_SOM && Date.now() - inicio > 3000) {
                    avisouMudo = true;
                    status.textContent = 'Não está chegando som do microfone. Com fone Bluetooth isso é comum: pare e escolha outro microfone ao lado do botão (ou desconecte o fone).';
                    seletor.hidden = seletor.options.length < 2;
                }
                requestAnimationFrame(passo);
            };
            passo();
        } catch (e) {
            ctx = null;
            pico = 1; // sem como medir: não bloqueia o envio
        }
    }

    async function comecar() {
        try {
            stream = await abrirMicrofone();
        } catch (e) {
            status.textContent = 'Sem acesso ao microfone. Libere o microfone para este site.';
            return;
        }
        listarMicrofones();
        const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'].find(t => MediaRecorder.isTypeSupported(t)) || '';
        rec = new MediaRecorder(stream, mime ? { mimeType: mime, audioBitsPerSecond: 64000 } : undefined);
        pedacos = [];
        descartado = false;
        rec.ondataavailable = e => { if (e.data.size) pedacos.push(e.data); };
        let fimParada;
        parada = new Promise(r => { fimParada = r; });
        rec.onstop = () => {
            clearInterval(relogio);
            stream.getTracks().forEach(t => t.stop());
            ctx?.close().catch(() => {});
            ctx = null;
            const dur = Math.round((Date.now() - inicio) / 1000);
            const blob = new Blob(pedacos, { type: rec.mimeType || 'audio/webm' });
            rec = null;
            parada = null;
            if (!descartado && pico < PICO_COM_SOM) {
                status.textContent = 'A gravação ficou muda (o microfone não mandou som) e não foi enviada. Escolha outro microfone ao lado do botão ou desconecte o fone Bluetooth e grave de novo.';
                seletor.hidden = seletor.options.length < 2;
            } else if (!descartado && blob.size >= 1000) {
                envio = enviar(blob, dur).finally(() => { envio = null; pintar(); });
            }
            pintar();
            fimParada();
        };
        inicio = Date.now();
        rec.start(1000);
        medir();
        relogio = setInterval(pintar, 500);
        status.textContent = 'Gravando… fale à vontade e toque em Parar.';
        pintar();
    }

    async function enviar(blob, dur) {
        status.textContent = 'Enviando e transcrevendo…';
        const ext = blob.type.includes('mp4') ? 'm4a' : blob.type.includes('ogg') ? 'ogg' : 'webm';
        const f = new FormData();
        f.append('arquivo', blob, `nota.${ext}`);
        f.append('duracao', String(dur));
        const r = await enviarAudio(cfgAudio().url, f);
        if (r.erro) { status.textContent = r.erro; return false; }
        nota.audios.push({ id: r.id, dur: r.dur ?? dur, txt: r.txt });
        status.textContent = r.transcrito ? 'Nota falada transcrita.' : 'Áudio salvo; a transcrição falhou (toque em Transcrever no áudio).';
        aoMudar();
        return true;
    }

    botao.addEventListener('click', () => { if (rec?.state === 'recording') rec.stop(); else if (!envio) comecar(); });
    pintar();
    if (disponivel) listarMicrofones();

    return {
        elementos: [botao, nivel, seletor],
        botao,
        disponivel,
        /** Para a gravação e espera o envio; false se o envio falhou e o usuário quer ficar. */
        async terminar() {
            if (rec?.state === 'recording') rec.stop();
            if (parada) await parada;
            if (!envio) return true;
            const ok = await envio;
            return ok || confirm('O áudio não foi enviado. Fechar mesmo assim (a gravação se perde)?');
        },
        descartar() { descartado = true; if (rec?.state === 'recording') rec.stop(); },
    };
}

/**
 * Contexto da página para a verificação: a questão aberta no refazer (window.questaoAtual) e o que
 * a página declara em <script type="application/json" id="nota-contexto"> (ex.: capitulo_id do livro).
 */
export function contextoDaNota(extra = {}) {
    let base = {};
    try { base = JSON.parse(document.getElementById('nota-contexto')?.textContent || '{}'); } catch (e) { /* sem contexto */ }
    if (window.questaoAtual?.id) base.questao_id = window.questaoAtual.id;
    return { ...base, ...extra };
}

/** Correções já pedidas nesta página, por id do áudio (a lista é repintada a toda hora). */
const verificacoes = new Map();

/** A correção guardada no servidor para o áudio, ou null (sem correção / sem conexão). */
async function buscarVerificacao(c, id) {
    try {
        const r = await fetch(`${c.url}/${id}/verificacao`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!r.ok) return null;
        const j = await r.json();
        return j?.html ? j : null;
    } catch (e) {
        return null;
    }
}

function porNoTexto(area, txt) {
    if (typeof area === 'function') { area(txt); return; }
    area.value = area.value.replace(/\s+$/u, '') + (area.value.trim() ? '\n\n' : '') + txt;
    area.dispatchEvent(new Event('input'));
}

/**
 * Lista dos áudios da nota: player, transcrição, "Pôr no texto", verificar o raciocínio com o
 * Gemini, transcrever de novo e tirar.
 * area: o textarea da nota, ou uma função que recebe a transcrição (aba Minhas anotações).
 * contexto: o que vai junto na verificação (sem ele, o da página: contextoDaNota()).
 */
export function pintarAudios(caixa, nota, area, status, repintar, contexto = null) {
    caixa.hidden = !nota.audios.length;
    const c = cfgAudio();
    caixa.replaceChildren(...nota.audios.map((a, i) => {
        const player = el('audio', { controls: true, preload: 'metadata', src: c ? `${c.url}/${a.id}` : '' });
        const txt = (a.txt ?? '').trim();
        const corpo = el('p', { class: 'np-transcricao' + (txt ? '' : ' vazia') }, txt || (a.txt === '' ? 'Sem fala no áudio.' : 'Sem transcrição.'));
        const acoes = el('div', { class: 'np-audio-acoes' });
        const acao = (rotulo, dica, fn) => { const b = el('button', { type: 'button', title: dica }, rotulo); b.addEventListener('click', fn); acoes.append(b); return b; };
        const caixaVerif = el('div', { class: 'np-verif' });
        caixaVerif.hidden = true;
        let bVerif = null;
        const mostrarVerif = v => {
            caixaVerif.hidden = false;
            const corpoV = el('div', { class: 'np-verif-corpo' });
            corpoV.innerHTML = v.html; // HTML limpo no servidor (Markdown sem HTML de entrada)
            const acoesV = el('div', { class: 'np-audio-acoes' });
            const bV = (rotulo, dica, fn) => { const b = el('button', { type: 'button', title: dica }, rotulo); b.addEventListener('click', fn); acoesV.append(b); };
            bV('↧ Pôr no texto', 'Copiar a correção para o texto da nota', () => porNoTexto(area, 'Correção do Gemini:\n' + corpoV.innerText.trim()));
            bV('↻ De novo', 'Pedir outra correção', () => verificar(true));
            bV('✕', 'Esconder a correção', () => { verificacoes.set(a.id, null); caixaVerif.hidden = true; });
            caixaVerif.replaceChildren(el('div', { class: 'np-verif-topo' }, el('strong', {}, '🧠 Correção do Gemini'), v.em ? el('small', {}, v.em) : ''), corpoV, acoesV);
        };
        async function verificar(refazer = false) {
            if (bVerif) bVerif.disabled = true;
            caixaVerif.hidden = false;
            caixaVerif.replaceChildren(el('div', { class: 'np-verif-carregando' }, 'O Gemini está conferindo o raciocínio…'));
            const ctx = contexto ?? contextoDaNota();
            const f = new FormData();
            for (const k of ['questao_id', 'capitulo_id', 'trecho', 'onde']) {
                if (ctx[k]) f.append(k, String(ctx[k]).slice(0, k === 'trecho' ? 20000 : 300));
            }
            if (refazer) f.append('refazer', '1');
            const r = await enviarAudio(`${c.url}/${a.id}/verificar`, f);
            if (bVerif) bVerif.disabled = false;
            if (r.erro) { caixaVerif.replaceChildren(el('div', { class: 'np-verif-carregando erro' }, r.erro)); return; }
            verificacoes.set(a.id, r);
            mostrarVerif(r);
        }
        if (txt) {
            acao('↧ Pôr no texto', 'Copiar a transcrição para o texto da nota', () => porNoTexto(area, txt));
            if (c) bVerif = acao('🧠 Verificar', 'O Gemini confere se o raciocínio está certo', () => verificar());
        }
        if (verificacoes.get(a.id)) mostrarVerif(verificacoes.get(a.id));
        else if (txt && c && !verificacoes.has(a.id)) {
            // Correção feita em outro aparelho (ex.: no tablet): o servidor guarda, a página busca.
            verificacoes.set(a.id, null);
            buscarVerificacao(c, a.id).then(v => { if (v) { verificacoes.set(a.id, v); if (caixaVerif.isConnected) mostrarVerif(v); else repintar(); } });
        }
        if (a.txt == null && c) {
            const b = acao('↻ Transcrever', 'Pedir a transcrição de novo', async () => {
                b.disabled = true;
                status.textContent = 'Transcrevendo…';
                const r = await enviarAudio(`${c.url}/${a.id}/transcrever`, null);
                if (r.erro) { status.textContent = r.erro; b.disabled = false; return; }
                a.txt = r.txt;
                status.textContent = 'Transcrito.';
                repintar();
            });
        }
        acao('✕', 'Tirar este áudio da nota', () => {
            if (!confirm('Tirar este áudio da nota?')) return;
            nota.audios.splice(i, 1);
            repintar();
        });
        return el('div', { class: 'np-audio' },
            el('div', { class: 'np-audio-topo' }, el('span', { class: 'np-audio-ico', 'aria-hidden': 'true' }, '🎤'), player, a.dur ? el('small', {}, tempo(a.dur)) : ''),
            corpo, acoes, caixaVerif);
    }));
}
