---
name: o-que-cai
description: Monta a aba "O que realmente cai" de um capítulo do resumo a partir de PDF(s) de questões de prova — importa as questões no app (com as tabelas em imagem), conta a incidência por tema, escreve regra/macete/pegadinhas, liga cada tema às suas questões ("Fazer as N questões") e escreve um exemplo resolvido passo a passo por tema. Use quando o usuário mandar um PDF de caderno/aula de questões de um assunto e pedir "o que cai", "análise de incidência", "atualizar o que cai de <assunto>" ou "fazer a aba o que cai".
---

# Aba "O que realmente cai" a partir de um PDF de questões

Resultado esperado no capítulo: ranking de temas por incidência, botão **▶ Fazer as N questões** em cada tema e no topo, **exemplo resolvido passo a passo** em cada tema, pegadinhas, estilo das bancas. Modelo pronto: `storage/concursos/o-que-cai/ctbga/cpc48/analise.json` (CPC 48, 133 questões) — **leia antes de escrever o seu**.

## Limites

- **Arquivos que pode criar/editar:** só dentro de `storage/concursos/o-que-cai/<slug>/<assunto>/`.
- **Comandos permitidos:**
  - `python -I -X utf8 scripts/concursos/pdf_questoes.py "<pdf>" storage/concursos/o-que-cai/<slug>/<assunto>`
  - `php artisan concursos:importar-questoes-pdf <pasta>/questoes.json --material=<slug> --capitulo="<título exato>" --secao=<chave> --prefixo=<prefixo>` (e `--atualizar` só se o usuário pedir para reler o PDF)
  - `php artisan concursos:importar-o-que-cai <pasta>/analise.json`
  - `php artisan tinker --execute="..."` **só para ler** (achar slug/título do capítulo, conferir chaves). Nunca gravar pelo tinker.
  - `python -X utf8 -c "..."` para conferir contas.
- **Proibido:** mudar código, migrations ou o `.md` do resumo; `git commit`/`push`; copiar comentário de professor ou texto de aula (escreva com suas palavras); inventar banca, ano, artigo ou número que não esteja na questão.

## Passo 1 — Descobrir onde gravar

1. Pergunte (ou deduza da conversa) a **matéria** e o **assunto**. Liste os capítulos:
   `php artisan tinker --execute="echo App\Models\Concursos\Material::where('slug','<slug>')->first()->capitulos()->orderBy('ordem')->get(['id','titulo'])->toJson(JSON_UNESCAPED_UNICODE);"`
   Slugs: `ctbga` Contabilidade, `dtrib` Tributário, `aud` Auditoria, `dadm`, `dcon`, `demp`, `dciv`, `dpen`, `port`, `rlog`, `mfin`… (`Material::pluck('titulo','slug')` lista todos).
2. Escolha: `<assunto>` = pasta curta (`cpc48`, `execucao-fiscal`); `--secao` = `t` + assunto (`tcpc48`); `--prefixo` = 3–4 letras únicas no material (`cpc`, `ef`). Confira que o prefixo não existe: `MaterialQuestao::where('material_id',X)->where('chave','like','cpc%')->count()` deve dar 0.

## Passo 2 — Ler o PDF e importar as questões

1. `python -I -X utf8 scripts/concursos/pdf_questoes.py "<pdf>" storage/concursos/o-que-cai/<slug>/<assunto>`
   - Gera `questoes.json`, `img/` (tabelas) e `lista.txt` (uma linha por questão).
   - Confira o resumo: **todas com gabarito?** Se o script reclamar de gabarito, peça ao usuário o PDF exportado **com as respostas no fim**.
   - Avisos `tabela veio como texto corrido` = a tabela está no enunciado em uma linha só; a questão funciona, só fica feia. Anote para o relatório final.
2. `php artisan concursos:importar-questoes-pdf storage/concursos/o-que-cai/<slug>/<assunto>/questoes.json --material=<slug> --capitulo="<título>" --secao=<secao> --prefixo=<prefixo>`
   - Chave de cada questão = `<prefixo><nº do caderno com 3 dígitos>` (Q7 → `cpc007`). É isso que você vai citar no JSON.
   - Se o PDF for uma **aula com questões comentadas** (sem "Respostas:" no fim), não importe: use só para a análise e deixe os exemplos como texto.

## Passo 3 — Classificar por tema (o coração do trabalho)

1. Leia `lista.txt` inteiro (e o enunciado completo em `questoes.json` quando a linha não bastar; para tabela em imagem, abra o arquivo em `img/`).
2. Agrupe em **6 a 10 temas** com nome que diga o que a banca pede (ex.: "Tabela de aplicações: saldo no balanço e efeito no resultado", não "Mensuração"). Uma questão pode estar em mais de um tema.
3. Separe as **fora do assunto** (caderno às vezes traz questão de outra matéria) e as de **norma revogada** (gabarito que hoje estaria errado).
4. Monte a lista `questoes` de cada tema com as chaves. `qtd` = tamanho dessa lista. Confira que toda questão do assunto caiu em pelo menos um tema.

## Passo 4 — Escrever `analise.json`

Arquivo: `storage/concursos/o-que-cai/<slug>/<assunto>/analise.json`. Formato (copie a estrutura do modelo do CPC 48):

```json
{
  "material": "<slug>", "fonte": "<assunto>", "fonte_titulo": "Caderno <nome> (N questões)",
  "partes": [{
    "capitulo": "<título exato do capítulo>", "titulo": "<nome curto do assunto>", "norma": "CPC 48", "total": 133,
    "em_uma_frase": "Como a banca cobra o assunto, em 2 frases, com o tema campeão e a banca dominante.",
    "questoes": ["cpc001", "... todas as importadas ..."],
    "fora_do_assunto": "N das M questões não são do assunto (…): Q3, Q5…",
    "temas": [{
      "titulo": "…", "qtd": 48, "questoes": ["cpc002", "cpc007"],
      "regra": "Regra em markdown curto: **negrito** no decisivo, \n para quebrar linha.",
      "macete": "Uma linha.",
      "como_cai": ["Formato da pergunta (banca/ano).", "Alternativa-armadilha típica."],
      "exemplos": [{"rotulo": "FCC/SEFAZ-PI 2025", "chaves": ["cpc122"]}],
      "resolvido": {
        "chave": "cpc122", "rotulo": "FCC/SEFAZ-PI 2025",
        "enunciado": "Os dados da questão resumidos, com **os números que importam**.",
        "passos": ["**Passo 1 — …:** conta com o resultado em **negrito**.", "**Passo 2 — …**"],
        "resposta": "Letra **B** (R$ 7.368.000). De onde saem as alternativas erradas: …"
      }
    }],
    "pegadinhas": [{"errado": "O que a banca escreve", "certo": "O que a norma diz", "fonte": "FCC/TRT-15 2025"}],
    "bancas": [{"banca": "FCC (51)", "estilo": "…"}],
    "desatualizadas": ["CESPE/BASA 2006 — por que o gabarito não vale mais."]
  }]
}
```

Regras do **exemplo resolvido** (um por tema; nos temas de conta é obrigatório):
- Use uma questão **real do caderno** (`chave`) — de preferência recente e da banca que mais cobra o tema.
- **Confira cada conta com `python -X utf8 -c`** antes de escrever. A resposta final **tem que bater com o `gabarito` da questão em `questoes.json`**; se não bater, o erro é seu — refaça ou troque de questão.
- Passos curtos, na ordem em que o aluno faria na prova; diga **por que** cada número entra ou não entra (ex.: "o valor justo do CA é ignorado").
- Em `resposta`, explique de que conta errada sai pelo menos uma alternativa-armadilha (confira essa conta também).
- Nos temas de teoria, o "resolvido" é o raciocínio de 2–3 passos que elimina as alternativas.
- Rótulo de exemplo: `Banca/Órgão Ano`, tirado do cabeçalho da questão (`origem`). Sem banca no cabeçalho → `Qnn ano`.

## Passo 5 — Importar e conferir

1. `php artisan concursos:importar-o-que-cai storage/concursos/o-que-cai/<slug>/<assunto>/analise.json`
2. Não pode sair aviso `chave(s) sem questão no material` nem `exemplo resolvido sem passos`. Se sair, corrija o JSON e importe de novo (reimportar a mesma `fonte` substitui só ela).
3. Relate ao usuário: nº de questões importadas, temas com contagem, quais exemplos resolvidos escreveu (questão + resposta), questões fora do assunto/desatualizadas e os avisos de tabela em texto corrido. A aba fica em `/concursos/material/<id>/capitulos/<id>#cai`.

## Mais de um PDF do mesmo assunto

Cada PDF vira uma pasta/`fonte` própria (`cpc48`, `cpc48-aula36`) com prefixo de chave diferente — ou some tudo numa análise só, citando chaves dos dois. Questão repetida entre PDFs: conte uma vez.
