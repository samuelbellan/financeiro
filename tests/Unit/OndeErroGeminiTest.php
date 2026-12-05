<?php

namespace Tests\Unit;

use App\Models\Concursos\MaterialQuestao;
use App\Services\Concursos\OndeErroGemini;
use PHPUnit\Framework\TestCase;

class OndeErroGeminiTest extends TestCase
{
    private function me(string $gabarito = 'A'): MaterialQuestao
    {
        return (new MaterialQuestao)->forceFill([
            'tipo' => 'ME',
            'gabarito' => $gabarito,
            'alternativas' => array_map(fn ($l) => ['letra' => $l, 'texto' => "texto {$l}"], ['A', 'B', 'C', 'D', 'E']),
        ]);
    }

    private function card(array $extra = []): array
    {
        return $extra + ['tipo' => 'certo_errado', 'papel' => 'distratora', 'letra' => null, 'frente' => 'Afirmativa', 'resposta' => 'Errado', 'verso' => 'Porque sim.', 'dica' => null];
    }

    public function test_aceita_objeto_com_cards_e_normaliza(): void
    {
        $r = OndeErroGemini::validar(['cards' => [
            $this->card(['tipo' => 'basico', 'papel' => 'NUCLEO', 'resposta' => 'certo.', 'dica' => 'null']),
            $this->card(['papel' => 'qualquer', 'letra' => 'b', 'resposta' => 'Pergunta aberta']),
        ]], $this->me());

        $this->assertCount(2, $r);
        $this->assertSame(['certo_errado', 'nucleo', 'Certo', null], [$r[0]['tipo'], $r[0]['papel'], $r[0]['resposta'], $r[0]['dica']]);
        $this->assertSame(['basico', 'ideia', 'B'], [$r[1]['tipo'], $r[1]['papel'], $r[1]['letra']]);
    }

    public function test_descarta_card_incompleto_e_resposta_invalida(): void
    {
        $this->assertNull(OndeErroGemini::validar('lixo', $this->me()));
        $this->assertNull(OndeErroGemini::validar(['cards' => [$this->card(['verso' => ''])]], $this->me()));
        $this->assertCount(1, OndeErroGemini::validar([$this->card(), $this->card(['frente' => '  '])], $this->me()));
    }

    public function test_limite_de_quatro_por_prioridade(): void
    {
        $cards = [
            $this->card(['papel' => 'distratora', 'letra' => 'B']),
            $this->card(['papel' => 'distratora', 'letra' => 'C']),
            $this->card(['papel' => 'ideia']),
            $this->card(['papel' => 'nucleo', 'tipo' => 'basico', 'resposta' => 'Lei ordinária']),
            $this->card(['papel' => 'armadilha', 'letra' => 'D']),
        ];
        $r = OndeErroGemini::validar(['cards' => $cards], $this->me(), [], 'D');

        $this->assertCount(4, $r);
        $this->assertSame(['distratora', 'ideia', 'nucleo', 'armadilha'], array_column($r, 'papel'));
        $this->assertSame('B', $r[0]['letra']);
    }

    public function test_armadilha_e_a_alternativa_marcada(): void
    {
        $r = OndeErroGemini::validar(['cards' => [
            $this->card(['papel' => 'armadilha', 'letra' => 'D']),
            $this->card(['papel' => 'distratora', 'letra' => 'E']),
        ]], $this->me(), [], 'E');

        $this->assertSame(['distratora', 'armadilha'], array_column($r, 'papel'));
    }

    public function test_duplicado_so_vale_para_card_existente(): void
    {
        $existentes = [['id' => 7, 'frente' => 'Já existe']];
        $r = OndeErroGemini::validar(['cards' => [
            ['duplicado_de' => 7, 'papel' => 'nucleo'],
            ['duplicado_de' => 99],
            $this->card(['duplicado_de' => 99]),
        ]], $this->me(), $existentes);

        $this->assertCount(2, $r);
        $this->assertSame(7, $r[0]['duplicado_de']);
        $this->assertNull($r[1]['duplicado_de']);
    }

    public function test_certo_errado_ignora_letra(): void
    {
        $q = (new MaterialQuestao)->forceFill(['tipo' => 'CE', 'gabarito' => 'E']);
        $r = OndeErroGemini::validar(['cards' => [$this->card(['papel' => 'armadilha', 'letra' => 'A'])]], $q, [], 'C');

        $this->assertSame([null, 'armadilha'], [$r[0]['letra'], $r[0]['papel']]);
    }
}
