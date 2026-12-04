// Ponte para a tela de refazer questões (script inline): o modal de nota de nota-ponto.js (texto,
// caneta e nota falada) fica em window.notaQuestao. O trecho marcado e a gravação na questão ficam no
// script da página (refazer.blade.php); aqui só o modal.
// Também a nota falada da página "Meus comentários": o mesmo gravador (áudio enviado e transcrito pelo
// Gemini) e a mesma lista de áudios, guardada em q.meu_audios ({ id, dur, txt }).
import { abrirNota, dicaDaNota, montarGravador, pintarAudios } from './nota-ponto.js';

window.notaQuestao = { abrir: abrirNota, dica: dicaDaNota };

const pagina = document.querySelector('[data-meu-pagina]');
const lugar = pagina?.querySelector('[data-meu-falar]');
if (pagina && lugar) {
    const caixa = pagina.querySelector('[data-meu-audios]');
    const status = pagina.querySelector('[data-meu-status]');
    const corpo = pagina.querySelector('[data-meu-corpo]');
    const token = document.querySelector('input[name=_token]')?.value;
    let gravador = null, elementos = [lugar];

    async function salvar(q) {
        status.textContent = 'Salvando…';
        try {
            const resp = await fetch(q.meu_audios_url, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body: JSON.stringify({ audios: q.meu_audios }),
            });
            if (!resp.ok) throw new Error(resp.status);
            status.textContent = 'Salvo';
            status.classList.remove('erro');
        } catch (err) {
            status.textContent = 'Áudio não salvo';
            status.classList.add('erro');
        }
    }

    /** "Pôr no texto": a transcrição vira um parágrafo no fim da página (o texto salva sozinho). */
    function porNoTexto(txt) {
        const p = document.createElement('p');
        p.textContent = txt;
        corpo.append(p);
        corpo.dispatchEvent(new Event('input', { bubbles: true }));
        p.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    // Cada questão tem o seu gravador: um áudio ainda subindo vai para a questão em que foi gravado.
    function carregar(q) {
        if (!Array.isArray(q.meu_audios)) q.meu_audios = [];
        const nota = { audios: q.meu_audios };
        const repintar = () => { pintarAudios(caixa, nota, porNoTexto, status, () => { repintar(); salvar(q); }); };
        gravador?.terminar();
        gravador = montarGravador({ status, nota, aoMudar: () => { if (window.questaoAtual === q) repintar(); salvar(q); } });
        if (!gravador.disponivel) gravador.botao.title = 'Gravação indisponível aqui (precisa do endereço https e do microfone liberado)';
        gravador.botao.title += ' · a transcrição aparece acima da folha';
        const novos = gravador.elementos;
        elementos[0].replaceWith(...novos);
        elementos.slice(1).forEach(e => e.remove());
        elementos = novos;
        repintar();
    }

    window.addEventListener('questao:mostrada', e => carregar(e.detail));
    if (window.questaoAtual) carregar(window.questaoAtual);
    pagina.addEventListener('close', () => gravador?.terminar());
}
