<?php

namespace App\Http\Controllers\Concursos;

use App\Http\Controllers\Controller;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialRodada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * "Onde estou agora": a página da rodada avisa em qual questão está (a cada troca e de minuto
 * em minuto). Outro aparelho (o tablet) lê isso para abrir a mesma questão e ir junto.
 * Fica só no cache: é um estado de momento, não histórico.
 */
class AcompanharController extends Controller
{
    /** Depois disso sem sinal, a rodada não conta mais como "aberta". */
    public const VALIDO_MIN = 20;

    public static function chave(int $userId): string
    {
        return "concursos.acompanhar.{$userId}";
    }

    public function salvar(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'material' => ['required', 'integer'],
            'rodada' => ['required', 'integer'],
            'questao' => ['required', 'integer'],
            'pos' => ['required', 'integer', 'min:1'],
            'total' => ['required', 'integer', 'min:1'],
            'aparelho' => ['required', 'string', 'max:40'],
            'fechou' => ['nullable', 'boolean'],
            'ir' => ['nullable', 'boolean'],
        ]);
        $userId = $request->user()->id;
        $rodada = MaterialRodada::whereKey($dados['rodada'])->where('material_id', $dados['material'])->first();
        $material = $rodada ? Material::where('user_id', $userId)->find($dados['material']) : null;
        abort_unless($material && in_array($dados['questao'], $rodada->questoes ?? [], false), 404);

        // O tablet (que acompanha) trocou de questão por conta própria: não vira o "onde estou" (o PC
        // continua o principal); vai na fila da tinta para o PC ir junto, e aí o PC avisa como sempre.
        if (!empty($dados['ir'])) {
            self::registrarIr($userId, (int) $dados['questao'], $rodada->id, $dados['aparelho']);

            return response()->json(['ok' => true]);
        }

        $atual = Cache::get(self::chave($userId));
        if (!empty($dados['fechou'])) { // saiu da página: só apaga se ainda for este aparelho
            if (($atual['aparelho'] ?? null) === $dados['aparelho'] && ($atual['rodada'] ?? null) === $rodada->id) {
                Cache::forget(self::chave($userId));
            }

            return response()->json(['ok' => true]);
        }

        Cache::put(self::chave($userId), [
            'material' => $material->id,
            'rodada' => $rodada->id,
            'questao' => (int) $dados['questao'],
            'pos' => (int) $dados['pos'],
            'total' => (int) $dados['total'],
            'aparelho' => $dados['aparelho'],
            'titulo' => $rodada->titulo,
            'materia' => $material->titulo,
            'url' => route('concursos.material.rodada', [$material, $rodada]),
            'em' => now()->timestamp,
        ], now()->addMinutes(self::VALIDO_MIN));

        return response()->json(['ok' => true]);
    }

    /** Últimas mudanças da caneta (por campo e questão), para o outro aparelho redesenhar. */
    private static function chaveTinta(int $userId): string
    {
        return "concursos.acompanhar.tinta.{$userId}";
    }

    /** Agora em milissegundos (marca das mudanças da caneta). */
    public static function agoraMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /**
     * Guarda a tinta que acabou de ser salva (campo 'tinta' da rodada, ou 'meu_tinta'), com o aparelho
     * que salvou: os outros aparelhos com a rodada aberta pegam em tintaNova() e redesenham.
     */
    public static function registrarTinta(int $userId, string $campo, int $questaoId, ?int $rodadaId, ?string $aparelho, ?array $tinta): void
    {
        $lista = array_filter(Cache::get(self::chaveTinta($userId), []), fn ($i) => !($i['campo'] === $campo && $i['questao'] === $questaoId && $i['rodada'] === $rodadaId));
        $lista[] = [
            'campo' => $campo, 'questao' => $questaoId, 'rodada' => $rodadaId,
            'aparelho' => mb_substr((string) $aparelho, 0, 40), 'em' => self::agoraMs(),
            'tinta' => $tinta ?? ['tracos' => [], 'extra' => 0],
        ];
        Cache::put(self::chaveTinta($userId), array_slice(array_values($lista), -30), now()->addMinutes(self::VALIDO_MIN));
    }

    /**
     * Resposta dada numa rodada (letra + o que a tela mostra depois de responder): o outro aparelho com a
     * mesma rodada aberta mostra a questão como resolvida, sem responder de novo. Vai na mesma fila da tinta.
     */
    public static function registrarResposta(int $userId, int $questaoId, int $rodadaId, ?string $aparelho, array $resposta): void
    {
        $lista = array_filter(Cache::get(self::chaveTinta($userId), []), fn ($i) => !($i['campo'] === 'resposta' && $i['questao'] === $questaoId && $i['rodada'] === $rodadaId));
        $lista[] = [
            'campo' => 'resposta', 'questao' => $questaoId, 'rodada' => $rodadaId,
            'aparelho' => mb_substr((string) $aparelho, 0, 40), 'em' => self::agoraMs(),
            'resposta' => $resposta,
        ];
        Cache::put(self::chaveTinta($userId), array_slice(array_values($lista), -30), now()->addMinutes(self::VALIDO_MIN));
    }

    /** Pedido do tablet para o outro aparelho ir para esta questão (só vale o último). */
    public static function registrarIr(int $userId, int $questaoId, int $rodadaId, ?string $aparelho): void
    {
        $lista = array_filter(Cache::get(self::chaveTinta($userId), []), fn ($i) => $i['campo'] !== 'ir');
        $lista[] = [
            'campo' => 'ir', 'questao' => $questaoId, 'rodada' => $rodadaId,
            'aparelho' => mb_substr((string) $aparelho, 0, 40), 'em' => self::agoraMs(),
        ];
        Cache::put(self::chaveTinta($userId), array_slice(array_values($lista), -30), now()->addMinutes(self::VALIDO_MIN));
    }

    /** Quem está acompanhando (o tablet com ?seguir=1) e quando apareceu por último. */
    private static function chaveEspelho(int $userId): string
    {
        return "concursos.acompanhar.espelho.{$userId}";
    }

    /**
     * Mudanças da caneta (e respostas) depois de `desde` (ms) feitas por outro aparelho, mais o "onde estou"
     * da rodada aberta: uma busca só por segundo serve à tinta, às respostas e ao tablet que vai junto.
     * Com `seguindo`, o aparelho se marca como "acompanhando": o principal vê isso (`espelho_ms`) e busca rápido.
     */
    public function tintaNova(Request $request): JsonResponse
    {
        $d = $request->validate([
            'desde' => ['required', 'integer', 'min:0'],
            'aparelho' => ['nullable', 'string', 'max:40'],
            'seguindo' => ['nullable', 'boolean'],
        ]);
        $userId = $request->user()->id;
        $aparelho = mb_substr((string) ($d['aparelho'] ?? ''), 0, 40);
        $agora = self::agoraMs();
        $itens = array_values(array_filter(Cache::get(self::chaveTinta($userId), []),
            fn ($i) => $i['em'] > $d['desde'] && $i['aparelho'] !== $aparelho));

        $espelho = Cache::get(self::chaveEspelho($userId));
        if (!empty($d['seguindo']) && $aparelho !== ''
            && (($espelho['aparelho'] ?? null) !== $aparelho || $agora - ($espelho['em'] ?? 0) > 5000)) {
            $espelho = ['aparelho' => $aparelho, 'em' => $agora]; // grava no máximo a cada 5 s
            Cache::put(self::chaveEspelho($userId), $espelho, now()->addMinutes(2));
        }
        $espelhoMs = $espelho && $espelho['aparelho'] !== $aparelho ? $agora - $espelho['em'] : null;

        return response()->json(['agora' => $agora, 'itens' => $itens, 'ativa' => self::estado($userId), 'espelho_ms' => $espelhoMs]);
    }

    /** A rodada aberta agora (se ainda vale) com há quantos segundos avisou. */
    public static function estado(int $userId): ?array
    {
        $atual = Cache::get(self::chave($userId));
        if (!$atual || now()->timestamp - $atual['em'] > self::VALIDO_MIN * 60) {
            return null;
        }

        return $atual + ['ha_seg' => now()->timestamp - $atual['em']];
    }

    public function ver(Request $request): JsonResponse
    {
        return response()->json(['ativa' => self::estado($request->user()->id)]);
    }
}
