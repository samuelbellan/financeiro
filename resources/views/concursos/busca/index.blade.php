@extends('concursos.layout')

@section('title', 'Editais abertos')

@section('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" crossorigin="">
@endsection

@section('css')
    .wrap { max-width: 1240px; }
    .resumo { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .kpi { background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 12px 14px; }
    .kpi b { display: block; font-size: 22px; line-height: 1.2; font-variant-numeric: tabular-nums; }
    .kpi span { font-size: 13px; color: var(--muted); }
    .filtros { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 12px; }
    .filtros input, .filtros select { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 10px; padding: 9px 12px; font: inherit; font-size: 14px; }
    .filtros input[type=search] { flex: 1 1 240px; }
    .filtros input[type=number] { width: 150px; }
    .chips { display: inline-flex; gap: 6px; flex-wrap: wrap; }
    .chip { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--line); background: var(--card); color: var(--muted); border-radius: 99px; padding: 6px 12px; font-size: 13px; font-weight: 600; cursor: pointer; user-select: none; }
    .chip input { position: absolute; opacity: 0; pointer-events: none; }
    .chip:has(input:checked) { background: var(--accent-soft); color: var(--accent); border-color: color-mix(in srgb, var(--accent) 40%, var(--line)); }
    .filtro-ativo { display: inline-flex; align-items: center; gap: 6px; background: var(--accent); color: var(--accent-ink); border: 0; border-radius: 99px; padding: 6px 12px; font: 600 13px/1 Inter, system-ui, sans-serif; cursor: pointer; }

    .palco { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); gap: 14px; align-items: start; }
    @media (max-width: 900px) { .palco { grid-template-columns: 1fr; } }
    .mapa-caixa { position: sticky; top: 12px; background: var(--card); border: 1px solid var(--line); border-radius: 14px; overflow: hidden; }
    @media (max-width: 900px) { .mapa-caixa { position: relative; top: 0; } }
    #mapa { height: min(72vh, 640px); background: var(--bg); }
    .mapa-barra { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; padding: 8px 10px; border-top: 1px solid var(--line); font-size: 13px; color: var(--muted); }
    .seg { display: inline-flex; border: 1px solid var(--line); border-radius: 99px; overflow: hidden; }
    .seg button { border: 0; background: transparent; color: var(--muted); font: 600 13px/1 Inter, system-ui, sans-serif; padding: 7px 12px; cursor: pointer; }
    .seg button[aria-pressed=true] { background: var(--accent); color: var(--accent-ink); }
    .legenda { display: inline-flex; gap: 10px; margin-left: auto; align-items: center; }
    .legenda i { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 4px; vertical-align: -1px; }

    .lista-topo { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; font-size: 14px; }
    .lista-topo .muted { flex: 1; }
    .lista-topo select { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 10px; padding: 7px 10px; font: inherit; font-size: 13px; }
    .lista { display: flex; flex-direction: column; gap: 8px; }
    .item { display: flex; gap: 12px; background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 12px; animation: surgir .2s ease both; transition: border-color .15s, box-shadow .15s; }
    .item:hover, .item.foco { border-color: color-mix(in srgb, var(--accent) 50%, var(--line)); box-shadow: 0 2px 10px color-mix(in srgb, var(--accent) 12%, transparent); }
    .logo { flex: none; width: 44px; height: 44px; border-radius: 10px; background: #fff; border: 1px solid var(--line); object-fit: contain; }
    .logo.vazio { display: grid; place-items: center; font-weight: 700; color: var(--muted); background: var(--bg); font-size: 13px; }
    .item-corpo { flex: 1; min-width: 0; }
    .item h3 { font-size: 15px; margin: 0; line-height: 1.35; }
    .item h3 a { color: var(--ink); text-decoration: none; }
    .item h3 a:hover { color: var(--accent); text-decoration: underline; }
    .item .sub { font-size: 13px; color: var(--muted); margin: 2px 0 6px; overflow-wrap: anywhere; }
    .tags { display: flex; gap: 6px; flex-wrap: wrap; font-size: 12px; }
    .tag { border-radius: 99px; padding: 2px 9px; background: var(--bg); color: var(--muted); font-weight: 600; white-space: nowrap; }
    .tag.sal { background: var(--ok-soft); color: var(--ok); }
    .tag.vg { background: var(--accent-soft); color: var(--accent); }
    .tag.prazo { background: var(--warn-soft); color: var(--warn); }
    .tag.urgente { background: var(--no-soft); color: var(--no); }
    .tag.ps { background: color-mix(in srgb, #8b5cf6 16%, var(--card)); color: color-mix(in srgb, #8b5cf6 85%, var(--ink)); }
    .item .acoes { display: flex; flex-direction: column; gap: 6px; align-items: flex-end; }
    .mini { border: 1px solid var(--line); background: var(--card); color: var(--muted); border-radius: 8px; padding: 5px 9px; font: 600 12px/1 Inter, system-ui, sans-serif; cursor: pointer; white-space: nowrap; text-decoration: none; }
    .mini:hover { color: var(--accent); border-color: var(--accent); }
    .mais { margin: 12px auto 0; display: flex; }
    .mais[hidden] { display: none; }
    .estado-vazio { text-align: center; padding: 40px 16px; color: var(--muted); background: var(--card); border: 1px dashed var(--line); border-radius: 14px; }
    .fonte { font-size: 12px; color: var(--muted); margin-top: 14px; }

    /* Leaflet no tema do módulo */
    :root[data-theme=dark] .leaflet-tile-pane { filter: invert(1) hue-rotate(180deg) brightness(.9) contrast(.9) saturate(.4); }
    :root[data-theme=light] .leaflet-tile-pane { filter: saturate(.55) brightness(1.03); }
    .leaflet-container { font: 13px/1.4 Inter, system-ui, sans-serif; }
    .leaflet-popup-content-wrapper, .leaflet-popup-tip, .leaflet-tooltip { background: var(--card); color: var(--ink); border: 1px solid var(--line); box-shadow: 0 6px 24px rgba(0,0,0,.18); }
    .leaflet-tooltip:before { display: none; }
    .leaflet-popup-content { margin: 12px 14px; min-width: 220px; max-width: 300px; }
    .leaflet-popup-content h4 { margin: 0 0 2px; font-size: 14px; }
    .leaflet-popup-content .pop-lista { max-height: 220px; overflow: auto; margin: 6px 0 0; padding: 0; list-style: none; }
    .leaflet-popup-content .pop-lista li { padding: 6px 0; border-top: 1px solid var(--line); }
    .leaflet-popup-content .pop-lista a { font-weight: 600; text-decoration: none; }
    .leaflet-bar a { background: var(--card); color: var(--ink); border-color: var(--line); }
    .leaflet-control-attribution { background: color-mix(in srgb, var(--card) 80%, transparent) !important; color: var(--muted); }
    .leaflet-control-attribution a { color: var(--muted); }
    .bolha { display: grid; place-items: center; border-radius: 50%; color: #fff; font-weight: 700; font-size: 12px; background: color-mix(in srgb, var(--accent) 88%, transparent); border: 3px solid color-mix(in srgb, var(--accent) 35%, transparent); background-clip: padding-box; box-shadow: 0 2px 8px rgba(0,0,0,.25); }
    .bolha.m { background-color: color-mix(in srgb, #e8590c 88%, transparent); border-color: color-mix(in srgb, #e8590c 35%, transparent); }
    .bolha.g { background-color: color-mix(in srgb, #c92a2a 88%, transparent); border-color: color-mix(in srgb, #c92a2a 35%, transparent); }
    .rotulo-uf { background: transparent; border: 0; box-shadow: none; font-weight: 700; color: var(--ink); text-shadow: 0 0 3px var(--card), 0 0 3px var(--card); font-size: 12px; text-align: center; line-height: 1.1; }
    .rotulo-uf small { display: block; font-weight: 600; color: var(--muted); font-size: 10px; }
@endsection

@section('content')
<div class="top">
    <h1>Editais abertos no Brasil</h1>
    <button type="button" class="btn" id="btn-perto" title="Ordenar pelos mais próximos da sua localização">📍 Perto de mim</button>
    <button type="button" class="btn" id="btn-atualizar" title="Buscar de novo no PCI Concursos">↻ Atualizar</button>
</div>

<div class="resumo" aria-live="polite">
    <div class="kpi"><b id="k-total">—</b><span>editais no filtro</span></div>
    <div class="kpi"><b id="k-vagas">—</b><span>vagas somadas</span></div>
    <div class="kpi"><b id="k-sal">—</b><span>maior salário</span></div>
    <div class="kpi"><b id="k-ufs">—</b><span>estados com edital</span></div>
</div>

<form class="filtros" id="filtros" onsubmit="return false">
    <input type="search" id="f-q" placeholder="Órgão, cargo, cidade… (ex.: fiscal, tribunal, Campo Grande)" aria-label="Buscar">
    <select id="f-uf" aria-label="Estado">
        <option value="">Todo o Brasil</option>
        <option value="NAC">Só nacionais</option>
        @foreach ($estados as $sigla => [$nome])
            <option value="{{ $sigla }}">{{ $sigla }} · {{ $nome }}</option>
        @endforeach
    </select>
    <input type="number" id="f-sal" min="0" step="500" placeholder="Salário mín. R$" aria-label="Salário mínimo">
    <select id="f-tipo" aria-label="Tipo">
        <option value="">Concursos e seleções</option>
        <option value="concurso">Só concursos</option>
        <option value="processo_seletivo">Só processos seletivos</option>
    </select>
    <span class="chips" role="group" aria-label="Escolaridade">
        @foreach (['Fundamental', 'Médio', 'Técnico', 'Superior'] as $n)
            <label class="chip"><input type="checkbox" name="nivel" value="{{ $n }}">{{ $n }}</label>
        @endforeach
    </span>
    <label class="chip"><input type="checkbox" id="f-abertas" checked>Inscrições abertas</label>
</form>

<div class="palco">
    <div class="mapa-caixa">
        <div id="mapa" role="region" aria-label="Mapa dos concursos"></div>
        <div class="mapa-barra">
            <span class="seg" role="group" aria-label="Visão do mapa">
                <button type="button" data-modo="cidades" aria-pressed="true">Cidades</button>
                <button type="button" data-modo="estados" aria-pressed="false">Estados</button>
            </span>
            <label class="chip"><input type="checkbox" id="f-area">Listar só a área visível</label>
            <span class="legenda" id="legenda"></span>
        </div>
    </div>

    <section aria-label="Lista de editais">
        <div class="lista-topo">
            <span class="muted" id="contagem">Carregando editais…</span>
            <span id="ativo-uf"></span>
            <select id="f-ordem" aria-label="Ordenar">
                <option value="prazo">Prazo mais próximo</option>
                <option value="salario">Maior salário</option>
                <option value="vagas">Mais vagas</option>
                <option value="nome">Órgão (A–Z)</option>
                <option value="distancia" hidden>Mais perto de mim</option>
            </select>
        </div>
        <div class="lista" id="lista">
            @for ($i = 0; $i < 6; $i++)
                <div class="item"><div class="logo esqueleto"></div><div class="item-corpo"><div class="esqueleto" style="height:14px;width:70%"></div><div class="esqueleto" style="height:12px;width:45%;margin-top:8px"></div></div></div>
            @endfor
        </div>
        <button type="button" class="btn mais" id="mais" hidden>Mostrar mais</button>
        <p class="fonte">Fonte: <a href="https://www.pciconcursos.com.br/concursos/" target="_blank" rel="noopener">PCI Concursos</a>, atualizada a cada 6 h<span id="atualizado"></span>. Raspagem adaptada do projeto <a href="https://github.com/danielnery46/buscar-concursos" target="_blank" rel="noopener">Buscar Concursos</a> (Apache 2.0). Pontos sem cidade identificada ficam na capital do estado. Confira sempre o edital oficial.</p>
    </section>
</div>
@endsection

@section('js')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" crossorigin=""></script>
<script>
(function () {
    var URL_DADOS = @json(route('concursos.busca.dados'));
    var URL_GEO = @json(asset('data/concursos/brasil-uf.geojson'));
    var ESTADOS = @json($estados);
    var IBGE = { 11:'RO',12:'AC',13:'AM',14:'RR',15:'PA',16:'AP',17:'TO',21:'MA',22:'PI',23:'CE',24:'RN',25:'PB',26:'PE',27:'AL',28:'SE',29:'BA',31:'MG',32:'ES',33:'RJ',35:'SP',41:'PR',42:'SC',43:'RS',50:'MS',51:'MT',52:'GO',53:'DF' };
    var POR_PAGINA = 30;
    var HOJE = new Date().toISOString().slice(0, 10);

    var $ = function (id) { return document.getElementById(id); };
    var todos = [], filtrados = [], visiveis = [], pagina = 1, modo = 'cidades', eu = null;
    var marcadorDe = new Map();

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function norm(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function brl(n) { return n ? n.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL', maximumFractionDigits: 0 }) : '—'; }
    function num(n) { return n.toLocaleString('pt-BR'); }
    function diasAte(d) { return d ? Math.round((new Date(d + 'T12:00:00') - new Date(HOJE + 'T12:00:00')) / 864e5) : null; }
    function km(a, b) {
        var r = Math.PI / 180, dLat = (b.lat - a.lat) * r, dLon = (b.lon - a.lon) * r;
        var h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLon / 2) ** 2;
        return 12742 * Math.asin(Math.sqrt(h));
    }
    function cor(nome) { return getComputedStyle(document.documentElement).getPropertyValue(nome).trim(); }

    // ---------- mapa ----------
    var mapa = L.map('mapa', { zoomSnap: .5, minZoom: 3, maxZoom: 18, maxBounds: [[-40, -85], [10, -25]], worldCopyJump: false }).fitBounds([[-33.8, -73.9], [5.3, -34.8]]);
    // Tiles do OpenStreetMap; no tema escuro, invertidos por CSS (não exige chave de API).
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> · malha IBGE'
    }).addTo(mapa);
    function aplicarTiles() { if (camadaUF) { camadaUF.setStyle(estiloUF); } }
    new MutationObserver(aplicarTiles).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

    var grupo = L.markerClusterGroup({
        showCoverageOnHover: false, maxClusterRadius: 48, spiderfyOnMaxZoom: true,
        iconCreateFunction: function (c) {
            var n = c.getChildCount(), cls = n >= 50 ? 'g' : n >= 10 ? 'm' : '', tam = n >= 50 ? 46 : n >= 10 ? 38 : 32;
            return L.divIcon({ html: '<div class="bolha ' + cls + '" style="width:' + tam + 'px;height:' + tam + 'px">' + n + '</div>', className: '', iconSize: [tam, tam] });
        }
    }).addTo(mapa);

    var camadaUF = null, contagemUF = {}, rotulos = L.layerGroup();
    function estiloUF(f) {
        var uf = IBGE[f.properties.codarea], n = contagemUF[uf] || 0, max = Math.max(1, Math.max.apply(null, Object.values(contagemUF).concat([1])));
        var sel = $('f-uf').value === uf;
        var t = modo === 'estados' ? (n ? .15 + .7 * Math.sqrt(n / max) : 0.03) : (sel ? .12 : 0.02);
        return { color: sel ? cor('--accent') : cor('--muted'), weight: sel ? 2.5 : .8, opacity: modo === 'estados' || sel ? .9 : .45, fillColor: cor('--accent'), fillOpacity: t };
    }
    fetch(URL_GEO).then(function (r) { return r.json(); }).then(function (geo) {
        camadaUF = L.geoJSON(geo, {
            style: estiloUF,
            onEachFeature: function (f, camada) {
                var uf = IBGE[f.properties.codarea];
                camada.on('mouseover', function () {
                    camada.setStyle({ weight: 2.5, color: cor('--accent') });
                    camada.bindTooltip('<b>' + esc(ESTADOS[uf][0]) + '</b><br>' + (contagemUF[uf] || 0) + ' editais no filtro<br><span class="muted">clique para filtrar</span>', { sticky: true }).openTooltip();
                });
                camada.on('mouseout', function () { camadaUF.resetStyle(camada); });
                camada.on('click', function () {
                    $('f-uf').value = $('f-uf').value === uf ? '' : uf;
                    aplicar(true);
                });
                camada._uf = uf;
            }
        }).addTo(mapa);
        camadaUF.bringToBack();
        atualizarCamadaUF();
    }).catch(function () {});
    aplicarTiles();

    function atualizarCamadaUF() {
        contagemUF = {};
        filtradosSemUF().forEach(function (j) { if (j.uf) contagemUF[j.uf] = (contagemUF[j.uf] || 0) + 1; });
        if (!camadaUF) return;
        camadaUF.setStyle(estiloUF);
        rotulos.clearLayers();
        if (modo === 'estados') {
            camadaUF.eachLayer(function (c) {
                var n = contagemUF[c._uf] || 0;
                if (!n) return;
                L.marker(c.getBounds().getCenter(), { interactive: false, icon: L.divIcon({ className: 'rotulo-uf', html: c._uf + '<small>' + n + '</small>', iconSize: [40, 28] }) }).addTo(rotulos);
            });
        }
    }

    function popupHtml(lista) {
        var cid = lista[0].cidade + (lista[0].uf ? ' – ' + lista[0].uf : '');
        var h = '<h4>' + esc(cid) + '</h4><span class="muted small">' + lista.length + (lista.length > 1 ? ' editais' : ' edital') + (lista[0].aproximado ? ' · local aproximado (capital)' : '') + '</span><ul class="pop-lista">';
        lista.forEach(function (j) {
            h += '<li><a href="' + esc(j.link) + '" target="_blank" rel="noopener">' + esc(j.orgao) + '</a><br><span class="muted">' +
                [j.vagas, j.salario, j.prazo ? 'até ' + (j.prazo_fim ? j.prazo_fim.split('-').reverse().join('/') : j.prazo) : ''].filter(Boolean).map(esc).join(' · ') + '</span></li>';
        });
        return h + '</ul>';
    }

    function desenharMarcadores() {
        grupo.clearLayers();
        marcadorDe.clear();
        if (modo !== 'cidades') { mapa.removeLayer(grupo); mapa.addLayer(rotulos); return; }
        mapa.addLayer(grupo); mapa.removeLayer(rotulos);
        // Um marcador por ponto (cidade); o popup lista todos os editais dali.
        var porPonto = new Map();
        filtrados.forEach(function (j) {
            if (j.lat == null) return;
            var k = j.lat + ',' + j.lon;
            if (!porPonto.has(k)) porPonto.set(k, []);
            porPonto.get(k).push(j);
        });
        var marcadores = [];
        porPonto.forEach(function (lista) {
            var n = lista.length, ps = lista.every(function (j) { return j.tipo === 'processo_seletivo'; });
            var m = L.circleMarker([lista[0].lat, lista[0].lon], {
                radius: Math.min(14, 6 + Math.sqrt(n) * 2), weight: 2, color: '#fff',
                fillColor: ps ? '#8b5cf6' : (lista[0].aproximado ? cor('--warn') : cor('--accent')), fillOpacity: .9
            });
            m.bindPopup(function () { return popupHtml(lista); }, { maxWidth: 320 });
            m.bindTooltip(esc(lista[0].cidade) + ' · ' + n, { direction: 'top', offset: [0, -6] });
            lista.forEach(function (j) { marcadorDe.set(j.link, m); });
            marcadores.push(m);
        });
        grupo.addLayers(marcadores);
    }

    $('legenda').innerHTML = '<span><i style="background:var(--accent)"></i>cidade</span><span><i style="background:var(--warn)"></i>capital (aprox.)</span><span><i style="background:#8b5cf6"></i>seleção</span>';

    document.querySelectorAll('.seg button').forEach(function (b) {
        b.addEventListener('click', function () {
            modo = b.dataset.modo;
            document.querySelectorAll('.seg button').forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
            desenharMarcadores(); atualizarCamadaUF();
        });
    });

    // ---------- filtros ----------
    function niveisMarcados() { return Array.from(document.querySelectorAll('input[name=nivel]:checked')).map(function (i) { return i.value; }); }
    function passa(j, ignorarUF) {
        var q = norm($('f-q').value).trim(), sal = parseFloat($('f-sal').value) || 0, tipo = $('f-tipo').value, uf = $('f-uf').value, niv = niveisMarcados();
        if (!ignorarUF && uf === 'NAC' && !j.nacional) return false;
        if (!ignorarUF && uf && uf !== 'NAC' && j.uf !== uf) return false;
        if (tipo && j.tipo !== tipo) return false;
        if (sal && j.salario_max < sal) return false;
        if (niv.length && !niv.some(function (n) { return j.niveis.indexOf(n) >= 0; })) return false;
        if ($('f-abertas').checked && j.prazo_fim && j.prazo_fim < HOJE) return false;
        if (q && !q.split(/\s+/).every(function (p) { return j._busca.indexOf(p) >= 0; })) return false;
        return true;
    }
    function filtradosSemUF() { return todos.filter(function (j) { return passa(j, true); }); }

    function ordenar(lista) {
        var o = $('f-ordem').value;
        var porPrazo = function (a, b) { return (a.prazo_fim || '9999') < (b.prazo_fim || '9999') ? -1 : (a.prazo_fim || '9999') > (b.prazo_fim || '9999') ? 1 : 0; };
        var f = {
            prazo: porPrazo,
            salario: function (a, b) { return b.salario_max - a.salario_max || porPrazo(a, b); },
            vagas: function (a, b) { return b.vagas_num - a.vagas_num || porPrazo(a, b); },
            nome: function (a, b) { return a.orgao.localeCompare(b.orgao, 'pt-BR'); },
            distancia: function (a, b) { return (a._km ?? 1e9) - (b._km ?? 1e9); }
        }[o];
        return lista.sort(f);
    }

    function aplicar(zoomUF) {
        filtrados = todos.filter(function (j) { return passa(j, false); });
        var uf = $('f-uf').value;
        $('ativo-uf').innerHTML = uf ? '<button type="button" class="filtro-ativo" id="limpa-uf">' + (uf === 'NAC' ? 'Nacionais' : esc(ESTADOS[uf][0])) + ' ✕</button>' : '';
        if (uf) $('limpa-uf').onclick = function () { $('f-uf').value = ''; aplicar(true); };
        desenharMarcadores();
        atualizarCamadaUF();
        if (zoomUF) {
            var alvo = null;
            if (camadaUF && uf && uf !== 'NAC') camadaUF.eachLayer(function (c) { if (c._uf === uf) alvo = c.getBounds(); });
            mapa.flyToBounds(alvo || [[-33.8, -73.9], [5.3, -34.8]], { duration: .6, padding: [20, 20] });
        }
        listar();
    }

    function listar() {
        visiveis = filtrados;
        if ($('f-area').checked) {
            var b = mapa.getBounds();
            visiveis = filtrados.filter(function (j) { return j.lat != null && b.contains([j.lat, j.lon]); });
        }
        ordenar(visiveis);
        pagina = 1;
        var vagas = 0, sal = 0, ufs = new Set();
        visiveis.forEach(function (j) { vagas += j.vagas_num; sal = Math.max(sal, j.salario_max); if (j.uf) ufs.add(j.uf); });
        $('k-total').textContent = num(visiveis.length);
        $('k-vagas').textContent = num(vagas);
        $('k-sal').textContent = brl(sal);
        $('k-ufs').textContent = ufs.size;
        $('contagem').textContent = visiveis.length ? num(visiveis.length) + (visiveis.length > 1 ? ' editais' : ' edital') : 'Nenhum edital';
        renderLista();
    }

    function cartao(j) {
        var d = diasAte(j.prazo_fim), prazo = '';
        if (j.prazo_fim) {
            var dt = j.prazo_fim.split('-').reverse().join('/');
            prazo = d < 0 ? '<span class="tag">encerrado ' + dt + '</span>' : '<span class="tag ' + (d <= 3 ? 'urgente' : 'prazo') + '">' + (d === 0 ? 'termina hoje' : d === 1 ? 'termina amanhã' : 'até ' + dt + ' · ' + d + ' dias') + '</span>';
        } else if (j.prazo) prazo = '<span class="tag prazo">' + esc(j.prazo) + '</span>';
        var ini = esc((j.orgao.match(/[A-ZÀ-Ú]/g) || ['?']).slice(0, 3).join(''));
        var logo = j.logo ? '<img class="logo" loading="lazy" src="' + esc(j.logo) + '" alt="" onerror="this.outerHTML=\'<div class=&quot;logo vazio&quot;>' + ini + '</div>\'">' : '<div class="logo vazio">' + ini + '</div>';
        var onde = j.nacional ? 'Nacional' : esc(j.cidade || '') + ' – ' + esc(j.uf) + (j.aproximado ? ' <span title="Cidade não identificada; marcado na capital">(aprox.)</span>' : '');
        if (j._km != null && !j.nacional) onde += ' · ' + Math.round(j._km) + ' km';
        return '<article class="item" data-link="' + esc(j.link) + '">' + logo +
            '<div class="item-corpo"><h3><a href="' + esc(j.link) + '" target="_blank" rel="noopener" title="' + esc(j.titulo) + '">' + esc(j.orgao) + '</a></h3>' +
            '<div class="sub">' + onde + (j.cargos.length ? ' · ' + esc(j.cargos.slice(0, 4).join(', ')) : '') + '</div>' +
            '<div class="tags">' + (j.tipo === 'processo_seletivo' ? '<span class="tag ps">seleção</span>' : '') +
            (j.salario ? '<span class="tag sal">' + esc(j.salario) + '</span>' : '') +
            (j.vagas ? '<span class="tag vg">' + esc(j.vagas) + '</span>' : '') +
            j.niveis.map(function (n) { return '<span class="tag">' + esc(n) + '</span>'; }).join('') + prazo + '</div></div>' +
            '<div class="acoes">' + (j.lat != null ? '<button type="button" class="mini" data-ver="' + esc(j.link) + '">Ver no mapa</button>' : '') +
            '<a class="mini" href="' + esc(j.link) + '" target="_blank" rel="noopener">Edital ↗</a></div></article>';
    }

    function renderLista() {
        var fatia = visiveis.slice(0, pagina * POR_PAGINA);
        $('lista').innerHTML = fatia.length ? fatia.map(cartao).join('') :
            '<div class="estado-vazio"><strong>Nada com esses filtros.</strong><br>Tente tirar algum filtro ou ' + ($('f-area').checked ? 'afastar o mapa.' : 'buscar por outro termo.') + '</div>';
        $('mais').hidden = visiveis.length <= fatia.length;
        $('mais').textContent = 'Mostrar mais (' + num(visiveis.length - fatia.length) + ')';
    }
    $('mais').addEventListener('click', function () { pagina++; renderLista(); });

    $('lista').addEventListener('click', function (e) {
        var b = e.target.closest('[data-ver]');
        if (!b) return;
        var m = marcadorDe.get(b.dataset.ver);
        if (modo !== 'cidades') document.querySelector('.seg button[data-modo=cidades]').click(), m = marcadorDe.get(b.dataset.ver);
        if (!m) return;
        if (innerWidth <= 900) $('mapa').scrollIntoView({ behavior: 'smooth', block: 'center' });
        grupo.zoomToShowLayer(m, function () { mapa.setView(m.getLatLng(), Math.max(mapa.getZoom(), 9)); m.openPopup(); });
    });
    $('lista').addEventListener('mouseover', function (e) {
        var it = e.target.closest('.item');
        if (!it || it._marcado) return;
        it._marcado = true;
        var m = marcadorDe.get(it.dataset.link);
        if (m && grupo.hasLayer(m) && mapa.hasLayer(m)) { m.setStyle({ weight: 4, color: cor('--ink') }); it.addEventListener('mouseleave', function f() { m.setStyle({ weight: 2, color: '#fff' }); it._marcado = false; it.removeEventListener('mouseleave', f); }); }
        else it._marcado = false;
    });

    var timer;
    $('f-q').addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { aplicar(false); }, 200); });
    ['f-sal', 'f-tipo', 'f-abertas'].forEach(function (id) { $(id).addEventListener('change', function () { aplicar(false); }); });
    $('f-uf').addEventListener('change', function () { aplicar(true); });
    document.querySelectorAll('input[name=nivel]').forEach(function (i) { i.addEventListener('change', function () { aplicar(false); }); });
    $('f-ordem').addEventListener('change', listar);
    $('f-area').addEventListener('change', listar);
    mapa.on('moveend', function () { if ($('f-area').checked) listar(); });

    $('btn-perto').addEventListener('click', function () {
        if (!navigator.geolocation) return alert('Seu navegador não informa a localização.');
        $('btn-perto').disabled = true;
        navigator.geolocation.getCurrentPosition(function (p) {
            eu = { lat: p.coords.latitude, lon: p.coords.longitude };
            todos.forEach(function (j) { j._km = j.lat != null ? km(eu, j) : null; });
            var o = $('f-ordem'); o.querySelector('[value=distancia]').hidden = false; o.value = 'distancia';
            L.circleMarker([eu.lat, eu.lon], { radius: 7, color: '#fff', weight: 3, fillColor: '#12805c', fillOpacity: 1 }).addTo(mapa).bindTooltip('Você');
            mapa.flyTo([eu.lat, eu.lon], 7, { duration: .6 });
            $('btn-perto').disabled = false;
            listar();
        }, function () { $('btn-perto').disabled = false; alert('Não consegui sua localização (permissão negada?).'); }, { timeout: 10000 });
    });

    // ---------- dados ----------
    function carregar(atualizar) {
        $('contagem').textContent = atualizar ? 'Buscando no PCI Concursos…' : 'Carregando editais…';
        $('btn-atualizar').disabled = true;
        return fetch(URL_DADOS + (atualizar ? '?atualizar=1' : ''), { headers: { Accept: 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                todos = d.itens.map(function (j) {
                    j._busca = norm([j.orgao, j.titulo, j.cidade, j.uf, j.uf && ESTADOS[j.uf] ? ESTADOS[j.uf][0] : 'nacional', j.cargos.join(' '), j.niveis.join(' ')].join(' '));
                    if (eu) j._km = j.lat != null ? km(eu, j) : null;
                    return j;
                });
                var dt = new Date(d.atualizado);
                $('atualizado').textContent = ' (última: ' + dt.toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) + (d.origem === 'cache' ? ', PCI fora do ar agora' : '') + ')';
                aplicar(false);
            })
            .catch(function () {
                $('lista').innerHTML = '<div class="estado-vazio"><strong>Não consegui buscar os editais.</strong><br>O PCI Concursos pode estar fora do ar. Tente de novo em alguns minutos.</div>';
                $('contagem').textContent = '';
            })
            .finally(function () { $('btn-atualizar').disabled = false; });
    }
    $('btn-atualizar').addEventListener('click', function () { carregar(true); });
    carregar(false);
})();
</script>
@endsection
