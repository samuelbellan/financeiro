<?php

namespace App\Services\Concursos;

use App\Models\Concursos\MaterialQuestao;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Adianta o que o Gemini faz depois da resposta (grifos + porquê + corrigida, e o comentário quando
 * o caderno não trouxe o de professor) enquanto o aluno ainda lê a questão. Nada é devolvido ao
 * navegador: só fica salvo na questão, para aparecer na hora em que ele responder.
 *
 * Travas (cache): uma por questão e tarefa, para a tela que pede depois da resposta esperar a geração
 * em andamento em vez de chamar o Gemini de novo; e no máximo VAGAS preparos ao mesmo tempo, porque
 * cada um prende um processo do servidor (artisan serve, 4 processos) por 10 a 40 s.
 */
class PreparoQuestao
{
    public const VAGAS = 2;

    /** Mais que o maior tempo do Gemini (50 s no comentário), para a trava não vencer no meio. */
    private const DURACAO = 120;

    /** Quanto a tela de depois da resposta espera um preparo em andamento. */
    private const ESPERA = 60;

    public function __construct(private TrechosErrados $trechos, private ComentarioGemini $comentario)
    {
    }

    public static function faltaTrechos(MaterialQuestao $q): bool
    {
        return ($q->trechos_errados === null || TrechosErrados::semCorrigida($q->trechos_errados))
            && TrechosErrados::textosErrados($q) !== [];
    }

    public static function faltaComentario(MaterialQuestao $q): bool
    {
        return $q->comentario_html === null && ComentarioGemini::semComentarioReal($q->comentario);
    }

    /** @return 'pronta'|'ocupado'|'preparada' */
    public function preparar(MaterialQuestao $q): string
    {
        $tarefas = array_filter([
            'trechos' => self::faltaTrechos($q) ? fn () => $this->trechos->para($q) : null,
            'comentario' => self::faltaComentario($q) ? fn () => $this->comentario->gerar($q) : null,
        ]);
        if (!$tarefas || !config('services.gemini.key')) {
            return 'pronta';
        }

        $vaga = null;
        for ($n = 1; $n <= self::VAGAS && !$vaga; $n++) {
            $l = Cache::lock("concursos-ia:vaga:{$n}", self::DURACAO);
            $vaga = $l->get() ? $l : null;
        }
        if (!$vaga) {
            return 'ocupado'; // a tela de depois da resposta gera, como antes
        }

        try {
            foreach ($tarefas as $nome => $fazer) {
                $trava = Cache::lock(self::chave($q, $nome), self::DURACAO);
                if (!$trava->get()) {
                    continue; // já tem alguém gerando
                }
                try {
                    $q->refresh();
                    if ($nome === 'trechos' ? self::faltaTrechos($q) : self::faltaComentario($q)) {
                        $fazer();
                    }
                } finally {
                    $trava->release();
                }
            }
        } finally {
            $vaga->release();
        }

        return 'preparada';
    }

    /**
     * Roda $fazer com a trava da tarefa: se um preparo estiver gerando, espera ele terminar e relê a
     * questão (aí $fazer só devolve o que ficou salvo). Se a espera estourar, roda assim mesmo.
     */
    public function comTrava(MaterialQuestao $q, string $tarefa, Closure $fazer): mixed
    {
        $trava = Cache::lock(self::chave($q, $tarefa), self::DURACAO);
        try {
            $trava->block(self::ESPERA);
        } catch (LockTimeoutException) {
            return $fazer();
        }
        try {
            $q->refresh();

            return $fazer();
        } finally {
            $trava->release();
        }
    }

    private static function chave(MaterialQuestao $q, string $tarefa): string
    {
        return "concursos-ia:questao:{$q->id}:{$tarefa}";
    }
}
