{{-- Controle flutuante de leitura: tamanho da letra e espaçamento entre parágrafos (salvo no navegador). --}}
@php
    $chaveLeitura = $chave ?? 'concursos.leitura';
    $classeBtn = $classe ?? '';
@endphp

@once
    <style>
        .leitura-wrap { position: relative; display: inline-flex; }
        .leitura-wrap [data-leitura-abrir][aria-expanded="true"] { background: var(--accent-soft); color: var(--accent); border-color: color-mix(in srgb, var(--accent) 45%, var(--line)); }
        .leitura-pop { position: absolute; right: 0; top: calc(100% + 6px); z-index: 60; width: min(268px, calc(100vw - 24px)); background: var(--card); color: var(--ink); border: 1px solid var(--line); border-radius: 12px; box-shadow: 0 10px 28px rgba(0,0,0,.18); padding: 12px; display: grid; gap: 10px; font-family: Inter, system-ui, sans-serif; font-size: 13px; text-align: left; }
        .leitura-pop[hidden] { display: none; }
        .leitura-pop.esquerda { left: 0; right: auto; }
        .leitura-grupo { display: grid; gap: 5px; }
        .leitura-grupo > span { font-size: 12px; font-weight: 600; color: var(--muted); }
        .leitura-ctrl { display: grid; grid-template-columns: 40px 1fr 40px; align-items: center; gap: 6px; }
        .leitura-ctrl button { border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 8px; height: 34px; font: 700 14px/1 Inter, system-ui, sans-serif; cursor: pointer; transition: border-color .15s, background-color .15s; }
        .leitura-ctrl button:hover:not(:disabled) { border-color: var(--accent); color: var(--accent); }
        .leitura-ctrl button:disabled { opacity: .35; cursor: not-allowed; }
        .leitura-ctrl output { text-align: center; font-weight: 700; font-variant-numeric: tabular-nums; color: var(--ink); }
        .leitura-reset { border: 0; background: transparent; color: var(--muted); font: 600 12.5px/1.2 Inter, system-ui, sans-serif; padding: 6px 8px; border-radius: 8px; cursor: pointer; justify-self: center; }
        .leitura-reset:hover:not(:disabled) { background: var(--bg); color: var(--ink); }
        .leitura-reset:disabled { opacity: .4; cursor: default; }
        @media print { .leitura-wrap { display: none !important; } }
    </style>
@endonce

<div class="leitura-wrap" data-leitura-ctrl="{{ $chaveLeitura }}">
    <button type="button" class="btn mini {{ $classeBtn }}" data-leitura-abrir aria-haspopup="dialog" aria-expanded="false" title="Tamanho da letra e espaçamento entre parágrafos">Aa</button>
    <div class="leitura-pop" data-leitura-pop hidden role="dialog" aria-label="Ajustes de leitura">
        <div class="leitura-grupo">
            <span>Tamanho da letra</span>
            <div class="leitura-ctrl">
                <button type="button" data-leitura-acao="tam-" aria-label="Diminuir tamanho da letra" title="Diminuir letra">A−</button>
                <output data-leitura-val="tam">100%</output>
                <button type="button" data-leitura-acao="tam+" aria-label="Aumentar tamanho da letra" title="Aumentar letra">A+</button>
            </div>
        </div>
        <div class="leitura-grupo">
            <span>Espaço entre parágrafos</span>
            <div class="leitura-ctrl">
                <button type="button" data-leitura-acao="esp-" aria-label="Diminuir espaçamento entre parágrafos" title="Diminuir espaçamento">−</button>
                <output data-leitura-val="esp">100%</output>
                <button type="button" data-leitura-acao="esp+" aria-label="Aumentar espaçamento entre parágrafos" title="Aumentar espaçamento">+</button>
            </div>
        </div>
        <button type="button" class="leitura-reset" data-leitura-acao="reset">Restaurar padrão</button>
    </div>
</div>

@once
    <script>
    (() => {
        const TAM = { min: 0.7, max: 1.8, passo: 0.1 };
        const ESP = { min: 0.25, max: 3.0, passo: 0.25 };
        const arred = v => Math.round(v * 100) / 100;
        const limitar = (v, { min, max }) => arred(Math.min(max, Math.max(min, v)));

        document.querySelectorAll('[data-leitura-ctrl]').forEach(wrap => {
            if (wrap.dataset.leituraPronto) return;
            wrap.dataset.leituraPronto = '1';

            const chave = wrap.dataset.leituraCtrl || 'concursos.leitura';
            const btn = wrap.querySelector('[data-leitura-abrir]');
            const pop = wrap.querySelector('[data-leitura-pop]');
            const outTam = wrap.querySelector('[data-leitura-val="tam"]');
            const outEsp = wrap.querySelector('[data-leitura-val="esp"]');
            const bTamMenos = wrap.querySelector('[data-leitura-acao="tam-"]');
            const bTamMais = wrap.querySelector('[data-leitura-acao="tam+"]');
            const bEspMenos = wrap.querySelector('[data-leitura-acao="esp-"]');
            const bEspMais = wrap.querySelector('[data-leitura-acao="esp+"]');
            const bReset = wrap.querySelector('[data-leitura-acao="reset"]');

            const ler = () => {
                try {
                    const p = JSON.parse(localStorage.getItem(chave) || '{}');
                    return {
                        tam: typeof p.tam === 'number' ? limitar(p.tam, TAM) : 1,
                        esp: typeof p.esp === 'number' ? limitar(p.esp, ESP) : 1,
                    };
                } catch (e) {
                    return { tam: 1, esp: 1 };
                }
            };

            let estado = ler();

            const aplicar = (salvar = false) => {
                document.documentElement.style.setProperty('--leitura-tam', String(estado.tam));
                document.documentElement.style.setProperty('--leitura-esp', String(estado.esp));
                outTam.textContent = `${Math.round(estado.tam * 100)}%`;
                outEsp.textContent = `${Math.round(estado.esp * 100)}%`;
                bTamMenos.disabled = estado.tam <= TAM.min;
                bTamMais.disabled = estado.tam >= TAM.max;
                bEspMenos.disabled = estado.esp <= ESP.min;
                bEspMais.disabled = estado.esp >= ESP.max;
                bReset.disabled = estado.tam === 1 && estado.esp === 1;
                if (salvar) {
                    try {
                        if (estado.tam === 1 && estado.esp === 1) localStorage.removeItem(chave);
                        else localStorage.setItem(chave, JSON.stringify(estado));
                    } catch (e) {}
                    window.dispatchEvent(new Event('resize'));
                }
            };

            const fechar = () => {
                if (pop.hidden) return;
                pop.hidden = true;
                btn.setAttribute('aria-expanded', 'false');
            };

            const abrir = () => {
                pop.classList.remove('esquerda');
                pop.hidden = false;
                btn.setAttribute('aria-expanded', 'true');
                if (pop.getBoundingClientRect().left < 8) pop.classList.add('esquerda');
            };

            btn.addEventListener('click', e => {
                e.stopPropagation();
                pop.hidden ? abrir() : fechar();
            });

            pop.addEventListener('click', e => {
                const acao = e.target.closest('[data-leitura-acao]')?.dataset.leituraAcao;
                if (!acao) return;
                if (acao === 'tam-') estado.tam = limitar(estado.tam - TAM.passo, TAM);
                else if (acao === 'tam+') estado.tam = limitar(estado.tam + TAM.passo, TAM);
                else if (acao === 'esp-') estado.esp = limitar(estado.esp - ESP.passo, ESP);
                else if (acao === 'esp+') estado.esp = limitar(estado.esp + ESP.passo, ESP);
                else if (acao === 'reset') estado = { tam: 1, esp: 1 };
                aplicar(true);
            });

            document.addEventListener('click', e => {
                if (!wrap.contains(e.target)) fechar();
            });

            document.addEventListener('keydown', e => {
                if (e.key === 'Escape' && !pop.hidden) {
                    fechar();
                    btn.focus();
                }
            });

            aplicar(false);
        });
    })();
    </script>
@endonce
