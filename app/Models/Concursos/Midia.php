<?php

namespace App\Models\Concursos;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Áudio ou vídeo da biblioteca de estudo (gravação própria, arquivo enviado ou link). */
class Midia extends ConcursosModel
{
    protected $table = 'midias';

    protected $casts = [
        'concluida' => 'boolean',
        'ouvida_em' => 'datetime',
        'trecho_em' => 'datetime',
        'verificada_em' => 'datetime',
    ];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function capitulo(): BelongsTo
    {
        return $this->belongsTo(MaterialCapitulo::class);
    }

    public function questao(): BelongsTo
    {
        return $this->belongsTo(MaterialQuestao::class);
    }

    /** id do vídeo quando o link é do YouTube (vira player embutido). */
    public function youtubeId(): ?string
    {
        if (!$this->url) {
            return null;
        }
        $padrao = '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~';

        return preg_match($padrao, $this->url, $m) ? $m[1] : null;
    }
}
