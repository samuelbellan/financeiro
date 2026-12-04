<?php

namespace App\Models\Concursos;

/** Áudio de uma nota falada (livro ou lei seca), com a transcrição. Ver NotaAudioController. */
class NotaAudio extends ConcursosModel
{
    protected $table = 'nota_audios';

    protected $casts = ['duracao_seg' => 'integer', 'tamanho' => 'integer', 'verificada_em' => 'datetime'];
}
