@extends('concursos.layout')

@section('title', 'Comentários em lote')

@section('css')
    @include('concursos.material._estilo')
    .wrap { max-width: 900px; }
    .numeros { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin: 8px 0 24px; }
    .numero { border: 1px solid var(--line); border-radius: 12px; padding: 14px 16px; background: var(--card); }
    .numero b { display: block; font-size: 28px; line-height: 1.1; }
    .numero span { color: var(--muted); font-size: 13px; }
    .bloco { border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; background: var(--card); margin-bottom: 16px; }
    .bloco h2 { font-size: 17px; margin: 0 0 6px; }
    .bloco form { display: inline-flex; gap: 8px; align-items: center; margin: 8px 8px 0 0; }
    .bloco input[type=number] { width: 70px; border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 8px; padding: 6px 8px; font: inherit; }
    .frase { display: flex; gap: 8px; align-items: center; margin-top: 12px; }
    .frase code { flex: 1; padding: 8px 10px; border-radius: 8px; background: var(--bg); border: 1px solid var(--line); font-size: 13.5px; }
    table.cota { border-collapse: collapse; width: 100%; font-size: 13.5px; margin-top: 8px; }
    table.cota td, table.cota th { text-align: left; padding: 5px 8px; border-bottom: 1px solid var(--line); }
    .ok { color: #2f9e44; } .acabou { color: #d9480f; }
@endsection

@section('content')
<div class="cabeca"><h1>Comentários em lote</h1></div>
<p class="muted small">Comentário e trechos errados das questões que ainda não têm, sem esperar você responder. Primeiro as que você já respondeu, depois as da revisão, depois o resto. O que já tem comentário nunca é trocado.</p>

<div class="numeros">
    <div class="numero"><b>{{ number_format($contagem['comentario'], 0, ',', '.') }}</b><span>sem comentário</span></div>
    <div class="numero"><b>{{ number_format($contagem['trechos'], 0, ',', '.') }}</b><span>sem trechos errados</span></div>
    <div class="numero"><b>{{ $arquivos['lotes'] }}</b><span>lotes abertos no Antigravity</span></div>
    <div class="numero"><b>{{ $arquivos['respostas'] }}</b><span>respostas para importar</span></div>
</div>

<section class="bloco">
    <h2>Pelo Antigravity</h2>
    <p class="muted small">Gera lotes de 25 questões em <code>{{ $pasta }}\lotes</code>. No Antigravity, aberto nesta pasta do projeto, cole a frase abaixo: ele escreve as respostas e importa sozinho. Se ele não importar, use o botão "Importar respostas".</p>
    <form method="POST" action="{{ route('concursos.material.preparo.exportar') }}">
        @csrf
        <input type="number" name="lotes" value="10" min="1" max="100" aria-label="Quantos lotes"> lotes
        <button class="btn main" type="submit">Preparar lotes para o Antigravity</button>
    </form>
    <form method="POST" action="{{ route('concursos.material.preparo.importar') }}">
        @csrf
        <button class="btn" type="submit" @disabled(!$arquivos['respostas'])>Importar respostas ({{ $arquivos['respostas'] }})</button>
    </form>
    <div class="frase">
        <code id="frase">Use a skill comentarios-pendentes: responda todos os lotes abertos em storage/concursos/preparo/lotes e importe.</code>
        <button class="btn mini" type="button" onclick="navigator.clipboard.writeText(document.getElementById('frase').textContent).then(() => { this.textContent = 'Copiado' })">Copiar</button>
    </div>
</section>

<section class="bloco">
    <h2>Pela API do Gemini (de madrugada)</h2>
    <p class="muted small">Todo dia à 01:00 o PC gera o que der com os modelos Lite (500 por dia em cada chave), até a cota acabar ou dar 07:00. Os Flash ficam livres para quando você está respondendo. Questões que estão num lote do Antigravity ficam de fora.</p>
    @if ($ultima)
        <p class="small">Última rodada ({{ \Carbon\Carbon::parse($ultima['em'])->format('d/m H:i') }}): {{ $ultima['comentarios'] }} comentários, {{ $ultima['trechos'] }} trechos, {{ $ultima['falhas'] }} falhas; parou porque {{ $ultima['motivo'] }}.</p>
    @endif
    <form method="POST" action="{{ route('concursos.material.preparo.api') }}">
        @csrf
        <button class="btn" type="submit" @disabled($rodando)>{{ $rodando ? 'Rodando agora…' : 'Rodar agora' }}</button>
    </form>
    <table class="cota">
        <thead><tr><th>Modelo</th><th>Chave</th><th>Cota hoje</th></tr></thead>
        <tbody>
        @foreach ($cota as $c)
            <tr><td>{{ $c['modelo'] }}</td><td>{{ $c['chave'] }}</td><td class="{{ $c['esgotado'] ? 'acabou' : 'ok' }}">{{ $c['esgotado'] ? 'acabou' : 'disponível' }}</td></tr>
        @endforeach
        </tbody>
    </table>
</section>
@endsection
