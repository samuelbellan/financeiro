// Aba "Minhas anotações" do capítulo: uma folha livre, estilo caderno/Paint, para jogar o que vier
// à cabeça. Caneta (e marca-texto) em qualquer lugar, caixas de texto que se arrastam, imagens
// (enviar, colar ou soltar na folha) que se movem e redimensionam, e notas faladas transcritas.
// Tudo em unidades da largura da folha (1000), então o desenho e os objetos escalam juntos com a tela.
// Formato validado de novo no servidor (Documento::limparMinhasNotas): manter igual.
//   { papel, altura, tracos: [{ c, p, w? }], textos: [{ id, x, y, w, t, h?, c?, g? }], imagens: [{ id, a, x, y, w, r }], audios }
import './minhas-notas.css';
import { LARGURA, caminho, svgEl, tamanho } from '../tinta.js';
import { segurarCaneta } from '../segurar.js';
import { montarEstojo, pintarPath, raioBorracha, seguirReta, tracoDa } from '../pena.js';
import { montarGravador, pintarAudios } from '../nota-ponto.js';
import { api, el, guardar, ler, novoId } from './util.js';
import { limparHtml } from './colar-html.js';

const ALTURA_MIN = 1400;
const ALTURA_MAX = 20000;
const LINHA = 36;          // altura da pauta, em unidades (3,6% da largura)
const MOVER = 5;           // px: menos que isso é toque, não arrasto
const CRU = { cru: true }; // sem pressão: largura constante, como a caneta do resumo
const CORES = ['preto', 'azul', 'vermelho', 'verde'];
const PAPEIS = { pautado: 'Pautado', quadriculado: 'Quadriculado', pontilhado: 'Pontilhado', liso: 'Liso' };
const FERRAMENTAS = {
    caneta: ['✒', 'Caneta'],
    marca: ['🖍', 'Marca-texto'],
    borracha: ['⌫', 'Borracha (apaga traços; o botão lateral da caneta também apaga)'],
    texto: ['T', 'Texto: toque na folha para escrever com o teclado'],
    mover: ['✋', 'Mover: arraste textos e imagens; o canto da imagem muda o tamanho'],
};

const vazia = n => !n.tracos.length && !n.textos.length && !n.imagens.length && !n.audios.length;

/**
 * Monta a folha no painel. opc: { dados, urls: { minhasNotas, anexo, verAnexo }, marca (bolinha da aba),
 * salvo (status do topo) }.
 */
export function montarMinhasNotas(painel, opc) {
    const { urls } = opc;
    const nota = {
        papel: PAPEIS[opc.dados?.papel] ? opc.dados.papel : (PAPEIS[ler('mn-papel')] ? ler('mn-papel') : 'pautado'),
        altura: Math.max(ALTURA_MIN, Math.min(ALTURA_MAX, +opc.dados?.altura || ALTURA_MIN)),
        tracos: structuredClone(opc.dados?.tracos ?? []),
        textos: structuredClone(opc.dados?.textos ?? []),
        imagens: structuredClone(opc.dados?.imagens ?? []),
        audios: structuredClone(opc.dados?.audios ?? []),
    };
    let ferramenta = FERRAMENTAS[ler('mn-ferramenta')] ? ler('mn-ferramenta') : 'caneta';
    let cor = CORES.includes(ler('mn-cor')) ? ler('mn-cor') : 'azul';
    let espessura = [1, 2, 3].includes(+ler('mn-letra')) ? +ler('mn-letra') : 2; // tamanho da letra do texto novo
    let dedoDesenha = ler('mn-dedo') === '1';
    let selecionado = null;   // id do texto/imagem selecionado (ferramenta Mover)
    let ultimoTexto = null;   // última caixa de texto com foco (para cor e tamanho da letra)
    const desfazer = [], refazer = [];

    // ---- estrutura ----
    painel.replaceChildren();
    const ferr = el('div', { class: 'mn-ferr', role: 'toolbar', 'aria-label': 'Ferramentas das anotações' });
    const status = el('span', { class: 'mn-status', role: 'status', 'aria-live': 'polite' });
    const listaAudios = el('div', { class: 'mn-audios', hidden: true });
    const folha = el('div', { class: 'mn-folha' });
    const objetos = el('div', { class: 'mn-objetos' });
    const svg = svgEl('svg', { class: 'mn-tinta', 'aria-hidden': 'true' });
    const gTracos = svgEl('g');
    const vivo = svgEl('path');
    svg.append(gTracos, vivo);
    folha.append(objetos, svg);
    const dica = el('p', { class: 'mn-dica' }, 'Folha livre deste capítulo: escreva com a caneta, toque com o T para digitar, cole ou solte imagens e grave notas faladas. Salva sozinha.');
    const arquivo = el('input', { type: 'file', accept: 'image/*', multiple: true, hidden: true });
    painel.append(ferr, dica, listaAudios, el('div', { class: 'mn-rolo' }, folha), arquivo);
    // A barra gruda logo abaixo do topo do capítulo (que também é grudado).
    const topo = document.querySelector('[data-topo-fixo]');
    if (topo) new ResizeObserver(() => painel.style.setProperty('--topo-fixo-altura', `${topo.offsetHeight}px`)).observe(topo);

    // ---- barra de ferramentas ----
    const grupo = rotulo => { const g = el('div', { class: 'mn-grupo', role: 'group', 'aria-label': rotulo }); ferr.append(g); return g; };
    const botao = (pai, conteudo, dicaTxt, fn, extra = {}) => {
        const b = el('button', { type: 'button', title: dicaTxt, 'aria-label': dicaTxt, ...extra }, conteudo);
        b.addEventListener('click', fn);
        pai.append(b);
        return b;
    };
    // Tocar num botão não tira o foco da caixa de texto (a cor e o tamanho vão para ela).
    ferr.addEventListener('mousedown', e => { if (e.target.closest('button')) e.preventDefault(); });

    // Caneta, marca-texto e borracha: o estojo comum (pena.js), igual ao do resumo e das questões.
    const gFerr = grupo('Ferramenta');
    const PENAS_ESTOJO = ['caneta', 'marca', 'borracha'];
    const estojo = montarEstojo({
        usar: f => escolherFerramenta(f),
        ativa: () => PENAS_ESTOJO.includes(ferramenta) ? ferramenta : null,
        larguraPx: () => folha.clientWidth,
    });
    gFerr.append(...estojo.botoes, estojo.borracha);
    const bFerr = Object.entries(FERRAMENTAS).filter(([k]) => !PENAS_ESTOJO.includes(k)).map(([k, [ico, nome]]) =>
        [k, botao(gFerr, ico, nome, () => escolherFerramenta(k), { class: `mn-f-${k}` })]);

    // Cor e tamanho da letra das caixas de texto (a cor e a espessura da caneta ficam no estojo).
    const gCor = grupo('Cor do texto');
    const bCores = CORES.map(k => [k, botao(gCor, el('span', { class: `mn-cor ${k}` }), `Texto ${k}`, () => {
        cor = k;
        guardar('mn-cor', k);
        if (ferramenta !== 'texto' && !textoEmFoco()) escolherFerramenta('texto');
        const t = textoEmFoco();
        if (t) mudarTexto(t, { c: k === 'preto' ? undefined : k });
        pintarBarra();
    })]);

    const gEsp = grupo('Tamanho da letra');
    const bEsp = [1, 2, 3].map(w => [w, botao(gEsp, el('span', { class: `mn-letra l${w}` }, 'A'), ['Letra pequena', 'Letra média', 'Letra grande'][w - 1], () => {
        espessura = w;
        guardar('mn-letra', String(w));
        const t = textoEmFoco();
        if (t) mudarTexto(t, { g: w === 2 ? undefined : w });
        pintarBarra();
    })]);

    const gInserir = grupo('Inserir');
    botao(gInserir, '🖼 Imagem', 'Pôr uma imagem (também dá para colar com Ctrl+V ou soltar o arquivo na folha)', () => arquivo.click());
    const gravador = montarGravador({ status, nota, aoMudar: () => { mostrarAudios(); agendar(); } });
    if (!gravador.disponivel) gravador.botao.title = 'Gravação indisponível aqui (precisa do endereço https e do microfone liberado)';
    gInserir.append(...gravador.elementos);

    const gHist = grupo('Histórico');
    const bDesfazer = botao(gHist, '↶', 'Desfazer (Ctrl+Z)', () => voltar(desfazer, refazer));
    const bRefazer = botao(gHist, '↷', 'Refazer (Ctrl+Shift+Z)', () => voltar(refazer, desfazer));

    ferr.append(el('span', { class: 'mn-esp' }));
    const gFolha = grupo('Folha');
    const bDedo = botao(gFolha, '☝', 'Desenhar também com o dedo (sem isso, o dedo rola a página e só a caneta e o mouse desenham)', () => {
        dedoDesenha = !dedoDesenha;
        guardar('mn-dedo', dedoDesenha ? '1' : null);
        pintarBarra();
    });
    const selPapel = el('select', { class: 'mn-papel', title: 'Tipo de folha', 'aria-label': 'Tipo de folha' },
        ...Object.entries(PAPEIS).map(([k, n]) => el('option', { value: k }, n)));
    selPapel.value = nota.papel;
    selPapel.addEventListener('change', () => { nota.papel = selPapel.value; guardar('mn-papel', nota.papel); pintarPapel(); agendar(); });
    gFolha.append(selPapel);
    botao(gFolha, '+ folha', 'Aumentar a folha', () => { nota.altura = Math.min(ALTURA_MAX, nota.altura + 700); ajustar(); agendar(); });
    botao(gFolha, '🗑', 'Limpar a folha toda', () => {
        if (vazia(nota) || !confirm('Apagar tudo desta folha (traços, textos, imagens e áudios)?')) return;
        marcar();
        Object.assign(nota, { tracos: [], textos: [], imagens: [], audios: [], altura: ALTURA_MIN });
        tudo();
    }, { class: 'mn-limpar' });
    ferr.append(status);

    function escolherFerramenta(k) {
        ferramenta = k;
        guardar('mn-ferramenta', k);
        if (k !== 'mover') selecionar(null);
        if (k !== 'texto') document.activeElement?.closest?.('.mn-texto') && document.activeElement.blur();
        pintarBarra();
    }
    function pintarBarra() {
        bFerr.forEach(([k, b]) => b.setAttribute('aria-pressed', String(k === ferramenta)));
        estojo.pintar();
        const t = textoEmFoco();
        const corAtiva = t ? (t.c ?? 'preto') : cor;
        const espAtiva = t ? (t.g ?? 2) : espessura;
        bCores.forEach(([k, b]) => b.setAttribute('aria-pressed', String(k === corAtiva && (ferramenta === 'texto' || !!t))));
        bEsp.forEach(([w, b]) => b.setAttribute('aria-pressed', String(w === espAtiva)));
        bDedo.setAttribute('aria-pressed', String(dedoDesenha));
        bDesfazer.disabled = !desfazer.length;
        bRefazer.disabled = !refazer.length;
        folha.dataset.ferramenta = ferramenta;
        folha.classList.toggle('dedo-desenha', dedoDesenha && ['caneta', 'marca', 'borracha'].includes(ferramenta));
    }

    // ---- áudios ----
    function mostrarAudios() {
        pintarAudios(listaAudios, nota, txt => novoTexto({ t: txt, y: proximoY() }), status, () => { mostrarAudios(); agendar(); });
    }

    // ---- histórico ----
    const foto = () => JSON.stringify({ tracos: nota.tracos, textos: nota.textos, imagens: nota.imagens });
    function marcar() {
        desfazer.push(foto());
        if (desfazer.length > 80) desfazer.shift();
        refazer.length = 0;
        pintarBarra();
    }
    function voltar(de, para) {
        if (!de.length) return;
        para.push(foto());
        Object.assign(nota, JSON.parse(de.pop()));
        selecionar(null);
        tudo();
    }

    // ---- salvar ----
    let timer = null, salvando = false, sujo = false;
    function agendar() {
        sujo = true;
        status.textContent = 'Editando…';
        clearTimeout(timer);
        timer = setTimeout(salvar, 1200);
    }
    const corpo = () => ({ notas: vazia(nota) ? null : { ...nota, textos: nota.textos.filter(t => t.t.trim()) } });
    async function salvar() {
        clearTimeout(timer);
        if (salvando) { timer = setTimeout(salvar, 800); return; }
        if (!sujo) return;
        sujo = false;
        salvando = true;
        status.textContent = 'Salvando…';
        const r = await api(urls.minhasNotas, { method: 'PUT', body: corpo(), silencioso: true });
        salvando = false;
        if (!r) {
            sujo = true;
            status.textContent = 'Não salvou; tento de novo em instantes…';
            timer = setTimeout(salvar, 5000);
            return;
        }
        if (!sujo) status.textContent = `Salvo às ${r.salvo}`;
        if (opc.salvo) opc.salvo.textContent = `Anotações salvas às ${r.salvo}`;
        if (opc.marca) opc.marca.hidden = vazia(nota);
    }
    window.addEventListener('pagehide', () => {
        if (!sujo) return;
        const body = JSON.stringify(corpo());
        fetch(urls.minhasNotas, {
            method: 'PUT', body, credentials: 'same-origin', keepalive: body.length < 60000,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('input[name=_token]')?.value ?? opc.csrf },
        }).catch(() => {});
    });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden' && sujo) salvar(); });

    // ---- medidas ----
    const k = () => LARGURA / (folha.clientWidth || LARGURA); // unidades por px
    const ponto = e => {
        const r = folha.getBoundingClientRect();
        const kk = LARGURA / r.width;
        return [Math.round((e.clientX - r.left) * kk * 10) / 10, Math.round((e.clientY - r.top) * kk * 10) / 10];
    };
    const fundoDoConteudo = () => {
        let m = 0;
        for (const t of nota.tracos) for (let i = 1; i < t.p.length; i += 3) m = Math.max(m, t.p[i]);
        for (const im of nota.imagens) m = Math.max(m, im.y + im.w * im.r);
        for (const t of nota.textos) {
            const caixa = objetos.querySelector(`[data-id="${t.id}"]`);
            m = Math.max(m, t.y + (caixa ? caixa.offsetHeight * k() : LINHA));
        }
        return m;
    };
    /** Primeira linha livre abaixo de tudo (para áudio transcrito e texto colado). */
    const proximoY = () => Math.ceil((fundoDoConteudo() + LINHA / 2) / LINHA) * LINHA;
    /** Topo da parte da folha que está na tela (onde entra imagem nova). */
    function topoVisivel() {
        const r = folha.getBoundingClientRect();
        const topoTela = (document.querySelector('[data-topo-fixo]')?.offsetHeight ?? 0) + 16;
        return Math.max(LINHA, Math.round((topoTela - r.top) * k()));
    }
    function crescerAte(fundo) {
        if (fundo > nota.altura - 200) nota.altura = Math.min(ALTURA_MAX, Math.ceil(fundo) + 600);
    }
    function ajustar() {
        nota.altura = Math.max(ALTURA_MIN, nota.altura);
        folha.style.height = `${nota.altura / k()}px`;
        svg.setAttribute('viewBox', `0 0 ${LARGURA} ${nota.altura}`);
    }
    new ResizeObserver(ajustar).observe(folha);
    function pintarPapel() { folha.dataset.papel = nota.papel; selPapel.value = nota.papel; }

    // ---- desenho ----
    function desenhar() {
        gTracos.replaceChildren(...nota.tracos.map((t, i) => { const p = svgEl('path', { d: caminho(t, true, CRU), 'data-i': i }); pintarPath(p, t); return p; }));
    }

    // ---- objetos (textos e imagens) ----
    const pos = (n, o) => { n.style.left = `calc(${o.x} * .1cqw)`; n.style.top = `calc(${o.y} * .1cqw)`; n.style.width = `calc(${o.w} * .1cqw)`; };
    const verImagem = a => urls.verAnexo.replace(/\/0$/, `/${a}`);
    const textoPorId = id => nota.textos.find(t => t.id === id);
    const objetoPorId = id => textoPorId(id) ?? nota.imagens.find(i => i.id === id);
    function textoEmFoco() {
        const ativo = document.activeElement?.closest?.('.mn-texto');
        return ativo ? textoPorId(ativo.dataset.id) : null;
    }
    // Caixa de texto: editável com formatação. t = texto puro (sempre); h = HTML quando há formatação.
    const valor = t => t.h ?? t.t;
    function porNoEditor(ed, t) {
        if (t.h) ed.innerHTML = limparHtml(t.h); else ed.textContent = t.t;
        ed._v = valor(t);
    }
    function lerDoEditor(ed, tt) {
        const rico = ed.querySelector('*:not(br)');
        tt.t = ed.innerText.replace(/ /g, ' ').replace(/\n{3,}/g, '\n\n').replace(/\n+$/, '');
        if (rico) tt.h = ed.innerHTML; else delete tt.h;
        ed._v = valor(tt);
    }

    function alcas(n, id, canto) {
        const x = el('button', { type: 'button', class: 'mn-x', title: 'Tirar da folha', 'aria-label': 'Tirar da folha', tabindex: -1 }, '✕');
        x.addEventListener('click', () => tirar(id));
        const pega = el('span', { class: 'mn-pega', title: 'Arrastar', 'aria-hidden': 'true' }, '⠿');
        const lado = el('span', { class: canto ? 'mn-canto' : 'mn-lado', title: canto ? 'Mudar o tamanho' : 'Mudar a largura', 'aria-hidden': 'true' });
        n.append(pega, x, lado);
    }

    function caixaTexto(t) {
        const n = el('div', { class: 'mn-texto', 'data-id': t.id });
        const ed = el('div', { class: 'mn-editor', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', spellcheck: 'true',
            'aria-label': 'Texto da anotação (Ctrl+B negrito, Ctrl+I itálico, Ctrl+U sublinhado)', 'data-placeholder': 'Escreva…' });
        porNoEditor(ed, t);
        let antes = null;
        ed.addEventListener('focus', () => { antes = foto(); ultimoTexto = t.id; pintarBarra(); });
        ed.addEventListener('input', () => {
            const tt = textoPorId(t.id);
            if (!tt) return;
            if (antes) { desfazer.push(antes); refazer.length = 0; antes = null; pintarBarra(); }
            lerDoEditor(ed, tt);
            const fundo = tt.y + ed.offsetHeight * k();
            if (fundo > nota.altura - 200) { crescerAte(fundo); ajustar(); }
            agendar();
        });
        // Colar dentro da caixa: entra com a formatação de origem, já limpa.
        ed.addEventListener('paste', e => {
            const cd = e.clipboardData;
            if (!cd || [...cd.files].some(f => f.type.startsWith('image/'))) return; // imagem: a folha cuida
            const html = cd.getData('text/html');
            const limpo = html ? limparHtml(html) : '';
            e.preventDefault();
            if (limpo) document.execCommand('insertHTML', false, limpo);
            else document.execCommand('insertText', false, cd.getData('text/plain'));
        });
        ed.addEventListener('blur', () => {
            antes = null;
            setTimeout(pintarBarra, 0);
            const tt = textoPorId(t.id);
            if (tt && !tt.t.trim()) { nota.textos = nota.textos.filter(x => x.id !== t.id); n.remove(); agendar(); }
        });
        ed.addEventListener('keydown', e => { if (e.key === 'Escape') ed.blur(); });
        n.append(ed);
        alcas(n, t.id, false);
        return n;
    }

    function caixaImagem(im) {
        const n = el('div', { class: 'mn-img', 'data-id': im.id });
        const img = el('img', { src: verImagem(im.a), alt: '', draggable: 'false', loading: 'lazy' });
        img.style.aspectRatio = `1 / ${im.r}`;
        n.append(img);
        alcas(n, im.id, true);
        return n;
    }

    /** Sincroniza os elementos com nota.textos e nota.imagens sem recriar o que já existe (não perde o foco). */
    function pintarObjetos() {
        const ids = new Set();
        for (const t of nota.textos) {
            ids.add(t.id);
            let n = objetos.querySelector(`.mn-texto[data-id="${t.id}"]`);
            if (!n) { n = caixaTexto(t); objetos.append(n); }
            const ed = n.querySelector('.mn-editor');
            if (ed._v !== valor(t)) porNoEditor(ed, t);
            n.className = `mn-texto ${t.c ?? ''} g${t.g ?? 2}`;
            pos(n, t);
        }
        for (const im of nota.imagens) {
            ids.add(im.id);
            let n = objetos.querySelector(`.mn-img[data-id="${im.id}"]`);
            if (!n) { n = caixaImagem(im); objetos.prepend(n); } // imagens ficam por baixo dos textos
            pos(n, im);
        }
        objetos.querySelectorAll('[data-id]').forEach(n => { if (!ids.has(n.dataset.id)) n.remove(); });
        objetos.querySelectorAll('[data-id]').forEach(n => n.classList.toggle('sel', n.dataset.id === selecionado));
    }

    function tudo() {
        pintarPapel();
        desenhar();
        pintarObjetos();
        ajustar();
        mostrarAudios();
        pintarBarra();
        agendar();
    }

    function novoTexto({ x = 40, y, t = '', h = null, w = 620, focar = false }) {
        marcar();
        const caixa = { id: novoId(), x, y, w: Math.max(120, Math.min(w, LARGURA - x - 20)), t };
        if (h) caixa.h = h;
        if (cor !== 'preto') caixa.c = cor;
        if (espessura !== 2) caixa.g = espessura;
        nota.textos.push(caixa);
        crescerAte(y + LINHA * 2);
        pintarObjetos();
        const ed = objetos.querySelector(`.mn-texto[data-id="${caixa.id}"] .mn-editor`);
        if (h && ed) lerDoEditor(ed, caixa); // o texto puro sai do que a caixa mostra
        if (ed) crescerAte(y + ed.offsetHeight * k() + LINHA);
        ajustar();
        if (t || h) agendar();
        if (focar) ed?.focus({ preventScroll: true });
        return caixa;
    }
    function mudarTexto(t, mudanca) {
        marcar();
        for (const [chave, v] of Object.entries(mudanca)) { if (v === undefined) delete t[chave]; else t[chave] = v; }
        pintarObjetos();
        agendar();
    }
    function tirar(id) {
        marcar();
        nota.textos = nota.textos.filter(t => t.id !== id);
        nota.imagens = nota.imagens.filter(i => i.id !== id);
        if (selecionado === id) selecionado = null;
        pintarObjetos();
        agendar();
    }
    function selecionar(id) {
        selecionado = id;
        objetos.querySelectorAll('[data-id]').forEach(n => n.classList.toggle('sel', n.dataset.id === id));
    }

    // ---- imagens: enviar, colar, soltar ----
    async function reduzir(file) {
        // Foto do celular costuma passar de 4000 px: reduz para no máximo 1800 px (JPEG), o que basta para a folha.
        if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size < 900_000) return file;
        try {
            const bmp = await createImageBitmap(file);
            const escala = Math.min(1, 1800 / Math.max(bmp.width, bmp.height));
            if (escala === 1 && file.size < 4_000_000) return file;
            const c = el('canvas');
            c.width = Math.round(bmp.width * escala);
            c.height = Math.round(bmp.height * escala);
            c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
            const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.86));
            return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
        } catch (e) {
            return file;
        }
    }
    async function porImagens(arquivos, onde = null) {
        const lista = [...arquivos].filter(f => f.type.startsWith('image/'));
        if (!lista.length) return;
        let y = onde?.y ?? topoVisivel();
        let x = onde?.x ?? 40;
        for (const [i, f] of lista.entries()) {
            status.textContent = lista.length > 1 ? `Enviando imagem ${i + 1} de ${lista.length}…` : 'Enviando imagem…';
            const fd = new FormData();
            fd.append('arquivo', await reduzir(f));
            const r = await api(urls.anexo, { method: 'POST', body: fd });
            if (!r?.id) { status.textContent = 'A imagem não foi enviada.'; continue; }
            const dims = await new Promise(res => {
                const img = new Image();
                img.onload = () => res([img.naturalWidth, img.naturalHeight]);
                img.onerror = () => res([4, 3]);
                img.src = r.src;
            });
            const w = Math.round(Math.max(80, Math.min(600, LARGURA - x - 20, dims[0] * k())));
            const im = { id: novoId(), a: r.id, x, y, w, r: Math.round((dims[1] / dims[0]) * 10000) / 10000 };
            marcar();
            nota.imagens.push(im);
            crescerAte(y + w * im.r + LINHA);
            y += Math.round(w * im.r) + LINHA;
            x = Math.min(x, 40);
            pintarObjetos();
            ajustar();
            agendar();
        }
    }
    arquivo.addEventListener('change', () => { porImagens(arquivo.files); arquivo.value = ''; });
    folha.addEventListener('dragover', e => { if ([...e.dataTransfer.items].some(i => i.kind === 'file')) { e.preventDefault(); folha.classList.add('soltando'); } });
    folha.addEventListener('dragleave', () => folha.classList.remove('soltando'));
    folha.addEventListener('drop', e => {
        folha.classList.remove('soltando');
        if (!e.dataTransfer.files.length) return;
        e.preventDefault();
        const [x, y] = ponto(e);
        porImagens(e.dataTransfer.files, { x: Math.max(0, x - 40), y: Math.max(0, y - 20) });
    });
    const abaAberta = () => !painel.hidden && !!painel.closest('.livro-pagina')?.classList.contains('aba-notas');
    document.addEventListener('paste', e => {
        if (!abaAberta()) return;
        const imgs = [...(e.clipboardData?.files ?? [])].filter(f => f.type.startsWith('image/'));
        if (imgs.length) { e.preventDefault(); porImagens(imgs); return; }
        if (e.target.closest?.('input, textarea, [contenteditable=true]')) return;
        const txt = e.clipboardData?.getData('text/plain')?.trim();
        const h = limparHtml(e.clipboardData?.getData('text/html') ?? '');
        if (!txt && !h) return;
        e.preventDefault();
        // Colado na folha: vira uma caixa larga com a formatação de origem (negrito, listas, títulos…).
        novoTexto({ t: txt ?? '', h: h || null, w: h ? 940 : 620, y: Math.max(topoVisivel(), 0) });
    });
    document.addEventListener('keydown', e => {
        if (!abaAberta() || e.target.closest?.('input, textarea, select, [contenteditable=true], [contenteditable=plaintext-only]')) return;
        const mod = e.ctrlKey || e.metaKey;
        if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); e.shiftKey ? voltar(refazer, desfazer) : voltar(desfazer, refazer); }
        else if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); voltar(refazer, desfazer); }
        else if ((e.key === 'Delete' || e.key === 'Backspace') && selecionado) { e.preventDefault(); tirar(selecionado); }
    });

    // ---- ponteiro: tinta, toque para texto, arrastar objetos ----
    const tinta = () => ['caneta', 'marca', 'borracha'].includes(ferramenta);
    segurarCaneta(e => abaAberta() && !!e.target?.closest?.('.mn-folha') && (tinta() || !!e.target.closest('.mn-pega, .mn-lado, .mn-canto')));
    const podeDesenhar = e => e.pointerType === 'pen' || (e.pointerType === 'mouse' && e.button === 0) || (e.pointerType === 'touch' && dedoDesenha);
    let gesto = null;

    folha.addEventListener('pointerdown', e => {
        if (gesto) return;
        const alvo = e.target;
        const obj = alvo.closest('[data-id]');
        // Alças (arrastar, largura, canto) funcionam em qualquer ferramenta.
        const alca = alvo.closest('.mn-pega, .mn-lado, .mn-canto');
        if (alca && obj) { iniciarArrasto(e, obj.dataset.id, alca.classList.contains('mn-pega') ? 'mover' : alca.classList.contains('mn-canto') ? 'canto' : 'lado'); return; }
        if (alvo.closest('.mn-x')) return;

        // Botão lateral da caneta (2) ou ponta de borracha (32) apagam, em qualquer ferramenta.
        const apagaCaneta = e.pointerType === 'pen' && (e.buttons & 34);
        if ((tinta() || apagaCaneta) && podeDesenhar(e)) { iniciarTraco(e, apagaCaneta || ferramenta === 'borracha'); return; }

        if (ferramenta === 'mover' && obj && !alvo.closest('.mn-editor:focus')) { iniciarArrasto(e, obj.dataset.id, 'mover'); return; }
        if (ferramenta === 'mover' && !obj) selecionar(null);
        if (ferramenta === 'texto' && !obj) gesto = { tipo: 'toque', id: e.pointerId, x0: e.clientX, y0: e.clientY, e };
    }, true);

    function iniciarTraco(e, apagar) {
        e.preventDefault();
        e.stopPropagation();
        try { folha.setPointerCapture(e.pointerId); } catch (err) { /* já solto */ }
        document.activeElement?.closest?.('.mn-texto') && document.activeElement.blur();
        if (apagar) {
            gesto = { tipo: 'apagar', id: e.pointerId, apagando: new Set() };
            apagarEm(ponto(e));
            return;
        }
        const [x, y] = ponto(e);
        const traco = { ...tracoDa(ferramenta === 'marca' ? 'marca' : 'caneta'), p: [x, y, 0.5] };
        gesto = { tipo: 'traco', id: e.pointerId, traco, reta: seguirReta(traco, () => vivo.setAttribute('d', caminho(traco, false, CRU))) };
        pintarPath(vivo, traco);
        vivo.setAttribute('d', caminho(traco, false, CRU));
    }

    function iniciarArrasto(e, id, modo) {
        const o = objetoPorId(id);
        if (!o) return;
        e.preventDefault();
        e.stopPropagation();
        try { folha.setPointerCapture(e.pointerId); } catch (err) { /* já solto */ }
        selecionar(id);
        gesto = { tipo: 'arrasto', id: e.pointerId, alvo: o, modo, x0: e.clientX, y0: e.clientY, orig: { ...o }, antes: foto(), moveu: false };
    }

    folha.addEventListener('pointermove', e => {
        if (!gesto || e.pointerId !== gesto.id) return;
        if (gesto.tipo === 'toque') {
            if (Math.hypot(e.clientX - gesto.x0, e.clientY - gesto.y0) > MOVER) gesto = null; // virou rolagem
            return;
        }
        e.preventDefault();
        if (gesto.tipo === 'apagar') { apagarEm(ponto(e)); return; }
        if (gesto.tipo === 'traco') {
            const juntos = e.getCoalescedEvents?.();
            for (const ev of juntos?.length ? juntos : [e]) {
                const [x, y] = ponto(ev);
                const p = gesto.traco.p;
                if (Math.hypot(x - p[p.length - 3], y - p[p.length - 2]) < 1) continue;
                if (!gesto.reta.reta) p.push(x, y, 0.5);
                gesto.reta.mover(x, y);
            }
            vivo.setAttribute('d', caminho(gesto.traco, false, CRU));
            return;
        }
        // arrasto
        const kk = k();
        const dx = (e.clientX - gesto.x0) * kk, dy = (e.clientY - gesto.y0) * kk;
        if (!gesto.moveu && Math.hypot(dx, dy) < MOVER * kk) return;
        gesto.moveu = true;
        const { alvo: o, orig, modo } = gesto;
        if (modo === 'mover') {
            o.x = Math.round(Math.max(-o.w + 40, Math.min(LARGURA - 40, orig.x + dx)));
            o.y = Math.round(Math.max(0, orig.y + dy));
            if (nota.papel === 'pautado' && o.t !== undefined && !e.shiftKey) o.y = Math.round(o.y / LINHA) * LINHA; // texto encaixa na pauta
        } else {
            o.w = Math.round(Math.max(modo === 'canto' ? 40 : 80, Math.min(LARGURA + 50 - o.x, orig.w + dx)));
        }
        pintarObjetos();
        const n = objetos.querySelector(`[data-id="${o.id}"]`);
        const fundo = o.y + (n ? n.offsetHeight * kk : 0);
        if (fundo > nota.altura - 200) { crescerAte(fundo); ajustar(); }
    });

    const fim = e => {
        if (!gesto || e.pointerId !== gesto.id) return;
        const g = gesto;
        gesto = null;
        vivo.removeAttribute('d');
        if (g.tipo === 'toque') {
            if (e.type === 'pointercancel') return;
            const [x, y] = ponto(g.e);
            const yy = nota.papel === 'pautado' ? Math.max(0, Math.floor(y / LINHA) * LINHA) : Math.max(0, Math.round(y - LINHA / 2));
            novoTexto({ x: Math.max(0, Math.min(LARGURA - 140, Math.round(x - 6))), y: yy, focar: true });
            return;
        }
        if (g.tipo === 'apagar') {
            if (g.apagando.size) { marcar(); nota.tracos = nota.tracos.filter((_, i) => !g.apagando.has(i)); desenhar(); agendar(); }
            else desenhar();
            return;
        }
        if (g.tipo === 'traco') {
            g.reta.fim();
            if (g.traco.p.length < 6 && e.type === 'pointercancel') return;
            if (g.traco.p.length < 6) g.traco.p.push(g.traco.p[0] + 0.5, g.traco.p[1] + 0.5, 0.5); // ponto
            marcar();
            nota.tracos.push(g.traco);
            const fundo = Math.max(...g.traco.p.filter((_, i) => i % 3 === 1));
            crescerAte(fundo);
            desenhar();
            ajustar();
            agendar();
            return;
        }
        if (g.tipo === 'arrasto' && g.moveu) {
            desfazer.push(g.antes);
            refazer.length = 0;
            pintarBarra();
            agendar();
        }
    };
    folha.addEventListener('pointerup', fim);
    folha.addEventListener('pointercancel', fim);

    function apagarEm([x, y]) {
        nota.tracos.forEach((t, i) => {
            if (gesto.apagando.has(i)) return;
            for (let j = 0; j < t.p.length; j += 3) {
                if (Math.hypot(t.p[j] - x, t.p[j + 1] - y) <= raioBorracha() + tamanho(t) / 2) {
                    gesto.apagando.add(i);
                    gTracos.querySelector(`[data-i="${i}"]`)?.classList.add('apagando');
                    return;
                }
            }
        });
    }

    // ---- início ----
    pintarPapel();
    desenhar();
    pintarObjetos();
    mostrarAudios();
    pintarBarra();
    ajustar();
    requestAnimationFrame(ajustar);
    if (opc.marca) opc.marca.hidden = vazia(nota);
    status.textContent = vazia(nota) ? '' : 'Tudo salvo';
    return { salvar };
}
