/*
 * Voz do módulo de concursos: ouvir texto (síntese do navegador) e ditar (reconhecimento do navegador).
 * Sem servidor e sem custo: usa speechSynthesis e SpeechRecognition do Chrome/Edge.
 *
 * Ouvir: qualquer botão com data-ouvir="<seletor CSS>" lê o texto dos elementos do seletor
 *        (vários, separados por vírgula, na ordem da página). Se houver texto selecionado
 *        na página, lê só a seleção. Clicar de novo no mesmo botão para a leitura.
 *        Elementos com data-sem-voz (e botões) ficam de fora.
 * Ditar: ao focar num campo de texto (textarea, input de texto ou área editável), aparece um
 *        microfone no canto do campo. O ditado entra onde está o cursor, como se fosse digitado
 *        (o salvamento automático de cada tela continua funcionando). Campos com
 *        data-sem-ditado não ganham o microfone.
 */
(function () {
    'use strict';
    if (window.Voz) return;

    var PREF = 'concursos.voz';
    function prefs() { try { return JSON.parse(localStorage.getItem(PREF)) || {}; } catch (e) { return {}; } }
    function salvarPref(k, v) { var p = prefs(); p[k] = v; try { localStorage.setItem(PREF, JSON.stringify(p)); } catch (e) {} }

    var css = document.createElement('style');
    css.textContent = [
        '.voz-lendo { background: color-mix(in srgb, var(--accent, #3b6fe0) 14%, transparent) !important; border-radius: 6px; box-shadow: 0 0 0 4px color-mix(in srgb, var(--accent, #3b6fe0) 14%, transparent); transition: background-color .2s; }',
        '[data-ouvir][aria-pressed=true] { background: var(--accent, #3b6fe0); color: var(--accent-ink, #fff); border-color: var(--accent, #3b6fe0); }',
        '.voz-player { position: fixed; left: 50%; bottom: calc(16px + env(safe-area-inset-bottom)); transform: translateX(-50%); z-index: 9000; display: flex; align-items: center; gap: 6px;',
        '  background: var(--card, #fff); color: var(--ink, #1d2433); border: 1px solid var(--line, #e3e6ec); border-radius: 999px; padding: 6px 8px 6px 14px; box-shadow: 0 8px 28px rgba(0,0,0,.18); font: 14px/1.2 Inter, system-ui, sans-serif; max-width: calc(100vw - 24px); }',
        '.voz-player[hidden] { display: none; }',
        '.voz-player .voz-tit { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 200px; color: var(--muted, #667085); }',
        '.voz-player button, .voz-player select { font: inherit; border: 1px solid var(--line, #e3e6ec); background: var(--card, #fff); color: var(--ink, #1d2433); border-radius: 999px; padding: 6px 10px; cursor: pointer; }',
        '.voz-player select { max-width: 150px; }',
        '.voz-player button:hover { border-color: var(--accent, #3b6fe0); }',
        '.voz-mic { position: fixed; z-index: 9001; width: 32px; height: 32px; border-radius: 50%; border: 1px solid var(--line, #e3e6ec); background: var(--card, #fff); color: var(--ink, #1d2433);',
        '  display: flex; align-items: center; justify-content: center; cursor: pointer; padding: 0; box-shadow: 0 2px 8px rgba(0,0,0,.15); opacity: .85; }',
        '.voz-mic:hover { opacity: 1; border-color: var(--accent, #3b6fe0); }',
        '.voz-mic[hidden] { display: none; }',
        '.voz-mic svg { width: 16px; height: 16px; }',
        '.voz-mic.gravando { background: var(--no, #c0362c); color: #fff; border-color: var(--no, #c0362c); opacity: 1; animation: voz-pulso 1.2s ease-in-out infinite; }',
        '@keyframes voz-pulso { 50% { box-shadow: 0 0 0 7px color-mix(in srgb, var(--no, #c0362c) 25%, transparent); } }',
        '.voz-parcial { position: fixed; z-index: 9001; max-width: min(420px, calc(100vw - 24px)); background: var(--ink, #1d2433); color: var(--card, #fff); border-radius: 10px; padding: 6px 10px; font: 13px/1.4 Inter, system-ui, sans-serif; pointer-events: none; }',
        '.voz-parcial[hidden] { display: none; }',
        '@media (prefers-reduced-motion: reduce) { .voz-mic.gravando { animation: none; } }'
    ].join('\n');
    document.head.appendChild(css);

    /* ===================== OUVIR ===================== */
    var synth = window.speechSynthesis;
    var leitura = null; // { botao, filas: [{el, partes: []}], i, j, pausado }
    var player = null;

    var BLOCOS = 'p,li,h1,h2,h3,h4,h5,h6,blockquote,pre,td,th,dt,dd,figcaption,.opt,.exp';
    var FORA = 'button,select,input,textarea,script,style,svg,summary,.selos,.risca,[data-sem-voz],[hidden]';

    function textoDe(el) {
        var c = el.cloneNode(true);
        c.querySelectorAll(FORA + ',details:not([open])').forEach(function (n) { n.remove(); });
        var t =(c.textContent || '').replace(/\s+/g, ' ').trim();
        if (el.matches && el.matches('.opt')) {
            var tx = el.querySelector('.tx');
            t = ((tx ? tx.textContent : t) || '').replace(/\s+/g, ' ').trim();
            if (/^(certo|errado)$/i.test(t)) return ''; // botões C/E da questão certo-errado
            if (el.dataset.letra && el.dataset.letra.length === 1) t = 'Letra ' + el.dataset.letra + '. ' + t;
        }
        return t;
    }

    function visivel(el) { return !!(el.offsetParent || el.getClientRects().length) && !el.closest('[hidden],[data-sem-voz],details:not([open])'); }

    // Blocos de leitura de um alvo: os elementos de bloco mais internos com texto (para destacar um por vez).
    function blocosDe(raiz) {
        var lista = Array.prototype.filter.call(raiz.querySelectorAll(BLOCOS), function (el) {
            return visivel(el) && !el.matches(FORA) && !el.closest(FORA.replace('[hidden],', ''));
        });
        lista = lista.filter(function (el) { return !lista.some(function (o) { return o !== el && el.contains(o) && !el.matches('.opt'); }) && !lista.some(function (o) { return o !== el && o.matches('.opt') && o.contains(el); }); });
        if (!lista.length) return [raiz];
        // Texto solto direto na raiz (fora de qualquer bloco) também conta: lê a raiz inteira nesse caso.
        var c = raiz.cloneNode(true);
        c.querySelectorAll(BLOCOS + ',' + FORA).forEach(function (n) { n.remove(); });
        if ((c.textContent || '').replace(/\s+/g, '').length > 20) return [raiz];
        return lista;
    }

    // Quebra em frases de até ~220 caracteres (o Chrome corta falas longas e fica mudo).
    function partir(t) {
        var frases = t.match(/[^.!?;:]+[.!?;:]+["”')\]]*\s*|[^.!?;:]+$/g) || [t], out = [], buf = '';
        frases.forEach(function (f) {
            f = f.trim(); if (!f) return;
            while (f.length > 220) {
                var corte = f.lastIndexOf(',', 220); if (corte < 80) corte = f.lastIndexOf(' ', 220); if (corte < 40) corte = 220;
                if (buf) { out.push(buf); buf = ''; }
                out.push(f.slice(0, corte + 1).trim()); f = f.slice(corte + 1).trim();
            }
            if ((buf + ' ' + f).length > 220) { if (buf) out.push(buf); buf = f; } else buf = buf ? buf + ' ' + f : f;
        });
        if (buf) out.push(buf);
        return out;
    }

    function vozes() {
        var v = synth ? synth.getVoices() : [];
        var pt = v.filter(function (x) { return /^pt/i.test(x.lang); });
        pt.sort(function (a, b) { return nota(b) - nota(a); });
        return pt;
        function nota(x) { return (/pt-BR/i.test(x.lang) ? 4 : 0) + (/natural|online|neural/i.test(x.name) ? 2 : 0) + (/google/i.test(x.name) ? 1 : 0); }
    }
    function vozEscolhida() {
        var lista = vozes(), nome = prefs().voz;
        return lista.find(function (x) { return x.name === nome; }) || lista[0] || null;
    }

    function montarPlayer() {
        if (player) return player;
        player = document.createElement('div');
        player.className = 'voz-player'; player.hidden = true; player.setAttribute('role', 'region'); player.setAttribute('aria-label', 'Leitura em voz alta');
        player.innerHTML = '<span class="voz-tit" aria-live="polite">🔊 Lendo…</span>' +
            '<button type="button" data-v="voltar" title="Frase anterior" aria-label="Frase anterior">⏮</button>' +
            '<button type="button" data-v="pausa" title="Pausar (espaço com o leitor aberto)" aria-label="Pausar">⏸</button>' +
            '<button type="button" data-v="avancar" title="Próxima frase" aria-label="Próxima frase">⏭</button>' +
            '<select data-v="vel" title="Velocidade" aria-label="Velocidade"></select>' +
            '<select data-v="voz" title="Voz" aria-label="Voz"></select>' +
            '<button type="button" data-v="parar" title="Parar (Esc)" aria-label="Parar">⏹</button>';
        var vel = player.querySelector('[data-v=vel]'), atual = String(prefs().vel || 1.2);
        ['0.8', '1', '1.2', '1.4', '1.6', '1.8', '2'].forEach(function (x) {
            var o = document.createElement('option'); o.value = x; o.textContent = x.replace('.', ',') + '×'; if (x === atual) o.selected = true; vel.append(o);
        });
        vel.addEventListener('change', function () { salvarPref('vel', parseFloat(vel.value)); reiniciarFrase(); });
        var sv = player.querySelector('[data-v=voz]');
        function encherVozes() {
            var lista = vozes(), esc = vozEscolhida();
            sv.replaceChildren.apply(sv, lista.map(function (x) {
                var o = document.createElement('option'); o.value = x.name; o.textContent = x.name.replace(/^(Microsoft|Google)\s*/, '').replace(/\s*-\s*Portuguese.*$/i, '').replace(/\s*Online \(Natural\)/i, ' (natural)');
                if (esc && x.name === esc.name) o.selected = true; return o;
            }));
            sv.hidden = lista.length < 2;
        }
        encherVozes();
        if (synth) synth.addEventListener('voiceschanged', encherVozes);
        sv.addEventListener('change', function () { salvarPref('voz', sv.value); reiniciarFrase(); });
        player.addEventListener('click', function (e) {
            var b = e.target.closest('button[data-v]'); if (!b || !leitura) return;
            var a = b.dataset.v;
            if (a === 'parar') parar();
            else if (a === 'pausa') alternarPausa();
            else if (a === 'avancar') pular(1);
            else if (a === 'voltar') pular(-1);
        });
        document.body.appendChild(player);
        return player;
    }

    function marcar(el) {
        document.querySelectorAll('.voz-lendo').forEach(function (x) { x.classList.remove('voz-lendo'); });
        if (!el) return;
        el.classList.add('voz-lendo');
        var r = el.getBoundingClientRect();
        if (r.top < 60 || r.bottom > innerHeight - 90) el.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }

    var geracao = 0; // invalida callbacks de falas canceladas
    function falar() {
        if (!leitura) return;
        var f = leitura.filas[leitura.i];
        if (!f) { parar(); return; }
        var parte = f.partes[leitura.j];
        if (parte == null) { leitura.i++; leitura.j = 0; falar(); return; }
        if (leitura.j === 0 || !document.querySelector('.voz-lendo')) marcar(f.el);
        var u = new SpeechSynthesisUtterance(parte), v = vozEscolhida(), g = ++geracao;
        u.lang = v ? v.lang : 'pt-BR'; if (v) u.voice = v;
        u.rate = parseFloat(prefs().vel || 1.2);
        u.onend = function () { if (g !== geracao || !leitura || leitura.pausado) return; leitura.j++; falar(); };
        u.onerror = function (e) { if (g !== geracao || !leitura) return; if (e.error === 'interrupted' || e.error === 'canceled') return; leitura.j++; falar(); };
        synth.speak(u);
    }
    function reiniciarFrase() { if (!leitura || leitura.pausado) return; geracao++; synth.cancel(); falar(); }
    function pular(d) {
        if (!leitura) return;
        var f = leitura.filas[leitura.i];
        leitura.j += d;
        if (leitura.j < 0) { if (leitura.i > 0) { leitura.i--; leitura.j = Math.max(0, leitura.filas[leitura.i].partes.length - 1); } else leitura.j = 0; marcar(leitura.filas[leitura.i].el); }
        else if (f && leitura.j >= f.partes.length) { leitura.i++; leitura.j = 0; }
        leitura.pausado = false; atualizarPausa();
        geracao++; synth.cancel(); falar();
    }
    function alternarPausa() {
        if (!leitura) return;
        leitura.pausado = !leitura.pausado;
        geracao++; synth.cancel(); // pause/resume do Chrome é instável: recomeça a frase atual
        if (!leitura.pausado) falar();
        atualizarPausa();
    }
    function atualizarPausa() {
        if (!player) return;
        var b = player.querySelector('[data-v=pausa]');
        b.textContent = leitura && leitura.pausado ? '▶' : '⏸';
        b.setAttribute('aria-label', leitura && leitura.pausado ? 'Continuar' : 'Pausar');
    }
    function parar() {
        geracao++;
        if (synth) synth.cancel();
        if (leitura && leitura.botao) leitura.botao.setAttribute('aria-pressed', 'false');
        leitura = null;
        marcar(null);
        if (player) player.hidden = true;
    }

    function ouvir(alvos, botao, titulo) {
        if (!synth) { alert('Este navegador não lê texto em voz alta. Use o Chrome ou o Edge.'); return; }
        parar();
        var filas = [];
        var sel = String(window.getSelection ? window.getSelection() : '').trim();
        if (sel.length > 2) {
            filas.push({ el: null, partes: partir(sel.replace(/\s+/g, ' ')) });
            titulo = 'Lendo a seleção';
        } else {
            var els = typeof alvos === 'string' ? document.querySelectorAll(alvos) : alvos;
            Array.prototype.forEach.call(els, function (raiz) {
                if (!visivel(raiz)) return;
                blocosDe(raiz).forEach(function (b) { var t = textoDe(b); if (t) filas.push({ el: b, partes: partir(t) }); });
            });
        }
        if (!filas.length) return;
        leitura = { botao: botao || null, filas: filas, i: 0, j: 0, pausado: false };
        if (botao) botao.setAttribute('aria-pressed', 'true');
        montarPlayer();
        player.querySelector('.voz-tit').textContent = '🔊 ' + (titulo || 'Lendo…');
        player.hidden = false; atualizarPausa();
        falar();
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ouvir]'); if (!b) return;
        e.preventDefault(); e.stopPropagation();
        if (leitura && leitura.botao === b) { parar(); return; }
        ouvir(b.dataset.ouvir, b, b.dataset.ouvirTitulo);
    }, true);
    document.addEventListener('keydown', function (e) {
        if (!leitura) return;
        if (e.key === 'Escape') { parar(); }
    });
    // Ao trocar de página (ou de questão no refazer), a leitura não segue falando sozinha.
    addEventListener('pagehide', parar);
    addEventListener('questao:mostrada', function () { if (leitura) parar(); });
    // Chrome pausa a síntese sozinho depois de ~15 s em segundo plano; garante que não fique "preso".
    setInterval(function () { if (leitura && !leitura.pausado && synth.paused) synth.resume(); }, 5000);

    /* ===================== DITAR ===================== */
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    var mic = null, bolha = null, campo = null, rec = null, gravando = false;
    var ICONE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0"/><line x1="12" y1="17" x2="12" y2="22"/></svg>';

    function editavel(el) {
        if (!el || el.closest('[data-sem-ditado]')) return null;
        if (el.matches('textarea:not([readonly]):not([disabled])')) return el;
        if (el.matches('input:not([readonly]):not([disabled])') && /^(text|)$/.test(el.type === 'text' ? 'text' : (el.getAttribute('type') || ''))) return el;
        var ce = el.closest('[contenteditable=""],[contenteditable=true]');
        return ce && ce.isContentEditable ? ce : null;
    }

    function posicionar() {
        if (!mic || !campo || !document.contains(campo)) { esconderMic(); return; }
        var r = campo.getBoundingClientRect();
        if (!r.width || r.bottom < 0 || r.top > innerHeight) { mic.hidden = true; return; }
        var alto = r.height < 44; // campo de uma linha: microfone do lado de dentro, à direita
        var x = Math.min(innerWidth - 40, r.right - (alto ? 36 : 38));
        var y = alto ? r.top + (r.height - 32) / 2 : Math.min(innerHeight - 40, Math.max(r.top, r.bottom - 38));
        mic.style.left = Math.max(4, x) + 'px'; mic.style.top = Math.max(4, y) + 'px';
        mic.hidden = false;
        if (bolha && !bolha.hidden) { bolha.style.left = Math.max(8, Math.min(r.left, innerWidth - 430)) + 'px'; bolha.style.top = (r.bottom + 6 > innerHeight - 40 ? r.top - 40 : r.bottom + 6) + 'px'; }
    }
    function esconderMic() { if (mic && !gravando) mic.hidden = true; }

    function montarMic() {
        if (mic) return;
        mic = document.createElement('button');
        mic.type = 'button'; mic.className = 'voz-mic'; mic.hidden = true; mic.innerHTML = ICONE;
        mic.title = 'Ditar: fale e o texto entra onde está o cursor. Diga "vírgula", "ponto", "nova linha"…';
        mic.setAttribute('aria-label', 'Ditar neste campo'); mic.setAttribute('aria-pressed', 'false');
        mic.addEventListener('mousedown', function (e) { e.preventDefault(); }); // não tira o foco do campo
        mic.addEventListener('pointerdown', function (e) { e.preventDefault(); });
        mic.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); gravando ? pararDitado() : comecarDitado(); });
        bolha = document.createElement('div'); bolha.className = 'voz-parcial'; bolha.hidden = true; bolha.setAttribute('aria-live', 'polite');
        document.body.append(mic, bolha);
        addEventListener('scroll', posicionar, true);
        addEventListener('resize', posicionar);
    }

    var COMANDOS = [
        [/\s*\b(nova linha|próxima linha|pula linha|pular linha)\b\s*/gi, '\n'],
        [/\s*\b(novo parágrafo)\b\s*/gi, '\n\n'],
        [/\s*\bponto e vírgula\b/gi, ';'],
        [/\s*\bponto de interrogação\b/gi, '?'],
        [/\s*\bponto de exclamação\b/gi, '!'],
        [/\s*\b(ponto final|ponto)\b/gi, '.'],
        [/\s*\bvírgula\b/gi, ','],
        [/\s*\bdois pontos\b/gi, ':'],
        [/\s*\b(abre parênteses|abrir parênteses)\b\s*/gi, ' ('],
        [/\s*\b(fecha parênteses|fechar parênteses)\b/gi, ')'],
        [/\s*\b(travessão)\b\s*/gi, ' — ']
    ];
    function tratar(t) {
        COMANDOS.forEach(function (c) { t = t.replace(c[0], c[1]); });
        t = t.replace(/([.!?:;,)])(?=[^\s\n.!?,;:)])/g, '$1 ').replace(/ +\n/g, '\n').replace(/\n +/g, '\n');
        return t.replace(/(^|[.!?]\s+|\n)([a-zà-ú])/g, function (m, a, b) { return a + b.toUpperCase(); });
    }
    function charAntes() {
        if (campo.isContentEditable) {
            var s = getSelection(); if (!s.rangeCount) return '';
            var r = s.getRangeAt(0).cloneRange(); r.collapse(true); r.setStart(campo, 0);
            return r.toString().slice(-2);
        }
        return campo.value.slice(Math.max(0, campo.selectionStart - 2), campo.selectionStart);
    }
    function inserir(t) {
        if (!campo || !document.contains(campo)) return;
        campo.focus();
        var antes = charAntes();
        t = tratar(t.trim());
        if (!t) return;
        var inicioFrase = antes === '' || /[.!?]\s*$|\n\s*$/.test(antes);
        if (inicioFrase) t = t.charAt(0).toUpperCase() + t.slice(1);
        else if (!/^[.,;:!?)]/.test(t)) t = t.charAt(0).toLowerCase() + t.slice(1);
        if (antes && !/\s$/.test(antes) && !/^[\s.,;:!?)]/.test(t)) t = ' ' + t;
        if (campo.isContentEditable && t.indexOf('\n') >= 0) {
            t.split('\n').forEach(function (pedaco, i) { if (i) document.execCommand('insertLineBreak'); if (pedaco) document.execCommand('insertText', false, pedaco); });
            return;
        }
        // insertText mantém o Ctrl+Z e dispara "input" (os salvamentos automáticos percebem).
        if (!document.execCommand('insertText', false, t) && !campo.isContentEditable) {
            campo.setRangeText(t, campo.selectionStart, campo.selectionEnd, 'end');
            campo.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function comecarDitado() {
        if (!SR) { alert('Este navegador não reconhece fala. Use o Chrome ou o Edge.'); return; }
        if (!campo) return;
        parar(); // não dá para ditar com o leitor falando
        rec = new SR();
        rec.lang = 'pt-BR'; rec.continuous = true; rec.interimResults = true;
        rec.onresult = function (e) {
            var parcial = '';
            for (var i = e.resultIndex; i < e.results.length; i++) {
                if (e.results[i].isFinal) inserir(e.results[i][0].transcript);
                else parcial += e.results[i][0].transcript;
            }
            bolha.textContent = parcial ? '🎙 ' + parcial : '🎙 Ouvindo…'; posicionar();
        };
        rec.onerror = function (e) {
            if (e.error === 'not-allowed' || e.error === 'service-not-allowed') { alert('O microfone foi bloqueado. Libere o microfone para este site no cadeado da barra de endereço.'); pararDitado(); }
            else if (e.error === 'network') { alert('O ditado precisa de internet (o Chrome manda o áudio para o Google transcrever).'); pararDitado(); }
        };
        // O Chrome encerra sozinho depois de um silêncio: enquanto o microfone estiver ligado, religa.
        rec.onend = function () { if (gravando) { try { rec.start(); } catch (err) { pararDitado(); } } };
        try { rec.start(); } catch (err) { return; }
        gravando = true;
        mic.classList.add('gravando'); mic.setAttribute('aria-pressed', 'true'); mic.setAttribute('aria-label', 'Parar ditado');
        bolha.textContent = '🎙 Ouvindo… (clique no microfone para parar)'; bolha.hidden = false; posicionar();
    }
    function pararDitado() {
        gravando = false;
        if (rec) { rec.onend = null; try { rec.stop(); } catch (e) {} rec = null; }
        if (mic) { mic.classList.remove('gravando'); mic.setAttribute('aria-pressed', 'false'); mic.setAttribute('aria-label', 'Ditar neste campo'); }
        if (bolha) bolha.hidden = true;
    }

    if (SR) {
        document.addEventListener('focusin', function (e) {
            var c = editavel(e.target);
            if (!c) return;
            if (gravando && c !== campo) pararDitado();
            campo = c; montarMic(); posicionar();
        });
        document.addEventListener('focusout', function () {
            setTimeout(function () {
                var c = editavel(document.activeElement);
                if (c) return;
                if (gravando) pararDitado();
                esconderMic(); campo = null;
            }, 150);
        });
        document.addEventListener('input', function (e) { if (campo && e.target === campo) posicionar(); });
        document.addEventListener('keydown', function (e) { if (gravando && e.key === 'Escape') pararDitado(); });
        addEventListener('pagehide', pararDitado);
    }

    window.Voz = { ouvir: ouvir, parar: parar, temLeitura: !!synth, temDitado: !!SR };
})();
