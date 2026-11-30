<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FinancasDispositivo;
use App\Models\FinancasNotificacao;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Notificações de banco lidas pelo app Android. Cada uma vira um rascunho pendente
 * (nunca um lançamento direto): o usuário confirma ou ignora no /financas/app.
 */
class NotificacaoBancariaService
{
    private const REGEX_VALOR = '/R\$\s*(-?\d{1,3}(?:\.\d{3})*(?:,\d{1,2})?|-?\d+(?:[.,]\d{1,2})?)/iu';

    public function __construct(
        protected GeminiService $gemini,
        protected LancamentoRapidoService $lancamentos,
    ) {
    }

    /**
     * @param  array<int, array{pacote: string, app?: ?string, titulo?: ?string, texto: string, postada_em?: ?int}>  $itens
     * @return array{recebidas: int, pendentes: int, repetidas: int, ignoradas: int}
     */
    public function receber(FinancasDispositivo $dispositivo, array $itens): array
    {
        $user = User::findOrFail($dispositivo->user_id);
        $contagem = ['recebidas' => 0, 'pendentes' => 0, 'repetidas' => 0, 'ignoradas' => 0];

        foreach ($itens as $item) {
            $contagem['recebidas']++;
            $titulo = self::limpar($item['titulo'] ?? null, 255);
            $texto = self::limpar($item['texto'] ?? '', 2000);
            $quando = isset($item['postada_em']) && $item['postada_em'] > 0
                ? Carbon::createFromTimestampMs((int) $item['postada_em'])->setTimezone(config('app.timezone'))
                : now();

            // A mesma notificação pode ser reenviada (atualização, fila do celular): um registro por minuto.
            $hash = hash('sha256', implode('|', [$item['pacote'], $titulo, $texto, $quando->format('Y-m-d H:i')]));
            if (FinancasNotificacao::where('user_id', $user->id)->where('hash', $hash)->exists()) {
                $contagem['repetidas']++;
                continue;
            }

            $rascunho = $this->interpretar($user, (string) ($item['app'] ?? $item['pacote']), $titulo, $texto, $quando);

            try {
                FinancasNotificacao::create([
                    'user_id'        => $user->id,
                    'dispositivo_id' => $dispositivo->id,
                    'app_pacote'     => mb_substr($item['pacote'], 0, 150),
                    'app_nome'       => isset($item['app']) ? mb_substr((string) $item['app'], 0, 100) : null,
                    'titulo'         => $titulo,
                    'texto'          => $texto,
                    'recebida_em'    => $quando,
                    'hash'           => $hash,
                    'status'         => $rascunho ? 'pendente' : 'invalida',
                    'rascunho'       => $rascunho,
                ]);
            } catch (UniqueConstraintViolationException) {
                $contagem['repetidas']++;
                continue;
            }

            $rascunho ? $contagem['pendentes']++ : $contagem['ignoradas']++;
        }

        $dispositivo->forceFill(['ultimo_uso_em' => now()])->save();

        return $contagem;
    }

    /**
     * Rascunho no formato do formulário do app, ou null se não for uma movimentação.
     */
    public function interpretar(User $user, string $app, ?string $titulo, string $texto, Carbon $quando): ?array
    {
        if (!preg_match(self::REGEX_VALOR, ($titulo ?? '') . ' ' . $texto)) {
            return null;
        }

        $mensagem = "[Notificação automática do aplicativo de banco \"{$app}\", recebida em {$quando->format('Y-m-d H:i')}. "
            . "Classifique como 'transacao' SOMENTE se ela informar uma compra, pagamento, débito, Pix/TED/transferência enviada ou recebida "
            . "que já aconteceu. Ofertas, limite disponível, empréstimo pré-aprovado, fatura fechada ou a vencer, lembretes, saldo e códigos "
            . "de segurança são 'invalido'. Compra no crédito vai para o cartão; Pix, débito e transferências vão para a conta ('casa'). "
            . "Na descrição, use o nome do estabelecimento ou da pessoa.]\n"
            . trim(($titulo ? $titulo . "\n" : '') . $texto);

        $parsed = $this->gemini->parseMessage($mensagem, $user->id);
        $tipo = $parsed['tipo'] ?? 'invalido';

        if ($tipo === 'comando') {
            return null;
        }
        if ($tipo !== 'transacao' || empty($parsed['valor'])) {
            // Só cai nas regras locais quando o Gemini não respondeu; um "invalido" dele é final.
            if (empty($parsed['erro']) || !str_contains((string) $parsed['erro'], 'Inteligência')) {
                return null;
            }
            $parsed = self::regrasLocais($titulo, $texto);
            if (!$parsed) {
                return null;
            }
        }

        $parsed['data'] = $quando->toDateString();

        return $this->lancamentos->montarRascunho($user, $parsed);
    }

    /**
     * Reserva sem IA: reconhece os avisos mais comuns de compra, Pix e transferência.
     */
    public static function regrasLocais(?string $titulo, string $texto): ?array
    {
        $tudo = mb_strtolower(($titulo ?? '') . ' ' . $texto);

        if (preg_match('/limite|pr[ée]-?aprovad|oferta|empr[ée]stimo|fatura (?:fechou|fechada|vence)|vencimento|c[óo]digo|saldo dispon/u', $tudo)) {
            return null;
        }
        if (!preg_match(self::REGEX_VALOR, $tudo, $m)) {
            return null;
        }

        $valor = self::paraNumero($m[1]);
        if ($valor <= 0) {
            return null;
        }

        $receita = (bool) preg_match('/recebid|recebeu|voc[êe] recebeu|caiu na conta|dep[óo]sito recebido|estorno/u', $tudo);
        $cartao = !$receita && preg_match('/compra (?:aprovada|realizada)|cr[ée]dito|cart[ãa]o/u', $tudo) && !preg_match('/d[ée]bito/u', $tudo);
        $conta = $receita || preg_match('/pix|transfer|ted\b|doc\b|pagamento|d[ée]bito|boleto|saque/u', $tudo);

        if (!$cartao && !$conta) {
            return null;
        }

        $descricao = 'Notificação do banco';
        if (preg_match('/\b(?:em|no|na|para|de)\s+([A-Z0-9][A-Z0-9 *&.\'-]{2,40})/u', ($titulo ?? '') . ' ' . $texto, $d)) {
            $descricao = trim($d[1], " .-*");
        }

        return [
            'tipo'               => 'transacao',
            'transacao_destino'  => $cartao ? 'cartao' : 'casa',
            'transacao_tipo'     => $receita ? 'receita' : 'despesa',
            'cartao_tipo_compra' => 'avista',
            'valor'              => $valor,
            'descricao'          => $descricao,
        ];
    }

    public static function paraNumero(string $txt): float
    {
        $txt = trim($txt);
        if (str_contains($txt, ',')) {
            $txt = str_replace(['.', ','], ['', '.'], $txt);
        }

        return abs((float) $txt);
    }

    private static function limpar(?string $txt, int $max): ?string
    {
        if ($txt === null) {
            return null;
        }
        $txt = trim(preg_replace('/\s+/u', ' ', $txt) ?? '');

        return $txt === '' ? null : mb_substr($txt, 0, $max);
    }

    /** Pendentes para mostrar no painel do app, mais novas primeiro. */
    public static function pendentes(User $user, int $limite = 20): array
    {
        return FinancasNotificacao::where('user_id', $user->id)->where('status', 'pendente')
            ->orderByDesc('recebida_em')->limit($limite)->get()
            ->map(fn (FinancasNotificacao $n) => [
                'id'          => $n->id,
                'app'         => $n->app_nome ?: $n->app_pacote,
                'titulo'      => $n->titulo,
                'texto'       => $n->texto,
                'recebida_em' => $n->recebida_em->format('d/m H:i'),
                'rascunho'    => $n->rascunho,
            ])->values()->toArray();
    }
}
