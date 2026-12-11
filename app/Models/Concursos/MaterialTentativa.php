<?php

namespace App\Models\Concursos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialTentativa extends ConcursosModel
{
    public const UPDATED_AT = null;

    protected $table = 'material_tentativas';

    /** Causa do erro, marcada depois de errar (opcional). */
    public const MOTIVOS = [
        'desconhecimento' => ['Desconhecimento', 'Não conhecia o conteúdo cobrado.'],
        'esquecimento' => ['Esquecimento', 'Já tinha estudado, mas não recordou na hora.'],
        'confusao' => ['Confusão conceitual', 'Sabia o tema, mas troquei ou misturei conceitos.'],
        'interpretacao' => ['Erro de interpretação', 'Entendi mal o enunciado ou o comando da questão.'],
        'atencao' => ['Falta de atenção', 'Sabia, mas errei por descuido ("dei mole").'],
        'tempo' => ['Falta de tempo', 'Não resolvi com calma ou chutei por falta de tempo.'],
        'nao_especificado' => ['Não especificado', 'Não se encaixa nas demais ou não sei dizer.'],
    ];

    /** Certeza por alternativa (opcional): o que eu achava de cada uma antes de responder. */
    public const SELOS = [
        'certeza' => '✓ Tenho certeza que é',
        'acho' => '? Acho que é',
        'errada' => '✗ Certeza que está errada',
    ];

    protected $casts = ['acertou' => 'boolean', 'created_at' => 'datetime', 'selos' => 'array', 'tempo_seg' => 'integer', 'confusao_relida_em' => 'datetime'];

    /** Só letras da questão e selos conhecidos; vazio vira null. */
    public static function limparSelos(mixed $selos, array $letras): ?array
    {
        $out = [];
        foreach (is_array($selos) ? $selos : [] as $l => $s) {
            if (in_array($l, $letras, true) && isset(self::SELOS[$s])) {
                $out[$l] = $s;
            }
        }
        ksort($out);

        return $out ?: null;
    }

    public function questao(): BelongsTo
    {
        return $this->belongsTo(MaterialQuestao::class, 'questao_id');
    }

    public function rodada(): BelongsTo
    {
        return $this->belongsTo(MaterialRodada::class, 'rodada_id');
    }

    /** Onde rever a questão: na bateria em que errei (se ainda existe) ou sozinha no Refazer. */
    public function urlQuestao(): string
    {
        $q = $this->questao;
        if ($this->rodada_id && $this->rodada) {
            return route('concursos.material.rodada', [$q->material_id, $this->rodada_id]) . '?q=' . $q->id;
        }

        return route('concursos.material.refazer', [$q->material_id, 'ids' => $q->id, 'situacao' => 'todas', 'iniciar' => 1]);
    }
}
