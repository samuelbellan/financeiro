<?php

namespace App\Console\Commands;

use App\Services\Concursos\PreparoLotes;
use App\Services\GeminiCota;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Console\Command;

/**
 * Lote noturno: gera comentário e trechos errados pela API do Gemini, só com os modelos Lite, até a
 * cota de todas as chaves acabar ou chegar o horário de parar. Agendado pelo
 * scripts/preparo-noturno-setup.ps1 (tarefa "Financeiro - Preparo Questoes", 01:00).
 */
class PreparoApiCommand extends Command
{
    protected $signature = 'concursos:preparo-api
        {--ate=07:00 : horário de parar (HH:MM, hoje ou amanhã)}
        {--max=0 : máximo de tarefas (0 = sem limite)}
        {--pausa=2 : segundos entre chamadas}
        {--user= : id ou e-mail do dono (padrão: o dono do sistema)}';

    protected $description = 'Gera comentários e trechos errados pendentes pela API do Gemini (modelos Lite) até acabar a cota.';

    public const RODANDO = 'concursos:preparo:api-rodando';

    public function handle(PreparoLotes $lotes): int
    {
        $user = PreparoLotes::dono($this->option('user'));
        if (!$user) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }
        if (!GeminiCota::chaves()) {
            $this->error('Sem chave do Gemini (GEMINI_API_KEY / GEMINI_API_KEYS).');

            return self::FAILURE;
        }

        // O horário é o do PC (fuso de concursos), não o UTC do app.
        $fuso = config('concursos.fuso', 'America/Cuiaba');
        $ate = Carbon::createFromFormat('H:i', (string) $this->option('ate'), $fuso);
        if ($ate <= now($fuso)) {
            $ate->addDay();
        }
        $this->line(now($fuso)->format('Y-m-d H:i') . ' — começando; para às ' . $ate->format('d/m H:i') . ' ou quando a cota acabar. Chaves: ' . count(GeminiCota::chaves()));

        if (!Cache::add(self::RODANDO, true, now()->addHours(8))) {
            $this->warn('Já há um lote pela API rodando.');

            return self::SUCCESS;
        }
        try {
            $r = $lotes->processarApi($user, (int) $this->option('max'), $ate, (int) $this->option('pausa'), fn ($m) => $this->line($m));
        } finally {
            Cache::forget(self::RODANDO);
        }

        $this->info(now($fuso)->format('Y-m-d H:i') . " — {$r['comentarios']} comentários, {$r['trechos']} trechos, {$r['falhas']} falhas; parou porque {$r['motivo']}.");

        return self::SUCCESS;
    }
}
