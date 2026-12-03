<?php

namespace App\Console\Commands;

use App\Models\Concursos\MaterialAnexo;
use App\Models\Concursos\MaterialCapitulo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Põe um ou mais PDFs na aba "PDF" de um capítulo do livro (como as aulas do livro de TI):
 *   php artisan concursos:anexar-pdfs 150 "guia SAC.pdf" "guia Price.pdf"
 * Troca os PDFs que o capítulo já tinha; a ordem dos arquivos é a ordem na aba.
 */
class MaterialAnexarPdfsCommand extends Command
{
    protected $signature = 'concursos:anexar-pdfs {capitulo : id do capítulo} {arquivos* : PDFs, na ordem em que aparecem}';

    protected $description = 'Anexa PDFs a um capítulo do livro (aba PDF ao lado do resumo).';

    public function handle(): int
    {
        $cap = MaterialCapitulo::find((int) $this->argument('capitulo'));
        if (!$cap) {
            $this->error('Capítulo não encontrado.');
            return self::FAILURE;
        }
        $ids = [];
        foreach ($this->argument('arquivos') as $arquivo) {
            if (!is_file($arquivo) || strtolower(pathinfo($arquivo, PATHINFO_EXTENSION)) !== 'pdf') {
                $this->error("Não é um PDF: {$arquivo}");
                return self::FAILURE;
            }
            $nome = basename($arquivo);
            $caminho = "concursos/pdfs/{$cap->material_id}/" . md5($nome) . '.pdf';
            Storage::disk('local')->put($caminho, fopen($arquivo, 'rb'));
            $ids[] = MaterialAnexo::updateOrCreate(
                ['material_id' => $cap->material_id, 'nome' => $nome],
                ['caminho' => $caminho, 'mime' => 'application/pdf', 'tamanho' => filesize($arquivo)],
            )->id;
            $this->line("  {$nome}");
        }
        $cap->update(['pdf_anexo_id' => $ids[0], 'pdf_extras' => array_slice($ids, 1) ?: null]);
        $this->info(count($ids) . " PDF(s) no capítulo \"{$cap->titulo}\" (id {$cap->id}).");

        return self::SUCCESS;
    }
}
