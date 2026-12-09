<?php

namespace App\Console\Commands;

use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialLacuna;
use App\Services\Concursos\Livro\RevisaoResumo;
use Illuminate\Console\Command;

/**
 * Pedidos "Faltou no resumo" (botão na tela da questão), agrupados pelo capítulo de teoria onde
 * devem entrar. Sem opções: lista os pendentes com enunciado, gabarito, nota do aluno e o
 * comentário (que já traz o fundamento). Depois de escrever a seção no resumo:
 *   php artisan concursos:lacunas --resolver=12,13 --onde="cap. 68 · Consórcio (art. 15)"
 *
 * Revisão do resumo pelo fim da bateria (skill revisar-resumo, ver RevisaoResumo):
 *   --ids=12,13 --json   só esses pedidos (tipo faltou ou verificar)
 *   --ler=68             o capítulo de teoria em texto, para ver o que já está lá
 *   --aplicar=arq.json   grava no resumo a resposta do agente e resolve os pedidos
 */
class LacunasCommand extends Command
{
    protected $signature = 'concursos:lacunas
        {--material= : só deste material}
        {--ids= : só estes pedidos, separados por vírgula}
        {--ler= : mostra o capítulo (id) em texto}
        {--aplicar= : arquivo JSON com a resposta do agente (skill revisar-resumo)}
        {--json : saída em JSON (para lote)}
        {--resolver= : ids dos pedidos já escritos no resumo, separados por vírgula}
        {--onde= : onde entraram (vai junto com --resolver)}';

    protected $description = 'Lista (ou marca como resolvidos) os pedidos "Faltou no resumo"';

    public function handle(RevisaoResumo $revisao): int
    {
        if ($capId = $this->option('ler')) {
            $cap = MaterialCapitulo::find((int) $capId);
            if (! $cap) {
                $this->error("Capítulo {$capId} não existe.");

                return self::FAILURE;
            }
            $this->line($revisao->ler($cap));

            return self::SUCCESS;
        }
        if ($arq = $this->option('aplicar')) {
            $resposta = is_file($arq) ? json_decode((string) file_get_contents($arq), true) : null;
            if (! is_array($resposta)) {
                $this->error("Não consegui ler o JSON de {$arq}.");

                return self::FAILURE;
            }
            $linhas = $revisao->aplicar($resposta);
            foreach ($linhas as $l) {
                str_contains($l, 'RECUSADO') ? $this->warn($l) : $this->info($l);
            }

            return collect($linhas)->contains(fn ($l) => str_contains($l, 'RECUSADO')) ? self::FAILURE : self::SUCCESS;
        }
        if ($ids = $this->option('resolver')) {
            $n = MaterialLacuna::whereIn('id', array_map('intval', explode(',', $ids)))->whereNull('resolvida_em')
                ->update(['resolvida_em' => now(), 'resolucao' => $this->option('onde')]);
            $this->info("$n pedido(s) marcados como resolvidos.");

            return self::SUCCESS;
        }

        $pedidos = MaterialLacuna::with(['questao.ultimaTentativa', 'capitulo'])->whereNull('resolvida_em')
            ->when($this->option('material'), fn ($q, $m) => $q->where('material_id', $m))
            ->when($this->option('ids'), fn ($q, $ids) => $q->whereIn('id', array_map('intval', explode(',', $ids))))
            ->orderBy('capitulo_id')->orderBy('id')->get();

        $grupos = $pedidos->groupBy('capitulo_id')->map(fn ($ps) => [
            'capitulo_id' => $ps->first()->capitulo_id,
            'capitulo' => $ps->first()->capitulo?->titulo,
            'pedidos' => $ps->map(fn ($l) => [
                'id' => $l->id,
                'tipo' => $l->tipo, // faltou = marcada "📌 Faltou no resumo"; verificar = errada na bateria
                'questao_id' => $l->questao_id,
                'tec' => $l->questao->id_externo,
                'origem' => $l->questao->origem,
                'assunto' => $l->questao->assunto,
                'nota' => $l->nota,
                'enunciado' => $l->questao->enunciado,
                'alternativas' => $l->questao->alternativas,
                'gabarito' => $l->questao->gabarito,
                'minha_resposta' => $l->questao->ultimaTentativa?->resposta,
                'acertei_a_ultima' => $l->questao->ultimaTentativa?->acertou,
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
                $this->line("  #{$p['id']} [{$p['tipo']}] · TEC {$p['tec']} · {$p['assunto']}" . ($p['nota'] ? " — nota: {$p['nota']}" : ''));
            }
        }

        return self::SUCCESS;
    }
}
