import { describe, expect, it } from 'vitest';
import { BOSSES, bossSvg, renderBoss2D, renderBoss3D } from '../../../resources/js/estudos/bosses.js';
import { BOSS_FALAS, bossFala, bossHumor } from '../../../resources/js/estudos/boss-falas.js';
import { BOSS_HP, bossMaxHp, jornadaState, normalizeJornada, objectiveProgressMs } from '../../../resources/js/estudos/jornada.js';
import { addDays } from '../../../resources/js/estudos/metrics.js';

const H = 3_600_000;

/** Daily falso: { 'YYYY-MM-DD': horas } ou { dia: { totalMs, byType, bySubject } }. */
function dailyOf(days) {
    const map = new Map();
    for (const [day, value] of Object.entries(days)) {
        const stats = typeof value === 'number' ? { totalMs: value * H } : value;
        map.set(day, { day, totalMs: 0, byType: {}, bySubject: {}, ...stats });
    }
    return map;
}

const jornada = (extra = {}) => ({ inicio: '2026-11-01', objetivo: 'total', minutos: 300, ...extra });

describe('jornadaState', () => {
    it('sem jornada configurada não há estado', () => {
        expect(jornadaState(dailyOf({}), null, '2026-11-04')).toBeNull();
        expect(normalizeJornada({ objetivo: 'total' })).toBeNull();
    });

    it('cada dia com 5h é um golpe; dias abaixo da meta não contam', () => {
        const state = jornadaState(dailyOf({ '2026-11-01': 5, '2026-11-02': 4.9, '2026-11-03': 6 }), jornada(), '2026-11-04');
        expect(state.totalHits).toBe(2);
        expect(state.current).toMatchObject({ index: 0, maxHp: BOSS_HP[0], hp: BOSS_HP[0] - 2, hits: ['2026-11-01', '2026-11-03'] });
        expect(state.today).toMatchObject({ met: false, progressMs: 0, goalMs: 5 * H });
    });

    it('dias antes do início não contam', () => {
        const state = jornadaState(dailyOf({ '2026-10-31': 8, '2026-11-01': 5 }), jornada(), '2026-11-01');
        expect(state.totalHits).toBe(1);
        expect(state.today.met).toBe(true);
    });

    it('derruba o boss quando a vida zera e passa para o próximo', () => {
        const days = {};
        for (let i = 0; i < 4; i++) days[addDays('2026-11-01', i)] = 5;
        const state = jornadaState(dailyOf(days), jornada(), '2026-11-04');
        expect(state.defeated).toEqual([{ index: 0, cycle: 0, day: '2026-11-03', hits: ['2026-11-01', '2026-11-02', '2026-11-03'] }]);
        expect(state.current).toMatchObject({ index: 1, hp: BOSS_HP[1] - 1, since: '2026-11-04' });
    });

    it('depois do último boss começa um ciclo mais forte', () => {
        const total = BOSS_HP.reduce((a, b) => a + b, 0);
        const days = {};
        for (let i = 0; i < total + 1; i++) days[addDays('2026-01-01', i)] = 6;
        const state = jornadaState(dailyOf(days), jornada({ inicio: '2026-01-01' }), addDays('2026-01-01', total));
        expect(state.defeated).toHaveLength(BOSS_HP.length);
        expect(state.current).toMatchObject({ index: 0, cycle: 1, maxHp: bossMaxHp(0, 1) });
        expect(bossMaxHp(0, 1)).toBeGreaterThan(BOSS_HP[0]);
    });

    it('combo: dia perdido quebra, hoje ainda em andamento não', () => {
        const daily = dailyOf({ '2026-11-01': 5, '2026-11-02': 1, '2026-11-03': 5, '2026-11-04': 5, '2026-11-05': 2 });
        const state = jornadaState(daily, jornada(), '2026-11-05');
        expect(state.combo).toBe(2);
        expect(state.bestCombo).toBe(2);
        expect(state.today.pct).toBeCloseTo(40);
    });

    it('objetivo por tipo de estudo ou por matéria', () => {
        const stats = { totalMs: 6 * H, byType: { questoes: 2 * H }, bySubject: { abc: 1 * H } };
        expect(objectiveProgressMs(stats, 'total')).toBe(6 * H);
        expect(objectiveProgressMs(stats, 'tipo:questoes')).toBe(2 * H);
        expect(objectiveProgressMs(stats, 'materia:abc')).toBe(1 * H);
        expect(objectiveProgressMs(stats, 'materia:xyz')).toBe(0);

        const state = jornadaState(dailyOf({ '2026-11-01': stats }), jornada({ objetivo: 'tipo:questoes', minutos: 120 }), '2026-11-01');
        expect(state.totalHits).toBe(1);
    });

    it('permite escolher o boss manualmente (boss_index)', () => {
        const base = jornada();
        const auto = jornadaState(dailyOf({ '2026-11-01': 5 }), base, '2026-11-02');
        expect(auto.current.index).toBe(0);
        expect(auto.current.isManual).toBe(false);

        // Escolhe o boss 6 (Cavaleiro Negro, índice 5) manualmente
        const manual = jornadaState(dailyOf({ '2026-11-01': 5 }), { ...base, boss_index: 5 }, '2026-11-02');
        expect(manual.current.index).toBe(5);
        expect(manual.current.isManual).toBe(true);
        expect(manual.current.progressIndex).toBe(0);
        expect(manual.current.maxHp).toBe(BOSS_HP[5]);
        expect(manual.current.hp).toBe(BOSS_HP[5]);
    });
});

describe('bosses', () => {
    it('cada boss tem retrato, cena e falas próprias', () => {
        expect(BOSSES).toHaveLength(BOSS_HP.length);
        for (const boss of BOSSES) {
            const num = String(boss.numero).padStart(2, '0');
            expect(boss.retrato).toBe(`/bosses/miniaturas/boss-${num}-q.webp`);
            expect(boss.cena).toBe(`/bosses/miniaturas/boss-${num}.webp`);
            expect(boss.lore).not.toBe('');
            for (const estado of ['provoca', 'ferido', 'quase', 'derrota']) {
                expect(BOSS_FALAS[boss.numero][estado].length).toBeGreaterThan(0);
            }
        }
    });

    it('o retrato mostra vida, nocaute e boss ainda à frente', () => {
        expect(bossSvg(0)).toContain('/bosses/miniaturas/boss-01-q.webp');
        expect(bossSvg(2, { hp: 1, maxHp: 4 })).toContain('--hp:25%');
        expect(bossSvg(2)).not.toContain('bp-ring');
        expect(bossSvg(3, { defeated: true })).toContain('bp-ko');
        expect(bossSvg(4, { locked: true })).toContain('ainda à frente');
    });

    it('as falas seguem a vida do boss e evitam repetir a anterior', () => {
        expect(bossHumor(4, 4)).toBe('provoca');
        expect(bossHumor(2, 4)).toBe('ferido');
        expect(bossHumor(1, 4)).toBe('quase');
        expect(bossHumor(0, 4)).toBe('derrota');
        const [primeira] = BOSS_FALAS[1].provoca;
        for (let i = 0; i < 20; i++) expect(bossFala(1, 'provoca', primeira)).not.toBe(primeira);
        expect(BOSS_FALAS[1].provoca).toContain(bossFala(1, 'provoca'));
    });

    it('progressão possui 31 bosses; os prontos (01, 06, 07, 22) em 3D e o resto em 2D', () => {
        expect(BOSSES).toHaveLength(31);
        expect(BOSS_HP).toHaveLength(31);

        const prontoIndices = BOSSES.map((b, i) => (b.status_3d === 'pronto' ? i : -1)).filter((i) => i >= 0);
        expect(prontoIndices).toEqual(expect.arrayContaining([0, 5, 6, 21])); // bosses 1, 6, 7 e 22 (base 0)
        for (const idx of prontoIndices) {
            const b = BOSSES[idx];
            expect(b.is3D).toBe(true);
            expect(b.modelo).toMatch(/boss-\d+\.glb$/);
            expect(Number.isFinite(b.orientacao_yaw_graus)).toBe(true);

            const html3d = renderBoss3D(b);
            expect(html3d).toContain('<model-viewer');
            expect(html3d).toContain(`orientation="0deg 0deg ${b.orientacao_yaw_graus}deg"`);
            expect(html3d).toContain('loading="lazy"');
            expect(html3d).toContain('camera-controls');
        }
        expect(BOSSES[0].orientacao_yaw_graus).toBe(345); // cada boss tem o seu ângulo de frente

        const pendentes = BOSSES.filter((_, i) => !prontoIndices.includes(i));
        expect(pendentes).toHaveLength(31 - prontoIndices.length);
        for (const b of BOSSES) {
            const html = renderBoss2D(b);
            expect(html).toContain(b.cena);
            expect(html).not.toContain('<model-viewer');
            expect(html).toContain(b.nome);
        }
    });
});
