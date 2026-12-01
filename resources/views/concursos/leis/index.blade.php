@extends('concursos.layout')

@section('title', 'Leis')

@php
    $local = app(\App\Services\Concursos\Leis\AcervoLeis::class)->raizLocal();
@endphp

@section('css')
    .topo-leis { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
    .topo-leis h1 { font-size: 20px; margin: 0; }
    .info-origem { position: relative; }
    .info-origem summary { list-style: none; cursor: pointer; width: 24px; height: 24px; border-radius: 99px;
        display: inline-flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700;
        color: var(--muted); border: 1px solid var(--line); background: var(--card); user-select: none;
        transition: color .15s, border-color .15s, background-color .15s; }
    .info-origem summary::-webkit-details-marker { display: none; }
    .info-origem summary:hover, .info-origem[open] summary { color: var(--accent); border-color: var(--accent); background: var(--accent-soft); }
    .info-origem .info-caixa { margin-top: 8px; padding: 10px 14px; border-radius: 10px; background: var(--card);
        border: 1px solid var(--line); font-size: 13px; color: var(--muted); line-height: 1.45; max-width: 560px; }
    .info-origem[open] { width: 100%; }

    .busca { display: flex; gap: 8px; flex-wrap: wrap; padding: 14px 16px; }
    .busca select, .busca input { border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 10px; padding: 9px 10px; font: inherit; font-size: 15px; }
    .busca input { width: 130px; }

    .barra-leis { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 22px 0 12px; }
    .barra-leis h2 { font-size: 16px; margin: 0; }
    .filtro-wrap { position: relative; flex: 1; min-width: 240px; max-width: 380px; }
    .filtro-wrap input { width: 100%; border: 1px solid var(--line); background: var(--card); color: var(--ink);
        border-radius: 10px; padding: 8px 42px 8px 12px; font: inherit; font-size: 14px; }
    .filtro-wrap kbd { position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
        font: 600 11px/1 Inter, system-ui, sans-serif; color: var(--muted); background: var(--bg);
        border: 1px solid var(--line); border-radius: 5px; padding: 3px 6px; pointer-events: none; transition: opacity .15s; }
    .filtro-wrap input:focus + kbd, .filtro-wrap.tem-texto kbd { opacity: 0; }
    .dica-salto { font-size: 13px; color: var(--accent); background: var(--accent-soft); border-radius: 10px;
        padding: 8px 12px; margin-bottom: 12px; display: none; align-items: center; justify-content: space-between; gap: 8px; }
    .dica-salto.visivel { display: flex; }
    .dica-salto a { font-weight: 600; text-decoration: none; }

    .grupo { margin-bottom: 16px; }
    .grupo > summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 8px;
        font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em;
        color: var(--muted); padding: 6px 2px 8px; user-select: none; }
    .grupo > summary::-webkit-details-marker { display: none; }
    .grupo > summary::before { content: '▸'; font-size: 11px; transition: transform .15s; display: inline-block; width: 10px; }
    .grupo[open] > summary::before { transform: rotate(90deg); }
    .grupo > summary .qtd { font-weight: 600; font-size: 12px; padding: 1px 7px; border-radius: 99px;
        background: var(--line); color: var(--muted); }
    .grupo.oculto { display: none; }

    .leis { display: grid; grid-template-columns: 1fr; gap: 10px; }
    @media (min-width: 680px) {
        .leis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    .lei { position: relative; display: flex; flex-direction: column; gap: 8px; padding: 14px 16px; margin: 0;
        transition: border-color .15s, transform .12s var(--mola), box-shadow .15s; }
    .lei:hover { border-color: color-mix(in srgb, var(--accent) 45%, var(--line));
        box-shadow: 0 3px 12px color-mix(in srgb, var(--ink) 6%, transparent); }
    .lei.oculto { display: none; }
    .lei-topo { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .lei-sigla { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 99px;
        background: var(--accent-soft); color: var(--accent); font-size: 12.5px; font-weight: 700; letter-spacing: .01em; }
    .lei-acoes { display: flex; align-items: center; gap: 6px; position: relative; z-index: 2; }
    .lei-tag { font-size: 11px; font-weight: 600; color: var(--muted); background: var(--bg);
        border: 1px solid var(--line); border-radius: 99px; padding: 2px 8px; max-width: 150px;
        overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .fav { border: 0; background: transparent; color: var(--muted); cursor: pointer; padding: 2px 4px;
        border-radius: 6px; font-size: 16px; line-height: 1; opacity: .55; transition: opacity .15s, color .15s, transform .12s var(--mola); }
    .fav:hover { opacity: 1; color: var(--warn); }
    .fav.ativo { opacity: 1; color: var(--warn); }
    .fav:active { transform: scale(.85); }

    .lei-link { text-decoration: none; color: var(--ink); font-weight: 600; font-size: 15px; line-height: 1.35; }
    .lei-link::after { content: ''; position: absolute; inset: 0; border-radius: 14px; }
    .lei-link:focus-visible { outline: none; }
    .lei:has(.lei-link:focus-visible) { outline: 2px solid var(--accent); outline-offset: 2px; }

    .lei-meta { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; font-size: 12px; color: var(--muted); margin-top: auto; }
    .lei-meta .nuvem { color: var(--muted); }
    .lei-meta .estudo { color: var(--ok); font-weight: 500; }

    .vazio-filtro { display: none; text-align: center; padding: 28px 16px; color: var(--muted); font-size: 14px; }
    .vazio-filtro.visivel { display: block; }


    .lei-ementa { font-size: 13px; color: var(--muted); line-height: 1.4; margin: 0;
        display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
    .lei-meta .revogada { color: var(--no); font-weight: 600; }
    .trechos { display: flex; flex-direction: column; gap: 8px; }
    .trecho { display: block; padding: 12px 16px; margin: 0; text-decoration: none; color: var(--ink);
        transition: border-color .15s; }
    .trecho:hover { border-color: color-mix(in srgb, var(--accent) 45%, var(--line)); }
    .trecho-onde { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; font-size: 13px; }
    .trecho-onde .art { font-weight: 700; }
    .trecho-onde .nome { color: var(--muted); }
    .trecho p { margin: 0; font-size: 14px; line-height: 1.5; }
    .trecho mark { background: var(--warn-soft); color: inherit; border-radius: 3px; padding: 0 1px; }
    .acervo-status { font-size: 13px; color: var(--muted); padding: 4px 2px 10px; }

    .rodape-acervo { margin-top: 28px; padding-top: 14px; border-top: 1px solid var(--line);
        font-size: 12.5px; color: var(--muted); line-height: 1.5; }
@endsection

@section('content')
<div class="topo-leis">
    <h1>Lei seca e jurisprudência</h1>
    <details class="info-origem">
        <summary title="Sobre a origem dos textos" aria-label="Sobre a origem dos textos">i</summary>
        <div class="info-caixa">
            Textos do projeto <a href="https://github.com/ctresb/leis" target="_blank" rel="noopener">ctresb/leis</a>@if ($local), lidos da cópia local em <code>{{ $local }}</code>@endif.
            Conversão automática: na dúvida, confira a fonte oficial indicada na página da norma.
        </div>
    </details>
</div>

<form class="card busca" method="GET" action="{{ route('concursos.leis.buscar') }}">
    <select name="tipo" aria-label="Tipo">
        <optgroup label="Jurisprudência">
            @foreach (\App\Services\Concursos\Leis\Jurisprudencia::TIPOS as $k => $t)
                <option value="{{ $k }}" @selected(old('tipo', 'sv') === $k)>{{ $t[2] }}</option>
            @endforeach
        </optgroup>
        @if ($local)
            <optgroup label="Normas federais">
                @foreach (\App\Services\Concursos\Leis\AcervoLeis::TIPOS_FEDERAIS as $k => $t)
                    <option value="{{ $k }}" @selected(old('tipo') === $k)>{{ $t[2] }}</option>
                @endforeach
            </optgroup>
        @endif
    </select>
    <input name="numero" inputmode="numeric" required pattern="\d{1,6}" placeholder="Número" value="{{ old('numero') }}" aria-label="Número">
    <button class="btn main" type="submit">Abrir</button>
    @if ($local)<a class="btn" href="{{ route('concursos.leis.acervo') }}">Navegar no acervo</a>@endif
</form>

<div class="barra-leis">
    <h2>Leis</h2>
    <div class="filtro-wrap" id="filtroWrap">
        <input type="search" id="filtroLeis" placeholder="Número, ano, nome ou trecho de artigo (ex.: 6404, código civil, ctn 98)…" autocomplete="off" aria-label="Pesquisar leis">
        <kbd aria-hidden="true">/</kbd>
    </div>
</div>

<div class="dica-salto" id="dicaSalto" role="status" aria-live="polite"></div>

<details class="grupo @if ($favoritas->isEmpty()) oculto @endif" id="grupoFixadas" open>
    <summary>Favoritas <span class="qtd" id="qtdFixadas">{{ $favoritas->count() }}</span></summary>
    <div class="leis" id="listaFixadas">
        @foreach ($favoritas as $f)
            @include('concursos.leis._card', ['l' => $f, 'fav' => true, 'tag' => $f['grupo'] ?? null])
        @endforeach
    </div>
</details>

<details class="grupo oculto" id="grupoTrechos" open>
    <summary>Trecho encontrado em <span class="qtd" id="qtdTrechos">0</span></summary>
    <div class="trechos" id="listaTrechos"></div>
</details>

<details class="grupo oculto" id="grupoAcervo" open>
    <summary>No acervo <span class="qtd" id="qtdAcervo">0</span></summary>
    <div class="acervo-status" id="statusAcervo"></div>
    <div class="leis" id="listaAcervo"></div>
</details>

@php $favSet = $favoritas->pluck('chave')->flip(); @endphp
<div id="gruposLeis">
@foreach ($grupos as $nomeGrupo => $itens)
    <details class="grupo" open data-grupo="{{ $nomeGrupo }}">
        <summary>{{ $nomeGrupo }} <span class="qtd">{{ $itens->count() }}</span></summary>
        <div class="leis">
            @foreach ($itens as $l)
                @php
                    $stats = [];
                    if ($l['grifos'] > 0) $stats[] = $l['grifos'] . ' ' . ($l['grifos'] === 1 ? 'grifo' : 'grifos');
                    if ($l['notas'] > 0) $stats[] = $l['notas'] . ' ' . ($l['notas'] === 1 ? 'nota' : 'notas');
                    if ($l['marcados'] > 0 && $l['notas'] === 0) $stats[] = $l['marcados'] . ' ' . ($l['marcados'] === 1 ? 'marcado' : 'marcados');
                @endphp
                @include('concursos.leis._card', ['l' => $l, 'fav' => $favSet->has($l['chave']), 'stats' => $stats, 'nomeGrupo' => $nomeGrupo, 'tag' => null])
            @endforeach
        </div>
    </details>
@endforeach
</div>

<div class="card vazio-filtro" id="vazioFiltro">Nenhuma lei encontrada para essa busca.</div>

<p class="rodape-acervo">
    Acervo <a href="https://github.com/ctresb/leis" target="_blank" rel="noopener">ctresb/leis</a>@if ($local) · cópia local em <code>{{ $local }}</code>@endif.
    Na dúvida, confira a fonte oficial indicada na página de cada norma.
</p>

<script>
(function () {
    const URL_PESQUISA = @json(route('concursos.leis.pesquisar'));
    const URL_FAV = @json(route('concursos.leis.favoritar', '__L__'));
    const URL_IMPORTAR = @json(route('concursos.leis.favoritas.importar'));
    const TOKEN = @json(csrf_token());
    const INDICE_OK = @json($indiceOk);
    const STORAGE_KEY = 'concursos.leis.favoritas';
    const filtro = document.getElementById('filtroLeis');
    const filtroWrap = document.getElementById('filtroWrap');
    const dicaSalto = document.getElementById('dicaSalto');
    const vazio = document.getElementById('vazioFiltro');
    const grupoFixadas = document.getElementById('grupoFixadas');
    const listaFixadas = document.getElementById('listaFixadas');
    const qtdFixadas = document.getElementById('qtdFixadas');
    const grupoAcervo = document.getElementById('grupoAcervo');
    const listaAcervo = document.getElementById('listaAcervo');
    const qtdAcervo = document.getElementById('qtdAcervo');
    const statusAcervo = document.getElementById('statusAcervo');
    const grupos = Array.from(document.querySelectorAll('#gruposLeis > .grupo'));
    const cards = Array.from(document.querySelectorAll('#gruposLeis .lei'));

    function norm(s) {
        return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
    }
    function compacto(s) { return norm(s).replace(/\s+/g, ''); }

    const indice = cards.map((el) => {
        const sigla = el.dataset.sigla;
        return {
            el,
            chave: el.dataset.chave,
            sigla,
            prefixo: el.dataset.prefixo || '',
            url: el.dataset.url,
            texto: norm(`${el.dataset.chave} ${sigla} ${el.dataset.nome} ${el.dataset.grupo}`),
            chavesSalto: Array.from(new Set([compacto(el.dataset.chave), compacto(sigla), compacto(sigla.split('/')[0])])),
        };
    });

    // ---------- Favoritas (no banco: valem no celular e no PC) ----------
    function marcarEstrelas(chave, ativo) {
        document.querySelectorAll(`.fav[data-fav="${CSS.escape(chave)}"]`).forEach((btn) => {
            btn.classList.toggle('ativo', ativo);
            btn.textContent = ativo ? '★' : '☆';
            btn.setAttribute('aria-pressed', ativo ? 'true' : 'false');
            btn.title = ativo ? 'Tirar das favoritas' : 'Favoritar';
        });
    }

    function contarFixadas() {
        const n = listaFixadas.querySelectorAll('.lei').length;
        qtdFixadas.textContent = String(n);
        grupoFixadas.classList.toggle('oculto', n === 0 || filtro.value.trim() !== '');
    }

    function cardDe(item) {
        const div = document.createElement('div');
        div.className = 'card lei';
        div.dataset.chave = item.chave;
        div.dataset.sigla = item.sigla;
        div.dataset.nome = item.nome;
        div.dataset.url = item.url;
        const topo = document.createElement('div');
        topo.className = 'lei-topo';
        const sig = document.createElement('span');
        sig.className = 'lei-sigla';
        sig.textContent = item.sigla;
        const acoes = document.createElement('div');
        acoes.className = 'lei-acoes';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'fav';
        btn.dataset.fav = item.chave;
        btn.dataset.sigla = item.sigla;
        btn.dataset.nome = item.nome;
        btn.dataset.url = item.url;
        btn.dataset.ementa = item.ementa || '';
        btn.setAttribute('aria-label', `Favoritar ${item.sigla}`);
        acoes.appendChild(btn);
        topo.append(sig, acoes);
        const a = document.createElement('a');
        a.className = 'lei-link';
        a.href = item.url;
        a.textContent = item.nome;
        div.append(topo, a);
        if (item.ementa && item.ementa !== item.nome) {
            const p = document.createElement('p');
            p.className = 'lei-ementa';
            p.textContent = item.ementa;
            div.appendChild(p);
        }
        if (item.revogada) {
            const m = document.createElement('div');
            m.className = 'lei-meta';
            m.innerHTML = '<span class="revogada">Revogada</span>';
            div.appendChild(m);
        }
        return div;
    }

    async function alternarFav(btn) {
        const chave = btn.dataset.fav;
        const querer = !btn.classList.contains('ativo');
        marcarEstrelas(chave, querer);
        try {
            const r = await fetch(URL_FAV.replace('__L__', encodeURIComponent(chave)), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': TOKEN },
                body: JSON.stringify({ favorita: querer }),
            });
            if (!r.ok) throw new Error(r.status);
        } catch (e) {
            marcarEstrelas(chave, !querer);
            alert('Não consegui salvar a favorita. Tente de novo.');
            return;
        }
        const existente = listaFixadas.querySelector(`.lei[data-chave="${CSS.escape(chave)}"]`);
        if (querer && !existente) {
            listaFixadas.prepend(cardDe({
                chave,
                sigla: btn.dataset.sigla || chave,
                nome: btn.dataset.nome || chave,
                url: btn.dataset.url,
                ementa: btn.dataset.ementa || '',
            }));
        } else if (!querer && existente) {
            existente.remove();
        }
        marcarEstrelas(chave, querer);
        contarFixadas();
    }

    document.addEventListener('click', (ev) => {
        const btn = ev.target.closest('.fav[data-fav]');
        if (!btn) return;
        ev.preventDefault();
        ev.stopPropagation();
        alternarFav(btn);
    });

    // Favoritas antigas, que ficavam só neste navegador: sobem para o banco uma vez.
    (async function importarAntigas() {
        let antigas = [];
        try { antigas = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]'); } catch (e) {}
        if (!Array.isArray(antigas) || !antigas.length) return;
        try {
            const r = await fetch(URL_IMPORTAR, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': TOKEN },
                body: JSON.stringify({ leis: antigas }),
            });
            if (!r.ok) return;
            localStorage.removeItem(STORAGE_KEY);
            if ((await r.json()).importadas > 0) location.reload();
        } catch (e) {}
    })();

    // ---------- Pesquisa ----------
    let saltoAtual = null;
    let pedido = 0;
    let espera = null;

    function detectarSalto(raw) {
        const m = raw.trim().match(/^(.+?)\s+(?:art\.?\s*)?(\d+(?:-[a-zA-Z])?)$/i);
        if (!m) return null;
        const cand = compacto(m[1]);
        if (!cand) return null;
        const alvo = indice.find((i) => i.chavesSalto.includes(cand));
        if (!alvo) return null;
        return { item: alvo, artigo: m[2].toUpperCase(), url: `${alvo.url}#${alvo.prefixo}art-${m[2].toLowerCase()}` };
    }

    const grupoTrechos = document.getElementById('grupoTrechos');
    const listaTrechos = document.getElementById('listaTrechos');
    const qtdTrechos = document.getElementById('qtdTrechos');

    // Trecho vem com \x01...\x02 em volta das palavras achadas: vira <mark> sem usar innerHTML.
    function trechoDe(t) {
        const a = document.createElement('a');
        a.className = 'card trecho';
        a.href = t.url;
        const onde = document.createElement('div');
        onde.className = 'trecho-onde';
        const sig = document.createElement('span');
        sig.className = 'lei-sigla';
        sig.textContent = t.sigla;
        const art = document.createElement('span');
        art.className = 'art';
        art.textContent = t.rotulo || '';
        onde.append(sig, art);
        if (t.nome && t.nome !== t.sigla) {
            const nome = document.createElement('span');
            nome.className = 'nome';
            nome.textContent = t.nome;
            onde.appendChild(nome);
        }
        const p = document.createElement('p');
        t.trecho.split('\x01').forEach((parte, i) => {
            const [achado, resto] = i === 0 ? ['', parte] : (parte.includes('\x02') ? parte.split('\x02') : [parte, '']);
            if (achado) {
                const m = document.createElement('mark');
                m.textContent = achado;
                p.appendChild(m);
            }
            if (resto) p.appendChild(document.createTextNode(resto));
        });
        a.append(onde, p);
        return a;
    }

    function limparAcervo() {
        listaTrechos.innerHTML = '';
        grupoTrechos.classList.add('oculto');
        listaAcervo.innerHTML = '';
        statusAcervo.textContent = '';
        grupoAcervo.classList.add('oculto');
    }

    async function pesquisarAcervo(raw) {
        const meu = ++pedido;
        grupoAcervo.classList.remove('oculto');
        if (!INDICE_OK) {
            statusAcervo.textContent = 'O índice do acervo ainda não foi criado (php artisan concursos:indexar-leis).';
            return;
        }
        statusAcervo.textContent = 'Pesquisando…';
        let dados;
        try {
            const r = await fetch(`${URL_PESQUISA}?q=${encodeURIComponent(raw)}`, { headers: { Accept: 'application/json' } });
            dados = await r.json();
        } catch (e) {
            if (meu === pedido) statusAcervo.textContent = 'Não consegui pesquisar agora.';
            return;
        }
        if (meu !== pedido) return;
        // As leis do material que já aparecem na lista de baixo não se repetem aqui.
        const doMaterial = new Set(indice.filter((i) => !i.el.classList.contains('oculto')).map((i) => i.chave));
        const itens = dados.itens.filter((i) => !doMaterial.has(i.chave));
        listaAcervo.innerHTML = '';
        itens.forEach((item) => {
            listaAcervo.appendChild(cardDe(item));
            marcarEstrelas(item.chave, item.favorita);
        });
        qtdAcervo.textContent = dados.itens.length >= 30 ? '30+' : String(itens.length);
        const trechos = dados.trechos || [];
        listaTrechos.innerHTML = '';
        trechos.forEach((t) => listaTrechos.appendChild(trechoDe(t)));
        qtdTrechos.textContent = String(trechos.length);
        grupoTrechos.classList.toggle('oculto', !trechos.length);
        statusAcervo.textContent = itens.length ? '' : (doMaterial.size || trechos.length ? '' : 'Nada no acervo para essa busca.');
        grupoAcervo.classList.toggle('oculto', !itens.length && (doMaterial.size > 0 || trechos.length > 0));
        vazio.classList.remove('visivel');
    }

    function aplicarFiltro() {
        const raw = filtro.value;
        const q = norm(raw);
        filtroWrap.classList.toggle('tem-texto', raw.trim() !== '');
        saltoAtual = detectarSalto(raw);

        if (saltoAtual) {
            dicaSalto.innerHTML = '';
            const span = document.createElement('span');
            span.textContent = `Pressione Enter para abrir ${saltoAtual.item.sigla}, Art. ${saltoAtual.artigo}`;
            const link = document.createElement('a');
            link.href = saltoAtual.url;
            link.textContent = 'Abrir agora →';
            dicaSalto.append(span, link);
            dicaSalto.classList.add('visivel');
        } else {
            dicaSalto.classList.remove('visivel');
            dicaSalto.innerHTML = '';
        }

        const termos = q ? q.split(' ') : [];
        let totalVisiveis = 0;
        indice.forEach((item) => {
            let bate = true;
            if (saltoAtual) bate = item.chave === saltoAtual.item.chave;
            else if (termos.length) bate = termos.every((t) => item.texto.includes(t));
            item.el.classList.toggle('oculto', !bate);
            if (bate) totalVisiveis++;
        });

        grupos.forEach((g) => {
            const vis = g.querySelectorAll('.lei:not(.oculto)').length;
            g.classList.toggle('oculto', vis === 0);
            const qtd = g.querySelector('.qtd');
            if (qtd) qtd.textContent = String(vis);
            if (q && vis > 0) g.open = true;
        });

        contarFixadas();
        clearTimeout(espera);
        if (!saltoAtual && q.length >= 2) {
            vazio.classList.remove('visivel');
            espera = setTimeout(() => pesquisarAcervo(raw.trim()), 250);
        } else {
            pedido++;
            limparAcervo();
            vazio.classList.toggle('visivel', totalVisiveis === 0);
        }
    }

    filtro.addEventListener('input', aplicarFiltro);

    filtro.addEventListener('keydown', (ev) => {
        if (ev.key === 'Escape') {
            filtro.value = '';
            aplicarFiltro();
            filtro.blur();
            return;
        }
        if (ev.key === 'Enter') {
            if (saltoAtual) {
                ev.preventDefault();
                window.location.href = saltoAtual.url;
                return;
            }
            const visiveis = Array.from(document.querySelectorAll('#listaAcervo .lei, #gruposLeis .lei:not(.oculto)'));
            if (visiveis.length === 1) {
                ev.preventDefault();
                window.location.href = visiveis[0].dataset.url;
            }
        }
    });

    document.addEventListener('keydown', (ev) => {
        const tag = (document.activeElement?.tagName || '').toLowerCase();
        const editando = tag === 'input' || tag === 'textarea' || tag === 'select' || document.activeElement?.isContentEditable;
        if (((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') || (ev.key === '/' && !editando && !ev.ctrlKey && !ev.metaKey && !ev.altKey)) {
            ev.preventDefault();
            filtro.focus();
            filtro.select();
        }
    });

    document.querySelectorAll('.fav[data-fav]').forEach((b) => marcarEstrelas(b.dataset.fav, b.classList.contains('ativo')));
})();
</script>
@endsection
