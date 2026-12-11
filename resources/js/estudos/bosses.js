// Bosses da Jornada (31 bosses da BOSS PROGRESSION 01 to 31 com suporte a modelos 3D).
// Fonte de dados: bosses.json. Bosses com status_3d "pronto" possuem modelo 3D (.glb); os demais são 2D.
// Novos modelos podem ser adicionados apenas atualizando o JSON e copiando os arquivos para public/bosses/modelos/.

import bossesData from './bosses.json';

import { BOSS_FALAS } from './boss-falas.js';

const escSvg = (s) => String(s ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');

/** Cores padrão vibrantes para os bosses que não possuem cor_destaque no JSON. */
const DEFAULT_COLORS = {
    1: '#4EBA6F', 2: '#5C7080', 3: '#7FB069', 4: '#E76F51', 5: '#9B5DE5',
    6: '#FF5A4A', 7: '#5FB8FF', 8: '#8338EC', 9: '#E09F3E', 10: '#6B705C',
    11: '#A0C4FF', 12: '#FF6B35', 13: '#2A9D8F', 14: '#F4A261', 15: '#D62828',
    16: '#A68A64', 17: '#52B788', 18: '#DDA15E', 19: '#E63946', 20: '#1D3557',
    21: '#9E2A2B', 22: '#9FE8FF', 23: '#6F1D1B', 24: '#B5838D', 25: '#F77F00',
    26: '#48CAE4', 27: '#7209B7', 28: '#B5179E', 29: '#457B9D', 30: '#3A0CA3',
    31: '#FFD166',
};

export const BOSSES = bossesData.bosses.map((b) => {
    const is3D = b.status_3d === 'pronto' && Boolean(b.modelo);
    const cor = b.cor_destaque || DEFAULT_COLORS[b.numero] || '#5FB8FF';
    const lore = b.lore || BOSS_FALAS[b.numero]?.lore || '';
    const num = String(b.numero).padStart(2, '0');
    return {
        numero: b.numero,
        id: b.id,
        nome: b.nome,
        ato: b.ato,
        status_3d: b.status_3d,
        is3D,
        modelo: b.modelo,
        imagem_fonte: b.imagem_fonte,
        lore,
        titulo: lore || b.ato,
        fala: lore ? `“${lore}”` : `“Eu sou ${b.nome}, guardião de ${b.ato}!”`,
        cor,
        // Recortes da ilustração BOSS PROGRESSION (public/bosses/miniaturas): retrato quadrado e cena larga.
        retrato: `/bosses/miniaturas/boss-${num}-q.webp`,
        cena: `/bosses/miniaturas/boss-${num}.webp`,
        orientacao_yaw_graus: b.orientacao_yaw_graus ?? 0,
        triangulos: b.triangulos,
        tamanho_bytes: b.tamanho_bytes,
        observacao: b.observacao,
    };
});

/**
 * Retrato do boss (miniatura em mapa, lista e vitórias).
 * `hp`/`maxHp` mostram o anel de vida; `defeated` põe o carimbo de nocaute; `locked` mostra só a silhueta.
 */
export function bossSvg(index, { size = 200, hp = null, maxHp = null, defeated = false, locked = false, label = '' } = {}) {
    const boss = BOSSES[((index % BOSSES.length) + BOSSES.length) % BOSSES.length];
    const cls = ['boss-portrait', defeated ? 'is-defeated' : '', locked ? 'is-locked' : ''].filter(Boolean).join(' ');
    const pct = hp !== null && maxHp ? Math.max(0, Math.min(100, (hp / maxHp) * 100)) : null;
    const alt = label || (locked ? `${boss.nome} (ainda à frente)` : boss.nome);
    return `<span class="${cls}" style="--boss:${boss.cor};--s:${size}px${pct !== null ? `;--hp:${pct}%` : ''}" role="img" aria-label="${escSvg(alt)}">
        <img src="${boss.retrato}" alt="" loading="lazy" decoding="async" draggable="false">
        ${pct !== null ? '<i class="bp-ring"></i>' : ''}
        ${locked ? '<b class="bp-lock" aria-hidden="true">🔒</b>' : ''}
        ${defeated ? '<b class="bp-ko">KO</b>' : ''}
    </span>`;
}

let modelViewerLoaded = false;

/** Carrega dinamicamente a versão recomendada @google/model-viewer@3.5.0 apenas quando necessário. */
export function ensureModelViewer() {
    if (typeof window === 'undefined') return;
    if (modelViewerLoaded || customElements.get('model-viewer')) {
        modelViewerLoaded = true;
        return;
    }
    const script = document.createElement('script');
    script.type = 'module';
    script.src = 'https://unpkg.com/@google/model-viewer@3.5.0/dist/model-viewer.min.js';
    document.head.appendChild(script);
    modelViewerLoaded = true;
}

/** Renderiza o elemento <model-viewer> para bosses 3D, girado pelo orientacao_yaw_graus de cada boss para ficar de frente. */
export function renderBoss3D(boss, { height = 280, autoRotate = true, cls = '' } = {}) {
    ensureModelViewer();
    const modelSrc = boss.modelo.startsWith('/') ? boss.modelo : `/bosses/${boss.modelo}`;
    const posterAttr = boss.imagem_fonte ? `poster="/bosses/${boss.imagem_fonte}"` : '';
    const yaw = boss.orientacao_yaw_graus ?? 0;
    return `<model-viewer
        src="${modelSrc}"
        ${posterAttr}
        alt="${escSvg(boss.nome)} em 3D"
        orientation="0deg 0deg ${yaw}deg"
        camera-controls
        ${autoRotate ? 'auto-rotate' : ''}
        auto-rotate-delay="0"
        rotation-per-second="20deg"
        shadow-intensity="1"
        exposure="1.1"
        interaction-prompt="none"
        loading="lazy"
        class="${cls || 'arena-model-viewer'}"
        style="--poster-color: transparent; height: ${height}px;">
    </model-viewer>`;
}

/** Card de imagem para bosses sem modelo 3D: a cena recortada da ilustração. */
export function renderBoss2D(boss, { cls = '' } = {}) {
    return `<figure class="boss-scene ${cls}" style="--boss:${boss.cor}">
        <img src="${boss.cena}" alt="${escSvg(boss.nome)}" loading="lazy" decoding="async" draggable="false">
        <figcaption><b>${escSvg(boss.nome)}</b><small>${escSvg(boss.ato)}</small></figcaption>
    </figure>`;
}
