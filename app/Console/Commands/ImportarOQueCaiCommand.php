<?php

namespace App\Console\Commands;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use Illuminate\Console\Command;

/**
 * Grava a aba "O que realmente cai" dos capítulos a partir de um JSON de análise de questões:
 *   php artisan concursos:importar-o-que-cai storage/concursos/o-que-cai/aud/aula07-estrategia.json
 *
 * Formato: {material, fonte, fonte_titulo, partes: [{capitulo (título exato), titulo, norma, total,
 * em_uma_frase, questoes[], fora_do_assunto, temas: [{titulo, qtd, regra, macete, como_cai[], exemplos[], questoes[],
 * resolvido: {chave, rotulo, enunciado, passos[], resposta}}], pegadinhas: [{errado, certo, fonte}],
 * bancas: [{banca, estilo}], desatualizadas[]}]}.
 * Cada exemplo é texto ou {rotulo, chaves: [chave da questão no material]}: com chave o chip abre a questão.
 * questoes[] (chaves) vira o botão "Fazer as N questões" do tema / do caderno; resolvido é o exemplo passo a passo.
 * Reimportar a mesma fonte troca só as partes dela; partes de outras fontes no capítulo ficam.
 */
class ImportarOQueCaiCommand extends Command
{
    protected $signature = 'concursos:importar-o-que-cai {arquivo : JSON com a análise}
        {--limpar : apaga a aba dos capítulos citados antes de gravar (todas as fontes)}';

    protected $description = 'Grava a aba "O que realmente cai" (incidência e pegadinhas) nos capítulos do resumo.';

    public function handle(): int
    {
        $arquivo = (string) $this->argument('arquivo');
        if (! is_file($arquivo)) {
            $arquivo = base_path($arquivo);
        }
        $dados = is_file($arquivo) ? json_decode((string) file_get_contents($arquivo), true) : null;
        if (! is_array($dados) || empty($dados['partes']) || empty($dados['material']) || empty($dados['fonte'])) {
            $this->error('JSON inválido ou sem material/fonte/partes: '.$this->argument('arquivo'));

            return self::FAILURE;
        }
        $material = Material::where('slug', $dados['material'])->first();
        if (! $material) {
            $this->error("Material não encontrado: {$dados['material']}");

            return self::FAILURE;
        }

        $porCapitulo = [];
        foreach ($dados['partes'] as $parte) {
            $cap = MaterialCapitulo::where('material_id', $material->id)->where('titulo', $parte['capitulo'] ?? '')->first();
            if (! $cap) {
                $this->error("Capítulo não encontrado em {$material->slug}: ".($parte['capitulo'] ?? '(sem título)'));

                return self::FAILURE;
            }
            unset($parte['capitulo']);
            $parte['fonte'] = $dados['fonte'];
            $parte['fonte_titulo'] = $dados['fonte_titulo'] ?? $dados['fonte'];
            $porCapitulo[$cap->id]['cap'] = $cap;
            $porCapitulo[$cap->id]['partes'][] = $parte;
        }

        foreach ($porCapitulo as ['cap' => $cap, 'partes' => $novas]) {
            $atuais = $this->option('limpar') ? [] : ($cap->o_que_cai['partes'] ?? []);
            $atuais = array_values(array_filter($atuais, fn ($p) => ($p['fonte'] ?? null) !== $dados['fonte']));
            $cap->o_que_cai = ['partes' => array_merge($atuais, $novas), 'atualizado_em' => now()->toDateString()];
            $cap->save();
            $qtd = array_sum(array_map(fn ($p) => (int) ($p['total'] ?? 0), $novas));
            $this->info("{$cap->titulo}: ".count($novas)." parte(s), {$qtd} questões.");
            $this->conferirChaves($material, $novas);
        }

        return self::SUCCESS;
    }

    /** Avisa chaves citadas (chips, tema.questoes, resolvido, parte.questoes) que não existem no material. */
    private function conferirChaves(Material $material, array $partes): void
    {
        $temas = collect($partes)->flatMap(fn ($p) => $p['temas'] ?? []);
        $chaves = $temas->flatMap(fn ($t) => collect($t['exemplos'] ?? [])->filter(fn ($e) => is_array($e))->flatMap(fn ($e) => $e['chaves'] ?? []))
            ->merge($temas->flatMap(fn ($t) => $t['questoes'] ?? []))
            ->merge($temas->map(fn ($t) => $t['resolvido']['chave'] ?? null))
            ->merge(collect($partes)->flatMap(fn ($p) => $p['questoes'] ?? []))
            ->filter(fn ($c) => is_string($c) && $c !== '')->unique();
        $achadas = MaterialQuestao::where('material_id', $material->id)->whereIn('chave', $chaves)->pluck('chave');
        $faltam = $chaves->diff($achadas)->values();
        if ($faltam->isNotEmpty()) {
            $this->warn('  ! '.$faltam->count().' chave(s) sem questão no material (botão/chip some): '.$faltam->take(15)->implode(', '));
        }
        foreach ($temas as $t) {
            if (! empty($t['resolvido']) && empty($t['resolvido']['passos'])) {
                $this->warn("  ! exemplo resolvido sem passos: {$t['titulo']}");
            }
        }
    }
}
