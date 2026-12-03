<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Concursos\Busca\PciConcursos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Busca de editais abertos: parser do PCI, geolocalização e telas. HTML inventado no formato do PCI. */
class ConcursosBuscaTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = <<<'HTML'
<html><body>
<div class="da"><div class="ca"><a href="https://www.pciconcursos.com.br/noticias/prefeitura-x" title="Prefeitura de Dourados - MS abre concurso com 120 vagas">Prefeitura de Dourados</a>
<div class="cb"><img data-src="https://cdn.pci.app.br/img/c/x.png"></div></div>
<div class="cc">MS</div>
<div class="cd">120 vagas até R$ 6.500,00<br><span>Fiscal / Agente<br><span>Médio / Superior</span></span></div>
<div class="ce"><span>04 a<br>13/12/2026</span></div></div>
<div class="na"><div class="ca"><a href="https://www.pciconcursos.com.br/noticias/unesp-y" title="Unesp - SP abre processo seletivo para professor substituto em Botucatu">Unesp - Universidade Estadual Paulista</a></div>
<div class="cc">SP</div>
<div class="cd">R$ 3.361,39<br><span><span>Superior</span></span></div>
<div class="ce"><span>20/01/2027</span></div></div>
<div class="ea"><div class="ca"><a href="https://www.pciconcursos.com.br/noticias/tj-z" title="TJ - MS abre concurso">TJ-MS - Tribunal de Justiça do Estado de Mato Grosso do Sul</a></div>
<div class="cc">MS</div><div class="cd">Cadastro de reserva<br><span><span>Superior</span></span></div><div class="ce"><span>10/12/2026</span></div></div>
<div class="na"><div class="ca"><a href="https://www.pciconcursos.com.br/noticias/nac" title="Banco Nacional abre concurso">Banco Nacional</a></div>
<div class="cc">&nbsp;</div><div class="cd">50 vagas até R$ 9.000,00</div><div class="ce"><span>15/12/2026</span></div></div>
</body></html>
HTML;

    public function test_extrai_e_geolocaliza_os_editais(): void
    {
        $itens = collect((new PciConcursos)->extrair(self::HTML))->keyBy('link');

        $dourados = $itens['https://www.pciconcursos.com.br/noticias/prefeitura-x'];
        $this->assertSame('MS', $dourados['uf']);
        $this->assertSame('Dourados', $dourados['cidade']);
        $this->assertFalse($dourados['aproximado']);
        $this->assertSame(120, $dourados['vagas_num']);
        $this->assertSame(6500.0, $dourados['salario_max']);
        $this->assertSame(['Médio', 'Superior'], $dourados['niveis']);
        $this->assertSame(['Fiscal', 'Agente'], $dourados['cargos']);
        $this->assertSame('2026-12-13', $dourados['prazo_fim']);
        $this->assertSame('concurso', $dourados['tipo']);

        $unesp = $itens['https://www.pciconcursos.com.br/noticias/unesp-y'];
        $this->assertSame('Botucatu', $unesp['cidade']);
        $this->assertSame('processo_seletivo', $unesp['tipo']);

        $tj = $itens['https://www.pciconcursos.com.br/noticias/tj-z'];
        $this->assertSame('Campo Grande', $tj['cidade']);
        $this->assertTrue($tj['aproximado']);
        $this->assertSame('Cadastro reserva', $tj['vagas']);

        $nac = $itens['https://www.pciconcursos.com.br/noticias/nac'];
        $this->assertTrue($nac['nacional']);
        $this->assertNull($nac['lat']);
    }

    public function test_tela_e_dados_com_cache(): void
    {
        config(['concursos.enabled' => true]);
        Cache::flush();
        Http::fake(['www.pciconcursos.com.br/*' => Http::response(self::HTML)]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('concursos.busca.index'))->assertOk()->assertSee('Editais abertos no Brasil');

        $dados = $this->actingAs($user)->getJson(route('concursos.busca.dados'))->assertOk()->json();
        $this->assertCount(4, $dados['itens']);   // mesmas 4 em todas as regiões: sem duplicar
        $this->actingAs($user)->getJson(route('concursos.busca.dados'))->assertOk();
        Http::assertSentCount(6);                  // segunda chamada veio do cache
    }
}
