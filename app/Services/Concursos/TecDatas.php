<?php

namespace App\Services\Concursos;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use Carbon\Carbon;
use Throwable;

/**
 * Data em que cada questão foi resolvida no TEC. A lista da pasta (vigiar_tec.js → receptor →
 * storage/concursos/tec/cadernos-tec.json) traz a data de cada caderno; os arquivos dos cadernos em
 * storage/concursos/tec/<subpasta>/ dizem quais questões estavam em cada um. A questão recebe a
 * data do primeiro caderno em que foi resolvida (material_questoes.data_tec).
 */
class TecDatas
{
    /** Campos de data na ordem de preferência (o mais próximo de "quando resolvi" primeiro). */
    private const PREFERENCIA = ['/resolu/i', '/finaliz/i', '/conclu/i', '/^data$/i', '/atualiz|modific|alterac/i', '/cria/i', '/data/i'];

    public function __construct(private ?string $raiz = null)
    {
        $this->raiz ??= storage_path('concursos/tec');
    }

    public function arquivoLista(): string
    {
        return $this->raiz . DIRECTORY_SEPARATOR . 'cadernos-tec.json';
    }

    /** @return array<string, Carbon> id do caderno → data */
    public function datasDosCadernos(): array
    {
        $arq = $this->arquivoLista();
        if (! is_file($arq)) {
            return [];
        }
        $lista = json_decode((string) file_get_contents($arq), true);
        $out = [];
        foreach (is_array($lista) ? $lista : [] as $c) {
            if (is_array($c) && isset($c['id']) && ($d = self::dataDo($c))) {
                $out[(string) $c['id']] = $d;
            }
        }

        return $out;
    }

    /** Escolhe e lê a data do item da lista (ISO, dd/mm/aaaa ou epoch em ms). */
    public static function dataDo(array $item): ?Carbon
    {
        $chaves = array_values(array_filter(array_keys($item), fn ($k) => stripos((string) $k, 'data') !== false));
        foreach (self::PREFERENCIA as $re) {
            foreach ($chaves as $k) {
                if (preg_match($re, $k) && ($d = self::ler($item[$k]))) {
                    return $d;
                }
            }
        }

        return null;
    }

    private static function ler(mixed $v): ?Carbon
    {
        try {
            if (is_int($v) || (is_string($v) && ctype_digit($v) && strlen($v) >= 10)) {
                $n = (int) $v;

                return Carbon::createFromTimestamp($n > 99999999999 ? intdiv($n, 1000) : $n, config('app.timezone'))->startOfDay();
            }
            if (! is_string($v) || trim($v) === '') {
                return null;
            }
            if (preg_match('#^(\d{2})/(\d{2})/(\d{4})#', $v, $m)) {
                return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
            }

            return Carbon::parse($v)->setTimezone(config('app.timezone'))->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Grava em cada questão os cadernos do TEC em que ela estava (material_questoes.cadernos_tec:
     * [{id, nome, data}], do mais antigo ao mais novo). Não depende da lista da pasta: sem ela o nome
     * vem do próprio arquivo do caderno e a data fica vazia. Devolve quantas questões mudaram.
     */
    public function cadernos(int $userId): int
    {
        $lista = [];
        if (is_file($this->arquivoLista())) {
            foreach (json_decode((string) file_get_contents($this->arquivoLista()), true) ?: [] as $c) {
                if (is_array($c) && isset($c['id'])) {
                    $lista[(string) $c['id']] = $c;
                }
            }
        }

        // slug do material → nº da questão no TEC → [id do caderno → {id, nome, data}]
        $porMaterial = [];
        foreach (config('concursos.tec.subpastas', []) as $sub => $conf) {
            foreach (glob($this->raiz . "/{$sub}/*.json") ?: [] as $arq) {
                $cad = json_decode((string) file_get_contents($arq), true);
                if (! is_array($cad['questoes'] ?? null)) {
                    continue;
                }
                $id = (string) ($cad['cadernoId'] ?? explode('-', basename($arq), 2)[0]);
                $data = isset($lista[$id]) ? self::dataDo($lista[$id]) : null;
                $info = [
                    'id' => $id,
                    'nome' => (string) ($lista[$id]['nome'] ?? $cad['caderno'] ?? $id),
                    'data' => $data?->toDateString(),
                ];
                foreach ($cad['questoes'] as $q) {
                    if (isset($q['id'])) {
                        $porMaterial[$conf['material']][(string) $q['id']][$id] = $info + ['errou' => ! empty($q['errou']), 'feita' => ($q['resolvida'] ?? true) !== false];
                    }
                }
            }
        }

        $n = 0;
        foreach ($porMaterial as $slug => $mapa) {
            $material = Material::where('user_id', $userId)->where('slug', $slug)->first();
            if (! $material) {
                continue;
            }
            MaterialQuestao::where('material_id', $material->id)->whereNotNull('id_externo')
                ->get(['id', 'id_externo', 'cadernos_tec'])
                ->each(function ($q) use ($mapa, &$n) {
                    $cads = $mapa[$q->id_externo] ?? null;
                    if (! $cads) {
                        return;
                    }
                    $cads = collect($cads)->sortBy(fn ($c) => ($c['data'] ?? '9999') . '-' . str_pad($c['id'], 12, '0', STR_PAD_LEFT))->values()->all();
                    if ($cads !== $q->cadernos_tec) {
                        $q->forceFill(['cadernos_tec' => $cads])->save();
                        $n++;
                    }
                });
        }

        return $n;
    }

    /**
     * Grava data_tec nas questões do usuário. Devolve contagens por material.
     *
     * @return array{lista: int, materiais: array<string, array{questoes: int, atualizadas: int}>}
     */
    public function atualizar(int $userId): array
    {
        $datas = $this->datasDosCadernos();
        $r = ['lista' => count($datas), 'materiais' => []];
        if (! $datas) {
            return $r;
        }

        // slug do material → nº da questão no TEC → primeira data
        $porMaterial = [];
        foreach (config('concursos.tec.subpastas', []) as $sub => $conf) {
            foreach (glob($this->raiz . "/{$sub}/*.json") ?: [] as $arq) {
                $cad = json_decode((string) file_get_contents($arq), true);
                $id = (string) ($cad['cadernoId'] ?? explode('-', basename($arq), 2)[0]);
                $data = $datas[$id] ?? null;
                if (! $data || ! is_array($cad['questoes'] ?? null)) {
                    continue;
                }
                foreach ($cad['questoes'] as $q) {
                    if (empty($q['resolvida']) || ! isset($q['id'])) {
                        continue;
                    }
                    $atual = $porMaterial[$conf['material']][(string) $q['id']] ?? null;
                    if (! $atual || $data->lt($atual)) {
                        $porMaterial[$conf['material']][(string) $q['id']] = $data;
                    }
                }
            }
        }

        foreach ($porMaterial as $slug => $mapa) {
            $material = Material::where('user_id', $userId)->where('slug', $slug)->first();
            if (! $material) {
                continue;
            }
            $n = 0;
            MaterialQuestao::where('material_id', $material->id)->whereNotNull('id_externo')
                ->get(['id', 'id_externo', 'data_tec'])
                ->each(function ($q) use ($mapa, &$n) {
                    $d = $mapa[$q->id_externo] ?? null;
                    if ($d && ! $q->data_tec?->isSameDay($d)) {
                        $q->forceFill(['data_tec' => $d->toDateString()])->save();
                        $n++;
                    }
                });
            $r['materiais'][$slug] = ['questoes' => count($mapa), 'atualizadas' => $n];
        }

        return $r;
    }
}
