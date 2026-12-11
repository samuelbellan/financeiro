<?php

namespace App\Models\Concursos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um termo (ou sigla) do glossário de uma matéria, com definição e para que serve. */
class GlossarioTermo extends ConcursosModel
{
    protected $table = 'glossario_termos';

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function questao(): BelongsTo
    {
        return $this->belongsTo(MaterialQuestao::class, 'questao_id');
    }

    /** "NLTK — Natural Language Toolkit"; só a sigla quando o termo é ela mesma. */
    public function rotulo(): string
    {
        return $this->sigla && mb_strtolower($this->sigla) !== mb_strtolower($this->termo)
            ? $this->sigla . ' — ' . $this->termo
            : $this->termo;
    }

    /** Letra do índice: a da sigla, se houver (procura-se "NLTK" em N), senão a do termo. */
    public function letra(): string
    {
        $l = mb_strtoupper(mb_substr(\Illuminate\Support\Str::ascii($this->sigla ?: $this->termo), 0, 1));

        return preg_match('/[A-Z]/', $l) ? $l : '#';
    }

    public function paraJson(): array
    {
        return [
            'id' => $this->id,
            'termo' => $this->termo,
            'sigla' => $this->sigla,
            'definicao' => $this->definicao,
            'serve_para' => $this->serve_para,
            'assunto' => $this->assunto,
            'questao_id' => $this->questao_id,
            'rotulo' => $this->rotulo(),
            'url' => route('concursos.glossario.salvar', [$this->material_id, $this]),
        ];
    }
}
