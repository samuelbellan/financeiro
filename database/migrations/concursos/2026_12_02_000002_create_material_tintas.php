<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rabiscos da caneta por cima da questão, um por vez que ela foi feita: por rodada, ou por dia
 * quando refeita fora de uma rodada (revisão avulsa). Refazer começa com a folha limpa e as vezes
 * anteriores ficam para consultar. Mesmo formato da antiga coluna material_questoes.tinta:
 * {tracos: [{c, p: [x, y, pressão, ...], s?, w?}], extra: espaço acrescentado embaixo}.
 *
 * A tinta que já existia vai para a rodada da última resposta da questão (ou, sem rodada, para o
 * dia em que foi salva).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);
        $schema->create('material_tintas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('questao_id')->constrained('material_questoes')->cascadeOnDelete();
            $t->unsignedBigInteger('rodada_id')->nullable()->index(); // sem rodada: revisão avulsa do dia
            $t->date('dia');
            $t->json('tinta');
            $t->timestamps();
            $t->index(['questao_id', 'rodada_id', 'dia']);
        });

        $db = DB::connection($this->connection);
        foreach ($db->table('material_questoes')->whereNotNull('tinta')->get(['id', 'tinta', 'updated_at']) as $q) {
            $ultima = $db->table('material_tentativas')->where('questao_id', $q->id)->orderByDesc('id')->first(['rodada_id', 'created_at']);
            $quando = $ultima->created_at ?? $q->updated_at ?? now();
            $db->table('material_tintas')->insert([
                'questao_id' => $q->id,
                'rodada_id' => $ultima->rodada_id ?? null,
                'dia' => substr((string) $quando, 0, 10),
                'tinta' => $q->tinta,
                'created_at' => $quando,
                'updated_at' => $q->updated_at ?? $quando,
            ]);
        }

        $schema->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('tinta'));
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);
        $schema->table('material_questoes', fn (Blueprint $t) => $t->json('tinta')->nullable());
        $db = DB::connection($this->connection);
        foreach ($db->table('material_tintas')->orderBy('id')->get(['questao_id', 'tinta']) as $t) {
            $db->table('material_questoes')->where('id', $t->questao_id)->update(['tinta' => $t->tinta]); // fica a mais nova
        }
        $schema->dropIfExists('material_tintas');
    }
};
