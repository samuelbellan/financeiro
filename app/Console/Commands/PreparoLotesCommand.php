<?php

namespace App\Console\Commands;

use App\Services\Concursos\PreparoLotes;
use Illuminate\Console\Command;

/**
 * Lotes de comentário + trechos errados para o Antigravity (skill comentarios-pendentes):
 *   php artisan concursos:preparo-lotes            grava lotes novos em storage/concursos/preparo/lotes
 *   php artisan concursos:preparo-lotes --importar salva as respostas de storage/concursos/preparo/respostas
 *   php artisan concursos:preparo-lotes --situacao quanto falta e quantos lotes estão abertos
 *   php artisan concursos:preparo-lotes --caderno=ID --substituir
 *                                                  lotes para reescrever o comentário de todas as questões do caderno do TEC
 */
class PreparoLotesCommand extends Command
{
    protected $signature = 'concursos:preparo-lotes
        {--importar : importa as respostas em vez de gerar lotes}
        {--situacao : só mostra quanto falta}
        {--lotes=10 : quantos lotes novos gerar}
        {--caderno= : id do caderno do TEC (com --substituir)}
        {--substituir : reescreve o comentário de todas as questões do caderno, mesmo as que já têm}
        {--tamanho=25 : questões por lote}
        {--user= : id ou e-mail do dono (padrão: o dono do sistema)}';

    protected $description = 'Gera ou importa os lotes de comentário e trechos errados das questões (Antigravity).';

    public function handle(PreparoLotes $lotes): int
    {
        $user = PreparoLotes::dono($this->option('user'));
        if (!$user) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }

        if ($this->option('importar')) {
            $r = $lotes->importar($user);
            foreach ($r['erros'] as $e) {
                $this->error($e);
            }
            $this->info("{$r['arquivos']} resposta(s) importada(s): {$r['comentarios']} comentários e {$r['trechos']} marcações de trechos.");
            if ($r['ignoradas']) {
                $this->warn("{$r['ignoradas']} questão(ões) com id desconhecido ignorada(s).");
            }
        } elseif ($this->option('caderno') !== null || $this->option('substituir')) {
            if ($this->option('caderno') === null || !$this->option('substituir')) {
                $this->error('Use --caderno=ID junto com --substituir.');

                return self::FAILURE;
            }
            $r = $lotes->exportarCaderno($user, (string) $this->option('caderno'), max(1, (int) $this->option('tamanho')));
            if ($r['caderno'] === null) {
                $this->error('Nenhuma questão do caderno ' . $this->option('caderno') . '.');

                return self::FAILURE;
            }
            $this->info($r['lotes']
                ? "Caderno \"{$r['caderno']}\": {$r['questoes']} questões em {$r['lotes']} lote(s) de substituição em " . PreparoLotes::pasta('lotes')
                : "Caderno \"{$r['caderno']}\": nada a exportar (as questões já estão em lotes abertos ou têm comentário seu).");
        } elseif (!$this->option('situacao')) {
            $r = $lotes->exportar($user, max(1, (int) $this->option('lotes')), max(1, (int) $this->option('tamanho')));
            $this->info($r['lotes']
                ? "{$r['questoes']} questões em {$r['lotes']} lote(s) novo(s) em " . PreparoLotes::pasta('lotes')
                : 'Nada novo para exportar (o que falta já está em lotes abertos ou não há pendências).');
        }

        $c = $lotes->contagem($user);
        $a = PreparoLotes::situacaoArquivos();
        $this->line("Faltam: {$c['comentario']} comentários e {$c['trechos']} trechos ({$c['questoes']} questões).");
        $this->line("Lotes abertos: {$a['lotes']}; respostas esperando importação: {$a['respostas']}.");

        return empty($r['erros']) ? self::SUCCESS : self::FAILURE;
    }
}
