<?php

namespace App\Services\Concursos;

use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Edição de gravações com o ffmpeg: juntar um trecho novo no fim ou no meio de um áudio e recortar
 * um pedaço para mandar ao Gemini. A junção recodifica (filtro concat), porque copiar as faixas com
 * corte no meio deixa o tempo do webm quebrado; o trecho novo e o original podem ter formatos
 * diferentes (webm do Chrome, m4a do Safari, mp3 enviado).
 */
class EdicaoAudio
{
    private function ffmpeg(): string
    {
        return (string) config('concursos.midias.ffmpeg');
    }

    /** Duração em segundos lida do cabeçalho; null se o ffmpeg não souber (webm sem índice). */
    public function duracao(string $arquivo): ?float
    {
        try {
            $p = Process::timeout(60)->run([$this->ffmpeg(), '-hide_banner', '-i', $arquivo]);
        } catch (Throwable) {
            return null;
        }
        if (preg_match('/Duration:\s*(\d+):(\d{2}):(\d{2}(?:\.\d+)?)/', $p->errorOutput() . $p->output(), $m)) {
            return $m[1] * 3600 + $m[2] * 60 + (float) $m[3];
        }

        return null;
    }

    /**
     * Junta $novo ao $original: no fim (posicao null) ou inserido em $posicao segundos. Grava o
     * resultado em $destino (a extensão escolhe o codec: m4a/mp4 → aac; o resto → opus).
     */
    public function juntar(string $original, string $novo, ?float $posicao, string $destino): bool
    {
        $norm = 'aresample=48000,aformat=sample_fmts=fltp:channel_layouts=mono,asetpts=PTS-STARTPTS';
        if ($posicao === null || $posicao <= 0) {
            $filtro = $posicao === null
                ? "[0:a]{$norm}[x];[1:a]{$norm}[y];[x][y]concat=n=2:v=0:a=1[o]"
                : "[1:a]{$norm}[x];[0:a]{$norm}[y];[x][y]concat=n=2:v=0:a=1[o]";
        } else {
            $t = number_format($posicao, 3, '.', '');
            $filtro = "[0:a]asplit=2[a0][a1];[a0]atrim=end={$t},{$norm}[x];[1:a]{$norm}[y];[a1]atrim=start={$t},{$norm}[z];[x][y][z]concat=n=3:v=0:a=1[o]";
        }
        $aac = in_array(strtolower(pathinfo($destino, PATHINFO_EXTENSION)), ['m4a', 'mp4', 'aac'], true);
        $codec = $aac ? ['-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart'] : ['-c:a', 'libopus', '-b:a', '64k'];

        try {
            $p = Process::timeout(600)->run(array_merge(
                [$this->ffmpeg(), '-v', 'error', '-y', '-i', $original, '-i', $novo, '-filter_complex', $filtro, '-map', '[o]', '-vn'],
                $codec,
                [$destino],
            ));
        } catch (Throwable) {
            return false;
        }

        return $p->successful() && is_file($destino) && filesize($destino) > 0;
    }

    /**
     * Pedaço do áudio em ogg/opus mono leve (24 kbps: ~80 min cabem em 15 MB), para o Gemini.
     * Devolve os bytes, ou null se falhar ou passar de $maxBytes.
     */
    public function recortarParaIa(string $arquivo, ?float $inicio, ?float $duracao, int $maxBytes): ?string
    {
        $base = tempnam(sys_get_temp_dir(), 'midia');
        $tmp = $base . '.ogg';
        try {
            $cmd = [$this->ffmpeg(), '-v', 'error', '-y'];
            if ($inicio) {
                $cmd = array_merge($cmd, ['-ss', number_format($inicio, 3, '.', '')]);
            }
            $cmd = array_merge($cmd, ['-i', $arquivo]);
            if ($duracao) {
                $cmd = array_merge($cmd, ['-t', number_format($duracao, 3, '.', '')]);
            }
            $p = Process::timeout(300)->run(array_merge($cmd, ['-vn', '-ac', '1', '-c:a', 'libopus', '-b:a', '24k', $tmp]));
            if (!$p->successful() || !is_file($tmp) || filesize($tmp) === 0 || filesize($tmp) > $maxBytes) {
                return null;
            }

            return (string) file_get_contents($tmp);
        } catch (Throwable) {
            return null;
        } finally {
            @unlink($tmp);
            @unlink($base);
        }
    }
}
