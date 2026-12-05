<?php

namespace App\Console\Commands;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Services\Concursos\OndeErroCartoes;
use App\Services\Concursos\OndeErroGemini;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class OndeErroCommand extends Command
{
    protected $signature = 'concursos:onde-erro
        {--material= : ID ou slug do material}
        {--capitulo= : ID do capítulo}
        {--questao= : ID da questão}
        {--ids= : IDs de questões separados por vírgula (usado pelo segundo plano ao errar)}
        {--refazer : Processa também questões que já tiveram cards gerados}
        {--dry-run : Lista as questões e o que seria enviado, sem chamar o Gemini}
        {--limite= : Máximo de questões a processar}
        {--pausa=4 : Pausa em segundos entre chamadas ao Gemini}';

    protected $description = 'Gera flashcards do "Onde erro" a partir das questões erradas.';

    public function handle(OndeErroCartoes $cartoes): int
    {
        $refazer = (bool) $this->option('refazer');
        $dryRun = (bool) $this->option('dry-run');
        $limiteOpt = $this->option('limite');
        $limite = ($limiteOpt !== null && $limiteOpt !== '') ? max(0, (int) $limiteOpt) : null;
        $pausa = max(0, (int) $this->option('pausa'));

        $questoes = $this->selecionarQuestoes($cartoes, $refazer);
        if ($questoes === null) {
            return self::FAILURE;
        }

        if ($limite !== null) {
            $questoes = $questoes->take($limite)->values();
        }

        if ($questoes->isEmpty()) {
            $this->info('Nenhuma questão encontrada para processar.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->exibirDryRun($questoes, $cartoes);

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($questoes->count());
        $bar->start();

        $criados = 0;
        $processadas = 0;
        $falhas = 0;

        foreach ($questoes as $i => $q) {
            if ($i > 0 && $pausa > 0) {
                sleep($pausa);
            }

            $n = $cartoes->gerarParaQuestao($q, $refazer);
            if ($cartoes->ultimaChamadaFalhou()) {
                $falhas++;
            } else {
                $processadas++;
                $criados += $n;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Resumo: {$criados} card(s) criado(s) | {$processadas} questão(ões) | {$falhas} falha(s).");

        return self::SUCCESS;
    }

    /**
     * @return ?Collection<int, MaterialQuestao>
     */
    private function selecionarQuestoes(OndeErroCartoes $cartoes, bool $refazer): ?Collection
    {
        $questaoOpt = $this->option('questao');
        $capituloOpt = $this->option('capitulo');
        $materialOpt = $this->option('material');
        $idsOpt = (string) $this->option('ids');

        if ($idsOpt !== '') {
            $ids = array_values(array_filter(array_map('intval', explode(',', $idsOpt))));

            return MaterialQuestao::query()
                ->with(['ultimaTentativa', 'capitulo'])
                ->withExists(['tentativas as teve_erro_app' => fn ($t) => $t->where('acertou', false)])
                ->whereKey($ids)
                ->whereNotNull('capitulo_id')
                ->when(!$refazer, fn ($q) => $q->whereNull('cards_gerados_em'))
                ->orderBy('id')
                ->get()
                ->filter(fn (MaterialQuestao $q) => $cartoes->jaTeveErro($q))
                ->values();
        }

        if ($questaoOpt !== null && $questaoOpt !== '') {
            $q = MaterialQuestao::query()
                ->with(['ultimaTentativa', 'capitulo'])
                ->withExists(['tentativas as teve_erro_app' => fn ($t) => $t->where('acertou', false)])
                ->find((int) $questaoOpt);

            if (!$q) {
                $this->error("Questão #{$questaoOpt} não encontrada.");

                return null;
            }

            if (!$q->capitulo_id) {
                $this->error("Questão #{$q->id} não está vinculada a um capítulo.");

                return null;
            }

            if (!$cartoes->jaTeveErro($q)) {
                return collect();
            }

            if (!$refazer && $q->cards_gerados_em !== null) {
                return collect();
            }

            return collect([$q]);
        }

        if ($capituloOpt !== null && $capituloOpt !== '') {
            $cap = MaterialCapitulo::find((int) $capituloOpt);
            if (!$cap) {
                $this->error("Capítulo #{$capituloOpt} não encontrado.");

                return null;
            }

            return $refazer
                ? $cartoes->questoesQueEntram($cap->id)
                : $cartoes->pendentes($cap->id);
        }

        if ($materialOpt !== null && $materialOpt !== '') {
            $material = ctype_digit((string) $materialOpt)
                ? Material::find((int) $materialOpt)
                : Material::where('slug', (string) $materialOpt)->first();

            if (!$material) {
                $this->error("Material '{$materialOpt}' não encontrado.");

                return null;
            }

            $capIds = $material->capitulos()->pluck('id');
        } else {
            $capIds = MaterialCapitulo::query()
                ->whereHas('questoes')
                ->orderBy('material_id')
                ->orderBy('ordem')
                ->orderBy('id')
                ->pluck('id');
        }

        $todas = collect();
        foreach ($capIds as $capId) {
            $lista = $refazer
                ? $cartoes->questoesQueEntram((int) $capId)
                : $cartoes->pendentes((int) $capId);
            $todas = $todas->merge($lista);
        }

        return $todas->values();
    }

    /**
     * @param  Collection<int, MaterialQuestao>  $questoes
     */
    private function exibirDryRun(Collection $questoes, OndeErroCartoes $cartoes): void
    {
        $rows = [];
        foreach ($questoes as $q) {
            $existentes = $q->capitulo_id
                ? $cartoes->cardsExistentesDeOutrasQuestoes((int) $q->capitulo_id, (int) $q->id)
                : [];
            $marcou = OndeErroGemini::marcouErrado($q) ?? '-';
            $enunciado = trim((string) preg_replace('/\s+/u', ' ', (string) $q->enunciado));
            if (mb_strlen($enunciado) > 80) {
                $enunciado = mb_substr($enunciado, 0, 77) . '...';
            }

            $rows[] = [
                $q->id,
                $q->capitulo_id ?? '-',
                $q->tipo,
                $q->estado(),
                $marcou,
                count($existentes),
                $q->cards_gerados_em ? $q->cards_gerados_em->format('Y-m-d H:i') : 'pendente',
                $enunciado,
            ];
        }

        $this->table(
            ['ID', 'Cap', 'Tipo', 'Estado', 'Marcou', 'Existentes', 'Status', 'Enunciado'],
            $rows
        );

        $this->info("Dry-run: {$questoes->count()} questão(ões) seriam enviadas ao Gemini (nenhuma chamada realizada).");
    }
}
