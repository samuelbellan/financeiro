<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Concursos\TecDatas;
use Illuminate\Console\Command;

/**
 * Preenche a data em que cada questão foi resolvida no TEC (material_questoes.data_tec), a partir de
 * storage/concursos/tec/cadernos-tec.json (o vigiar_tec.js manda a lista da pasta ao receptor):
 *   php artisan concursos:tec-datas
 */
class TecDatasCommand extends Command
{
    protected $signature = 'concursos:tec-datas {--user= : id ou e-mail do dono (padrão: o dono do sistema)}';

    protected $description = 'Grava em cada questão a data do caderno do TEC em que ela foi resolvida.';

    public function handle(TecDatas $datas): int
    {
        $quem = $this->option('user');
        $user = $quem === null
            ? User::where('is_owner', true)->orderBy('id')->first()
            : User::where(ctype_digit((string) $quem) ? 'id' : 'email', $quem)->first();
        if (! $user) {
            $this->error('Usuário não encontrado.');

            return self::FAILURE;
        }

        $this->info('Cadernos de origem: ' . $datas->cadernos($user->id) . ' questões atualizadas.');
        $r = $datas->atualizar($user->id);
        if (! $r['lista']) {
            $this->warn('Sem datas: falta ' . $datas->arquivoLista() . ' (rode o favorito do vigia logado no TEC) ou a lista não tem campo de data.');

            return self::SUCCESS;
        }
        $total = array_sum(array_column($r['materiais'], 'atualizadas'));
        $this->info("Datas do TEC: {$r['lista']} cadernos com data, {$total} questões atualizadas.");
        foreach ($r['materiais'] as $slug => $m) {
            $this->line("  {$slug}: {$m['questoes']} questões com data, {$m['atualizadas']} atualizadas");
        }

        return self::SUCCESS;
    }
}
