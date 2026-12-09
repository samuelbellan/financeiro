<?php

namespace App\Console\Commands;

use App\Models\Concursos\MaterialLacuna;
use Illuminate\Console\Command;

/**
 * Pedidos "Faltou no resumo" (botão na tela da questão), agrupados pelo capítulo de teoria onde
 * devem entrar. Sem opções: lista os pendentes com enunciado, gabarito, nota do aluno e o
 * comentário (que já traz o fundamento). Depois de escrever a seção no resumo:
 *   php artisan concursos:lacunas --resolver=12,13 --onde="cap. 68 · Consórcio (art. 15)"
 */
class LacunasCommand extends Command
{
    protected $signature = 'concursos:lacunas
        {--material= : só deste material}
        {--json : saída em JSON (para lote)}
        {--resolver= : ids dos pedidos já escritos no resumo, separados por vírgula}
        {--onde= : onde entraram (vai junto com --resolver)}';

    protected $description = 'Lista (ou marca como resolvidos) os pedidos "Faltou no resumo"';

    public function handle(): int
    {
        if ($ids = $this->option('resolver')) {
            $n = MaterialLacuna::whereIn('id', array_map('intval', explode(',', $ids)))->whereNull('resolvida_em')
                ->update(['resolvida_em' => now(), 'resolucao' => $this->option('onde')]);
            $this->info("$n pedido(s) marcados como resolvidos.");

            return self::SUCCESS;
        }

        $pedidos = MaterialLacuna::with(['questao', 'capitulo'])->whereNull('resolvida_em')
            ->when($this->option('material'), fn ($q, $m) => $q->where('material_id', $m))
            ->orderBy('capitulo_id')->orderBy('id')->get();

        $grupos = $pedidos->groupBy('capitulo_id')->map(fn ($ps) => [
            'capitulo_id' => $ps->first()->capitulo_id,
            'capitulo' => $ps->first()->capitulo?->titulo,
            'pedidos' => $ps->map(fn ($l) => [
                'id' => $l->id,
                'questao_id' => $l->questao_id,
                'tec' => $l->questao->id_externo,
                'origem' => $l->questao->origem,
                'assunto' => $l->questao->assunto,
                'nota' => $l->nota,
                'enunciado' => $l->questao->enunciado,
                'alternativas' => $l->questao->alternativas,
                'gabarito' => $l->questao->gabarito,
                'comentario' => trim(strip_tags((string) ($l->questao->comentario_html ?: $l->questao->comentario))),
            ])->values()->all(),
        ])->values();

        if ($this->option('json')) {
            $this->line(json_encode($grupos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }
        if ($grupos->isEmpty()) {
            $this->info('Nenhum pedido pendente.');

            return self::SUCCESS;
        }
        foreach ($grupos as $g) {
            $this->line("\n<options=bold>Cap. {$g['capitulo_id']} · {$g['capitulo']}</> (" . count($g['pedidos']) . ')');
            foreach ($g['pedidos'] as $p) {
                $this->line("  #{$p['id']} · TEC {$p['tec']} · {$p['assunto']}" . ($p['nota'] ? " — nota: {$p['nota']}" : ''));
            }
        }

        return self::SUCCESS;
    }
}
