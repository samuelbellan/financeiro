<?php

namespace App\Services\Concursos;

use App\Http\Controllers\Concursos\RevisaoErrosController;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\RevisaoGuiada;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Revisões guiadas a partir dos reforços da meta da Guruja (o guruja:sync já grava a meta atual, com
 * os reforços e a "instrucao" de cada um, em study_guruja_metas) e as peças que a tela usa: a matéria
 * e o caderno de cada reforço e os erros da bateria.
 */
class RevisoesGuiadas
{
    /** Cria/atualiza uma revisão por reforço da meta guardada. Devolve quantas são novas. */
    public function sincronizar(int $userId): int
    {
        if (!Schema::hasTable('study_guruja_metas')) {
            return 0;
        }
        $payload = DB::table('study_guruja_metas')->where('user_id', $userId)->value('payload');
        $meta = $payload ? json_decode($payload, true) : null;
        $novas = 0;
        foreach ($meta['reforcos'] ?? [] as $r) {
            $id = $r['target_activity_id'] ?? null;
            if (!$id || !trim(strip_tags((string) ($r['instrucao'] ?? '')))) {
                continue;
            }
            $rev = RevisaoGuiada::firstOrNew(['user_id' => $userId, 'guruja_reforco_id' => (int) $id]);
            $p = RevisaoGuiada::interpretar((string) $r['instrucao']);
            if (!$rev->exists) {
                $material = $this->materialDa($userId, (string) ($r['disciplina'] ?? ''));
                $rev->fill([
                    'material_id' => $material?->id,
                    'caderno_tec' => $material ? $this->cadernoDo($material, (string) $r['titulo'], $r['questoes_resolvidas'] ?? null, $r['acertos'] ?? null, (string) $r['instrucao']) : null,
                    'titulo' => mb_substr((string) $r['titulo'], 0, 300),
                    'disciplina' => $r['disciplina'] ?? null,
                    'feitos' => [],
                    // Já feito na Guruja quando chegou aqui: entra direto em "Concluídas".
                    'concluida_em' => !empty($r['concluido']) ? now() : null,
                ]);
                $novas += empty($r['concluido']) ? 1 : 0;
            }
            // A orientação pode mudar enquanto o reforço está aberto; os "feitos" seguem pelos índices.
            $rev->fill([
                'instrucao' => (string) $r['instrucao'],
                'passos' => $p['passos'],
                'guruja_questoes' => $r['questoes_resolvidas'] ?? null,
                'guruja_acertos' => $r['acertos'] ?? null,
                'guruja_concluido' => (bool) ($r['concluido'] ?? false),
            ])->save();
        }

        return $novas;
    }

    /**
     * Para o número no menu: revisões abertas que ainda não foram feitas na Guruja. Sincroniza com a
     * meta guardada só quando ela mudou (o guruja:sync roda de hora em hora). Nunca quebra a página.
     */
    public static function pendentes(int $userId): int
    {
        try {
            $marca = Schema::hasTable('study_guruja_metas')
                ? DB::table('study_guruja_metas')->where('user_id', $userId)->value('updated_at')
                : null;
            $chave = "revisao-guiada:sync:{$userId}";
            if ($marca && \Illuminate\Support\Facades\Cache::get($chave) !== (string) $marca) {
                app(self::class)->sincronizar($userId);
                \Illuminate\Support\Facades\Cache::put($chave, (string) $marca, now()->addDays(2));
            }

            return RevisaoGuiada::where('user_id', $userId)->whereNull('concluida_em')->where('guruja_concluido', false)->count();
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** A matéria do app com o nome da disciplina da Guruja ("Português" → "Língua Portuguesa"). */
    public function materialDa(int $userId, string $disciplina): ?Material
    {
        $norm = fn (string $s) => trim(mb_strtolower(Str::ascii(preg_replace('/\s*\(.*?\)\s*/u', ' ', $s))));
        $alvo = $norm($disciplina);
        if ($alvo === '') {
            return null;
        }
        $materiais = Material::where('user_id', $userId)->get(['id', 'titulo']);

        return $materiais->first(fn ($m) => $norm($m->titulo) === $alvo)
            ?? $materiais->first(fn ($m) => str_contains($alvo, $norm($m->titulo)) || str_contains($norm($m->titulo), $alvo))
            ?? $materiais->sortByDesc(function ($m) use ($norm, $alvo) {
                similar_text($norm($m->titulo), $alvo, $pct);

                return $pct;
            })->first(function ($m) use ($norm, $alvo) {
                similar_text($norm($m->titulo), $alvo, $pct);

                return $pct >= 60;
            });
    }

    /**
     * O caderno do TEC da bateria: mesmo número de questões e de acertos do reforço pesa mais; depois,
     * os assuntos em destaque na orientação ("seus erros foram principalmente em <strong>Pontuação</strong>")
     * entre os assuntos das questões ERRADAS do caderno; depois, o título; no empate, o mais recente.
     */
    public function cadernoDo(Material $material, string $titulo, ?int $questoes, ?int $acertos, ?string $instrucao = null): ?string
    {
        $tema = trim(preg_replace('/^\[[^\]]*\]\s*/u', '', $titulo));
        $norm = fn (?string $s) => mb_strtolower(Str::ascii((string) $s));
        preg_match_all('/<strong[^>]*>(.*?)<\/strong>/isu', (string) $instrucao, $m);
        $dicas = collect($m[1] ?? [])->map(fn ($d) => trim($norm(html_entity_decode(strip_tags($d)))))->filter(fn ($d) => mb_strlen($d) >= 4)->unique()->values();
        $porCaderno = [];
        foreach (MaterialQuestao::with('tentativas')->where('material_id', $material->id)->get() as $q) {
            foreach ($q->cadernos_tec ?? [] as $c) {
                $porCaderno[$c['id']]['data'] = $c['data'] ?? null;
                $porCaderno[$c['id']]['qs'][] = [$q, $c];
            }
        }
        $melhor = null;
        $nota = -1;
        foreach ($porCaderno as $id => $info) {
            $qs = collect($info['qs']);
            $total = $qs->count();
            $errPares = $qs->filter(fn ($p) => !empty($p[1]['errou']) || $p[0]->tentativas->contains('acertou', false));
            $erradas = $errPares->count();
            $pontos = 0;
            // Assunto em destaque na orientação entre os erros do caderno: o sinal mais forte depois do placar.
            if ($dicas->isNotEmpty() && $erradas) {
                $assErr = $errPares->map(fn ($p) => $norm($p[0]->assuntoTec()))->filter();
                $bate = $assErr->filter(fn ($a) => $dicas->contains(fn ($d) => str_contains($a, $d) || str_contains($d, $a)))->count();
                $pontos += 5 * $bate / $erradas;
            }
            if ($questoes && $total === (int) $questoes) {
                $pontos += 3;
                if ($acertos !== null && $total - $erradas === (int) $acertos) {
                    $pontos += 3;
                }
            }
            $assuntos = $qs->map(fn ($p) => $p[0]->assuntoTec())->filter()->countBy()->sortDesc();
            $topo = (string) $assuntos->keys()->first();
            similar_text($norm($topo), $norm($tema), $pct);
            $pontos += $pct / 25; // até 4
            if ($tema !== '' && $assuntos->keys()->contains(fn ($a) => str_contains($norm($a), $norm($tema)))) {
                $pontos += 2;
            }
            $pontos += ($info['data'] ? Carbon::parse($info['data'])->timestamp : 0) / 1e12; // desempate: mais recente
            if ($pontos > $nota) {
                [$melhor, $nota] = [(string) $id, $pontos];
            }
        }

        return $nota >= 3 ? $melhor : null;
    }

    /** Cadernos do TEC da matéria (id → nome · data), do mais novo para o mais velho. */
    public function cadernosDa(Material $material): Collection
    {
        $out = [];
        foreach (MaterialQuestao::where('material_id', $material->id)->get(['cadernos_tec']) as $q) {
            foreach ($q->cadernos_tec ?? [] as $c) {
                $out[$c['id']] ??= ['id' => (string) $c['id'], 'nome' => $c['nome'], 'data' => $c['data'] ?? null, 'n' => 0];
                $out[$c['id']]['n']++;
            }
        }

        return collect($out)->sortByDesc(fn ($c) => ($c['data'] ?? '') . $c['nome'])->values();
    }

    /**
     * Os erros da bateria (do caderno) e, à parte, quantas questões do mesmo assunto que ainda erro
     * entram no "refazer".
     *
     * @return array{erros: Collection<int, MaterialQuestao>, refazer: list<int>}
     */
    public function erros(RevisaoGuiada $rev): array
    {
        if (!$rev->material_id || !$rev->caderno_tec) {
            return ['erros' => collect(), 'refazer' => []];
        }
        $todas = MaterialQuestao::with(['secao', 'tentativas', 'capitulo:id,titulo', 'ponto:id,titulo'])->where('material_id', $rev->material_id)->get()
            ->sortBy(fn ($q) => sprintf('%05d-%05d', $q->secao?->ordem ?? 0, $q->ordem))->values();
        $doCaderno = $todas->filter(fn ($q) => collect($q->cadernos_tec ?? [])->contains('id', $rev->caderno_tec))->values();

        return [
            'erros' => RevisaoErrosController::erradasDoCaderno($doCaderno, $rev->caderno_tec),
            'refazer' => RevisaoErrosController::ordem($todas, $doCaderno, $rev->caderno_tec),
        ];
    }
}
