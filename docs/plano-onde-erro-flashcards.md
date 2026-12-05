# Plano — aba "Onde erro" (flashcards das questões erradas)

> 05/12/2026 · módulo concursos → Resumos (livro) · status: proposta

## Objetivo

Dentro de cada capítulo/assunto do livro de resumo (`/concursos/material/{material}/capitulos/{capitulo}`)
aparece uma aba nova **"✗ Onde erro"**, ao lado de *Resumo · PDF · Minhas anotações*. Nela ficam
flashcards gerados a partir das questões que errei naquele assunto, para treinar com repetição espaçada.
Uma questão pode virar **um ou vários cards**, e quem decide é o Gemini, seguindo as regras abaixo.

## O que já existe e vamos aproveitar

| Peça | Onde | Uso no plano |
|---|---|---|
| Questões do caderno de erros por capítulo | `MaterialQuestao` (`material_questoes`, conexão `concursos_pgsql`): `tipo` ME/CE, `enunciado`, `alternativas`, `gabarito`, `comentario`, `trechos_errados`, `meu_comentario`, `meu_verificacao`, `capitulo_id` | origem dos cards |
| Situação da questão | `MaterialQuestao::estado()` → `errando` / `revisando` / `dominado`, mais `MaterialTentativa` (resposta marcada) | decide quais questões entram e qual alternativa eu marquei |
| Motor de flashcards com FSRS | `study_flashcard_decks/cards/states/reviews`, `FlashcardSrsService`, `FlashcardsController` (`queue` já filtra por `deck_id` e `origem`) | agenda, revisão, métricas — **não criar outro motor** |
| Gemini | `GeminiService` e os serviços `ComentarioGemini`, `VerificacaoGemini`, `RaciocinioGemini` | gerar os cards |
| Abas do capítulo | `resources/views/concursos/material/livro.blade.php` (`.abas-aula`, `data-aba`) | nova aba |

**Decisão principal (recomendada):** os cards do "Onde erro" ficam no motor de flashcards que já existe,
com `origem = 'onde_erro'` e um deck por capítulo. Assim eles também aparecem em `/concursos/flashcards`,
entram nas métricas e usam o mesmo FSRS. A aba do capítulo é só uma "janela" filtrada para aquele deck.

## Regras para decidir quantos cards uma questão gera

O Gemini recebe a questão inteira e mais o *meu* erro (alternativa que marquei, `trechos_errados`,
`meu_comentario`, a verificação) e devolve de 1 a 4 cards. Regras do prompt:

1. **Certo/Errado (CE)** → normalmente **1 card**: frente = a afirmativa (ou reescrita enxuta), verso = Certo/Errado + o porquê em 1–3 linhas.
   Se a afirmativa junta duas ideias e o erro está só numa delas, gera **2 cards**, um para cada ideia.
2. **Múltipla escolha (ME)**:
   - **Card núcleo** (sempre): a pergunta reescrita *sem as alternativas*, verso = a resposta correta + fundamento.
   - **Card da armadilha** (quando houver tentativa errada): a alternativa que eu marquei vira um item "Certo ou errado?" → Errado, e por quê. É o card mais importante, porque é **onde eu erro**.
   - **Cards de distratoras com conteúdo**: outras alternativas erradas que testam regra real (prazo trocado, competência trocada, exceção) viram item C/E. Distratoras absurdas ficam de fora.
   - **"Assinale a INCORRETA"**: inverter. As alternativas *corretas* que trazem regras úteis viram afirmativas verdadeiras, e a incorreta vira o card da armadilha.
3. **Limite de 4 cards por questão.** Se faltar espaço, a prioridade é: armadilha > núcleo > distratoras.
4. **Sem duplicar**: o prompt recebe a frente dos cards que o capítulo já tem. Se o conceito já tem card, o Gemini responde `"duplicado_de": <id>` em vez de criar outro.
5. Cada card sai com `tipo` (`basico` | `certo_errado`), `frente`, `resposta` (C/E ou resposta curta), `verso`, `dica` (opcional),
   `papel` (`nucleo` | `armadilha` | `distratora` | `ideia`) e `letra` (alternativa de origem, quando houver).

Resposta em JSON com schema fixo (`responseMimeType: application/json`), validado antes de gravar.

## Quais questões entram

- Entram: questões do capítulo com estado `errando` ou `revisando`, ou que alguma vez tiveram tentativa errada / `resultado_tec` errado.
- Questão que vira `dominado` **mantém** os cards (eles seguem a agenda própria do FSRS). Dá para suspender pela aba.
- Questão nova errada (importação de caderno ou erro no Refazer) fica **pendente de geração** e a aba mostra "N questões erradas ainda sem cards · Gerar".

## Modelo de dados

Sem tabela nova de cards, só colunas para ligar ao livro (na conexão padrão, onde estão os `study_flashcard_*`):

- `study_flashcard_decks.material_capitulo_id` (nullable, indexado). O deck do "Onde erro" é 1 por capítulo, com `slug = onde-erro-cap-{id}`, `materia` = disciplina do material e `assunto` = título do capítulo.
- `study_flashcards.material_questao_id` (nullable, indexado; **sem FK**, porque a questão está em outro banco), mais `papel` (string 16) e `letra` (char 1, nullable).
- `external_key = "mq:{questao_id}:{n}"`: evita gerar duas vezes e permite regenerar uma questão.
- Controle de geração: coluna `cards_gerados_em` (timestamp, nullable) em `material_questoes` (migração no `concursos_pgsql`, **um arquivo por vez com `--database=concursos_pgsql`**).

## Etapas

### Etapa 1 — Dados e geração (backend)
1. Migrações acima (padrão + concursos, separadas).
2. `App\Services\Concursos\OndeErroGemini`: monta o prompt com a questão, meu erro e os cards existentes do capítulo; chama `GeminiService`; valida o JSON e devolve os cards.
3. `App\Services\Concursos\OndeErroCartoes`: `gerarParaQuestao(MaterialQuestao, bool $refazer=false)` cria/acha o deck do capítulo, grava os cards (upsert por `external_key`), atualiza `cards_count` e `cards_gerados_em`. Com `$refazer`, apaga os cards antigos da questão **sem histórico de revisão**; os que já foram revisados ficam.
4. Comando `concursos:onde-erro {--material=} {--capitulo=} {--questao=} {--refazer} {--dry-run}`, com pausa entre chamadas (o Gemini tem limite).
5. Testes: um JSON falso do Gemini → número certo de cards; regra "máx. 4"; duplicado não cria; regenerar preserva os cards que já foram revisados.

### Etapa 2 — Aba no capítulo (frontend)
1. Em `livro.blade.php`: botão `data-aba="onde-erro"` com contador (cards para hoje), mostrado só se o capítulo tem questões erradas.
2. Painel `#painel-onde-erro` com:
   - topo: "**N para hoje** · M cards · K questões" + botão **Treinar**, mais o aviso de pendentes com o botão **Gerar cards** (POST, roda as pendentes do capítulo);
   - lista de cards agrupada por questão (frente curta, papel, link "ver questão" → Refazer com `ids=`), com ações editar / excluir / suspender.
3. Modo treino dentro da aba: chama `GET /concursos/flashcards/queue?deck_id=…`, mostra a frente, toca para virar e dá nota (botões do `FlashcardsController@review`). Se der, reaproveitar o JS de `flashcards/index.blade.php` extraído para um parcial ou módulo.
4. Rotas novas (no grupo `concursos.material.*`):
   `GET  /material/capitulos/{capitulo}/onde-erro` (JSON: deck, cards, pendentes),
   `POST /material/capitulos/{capitulo}/onde-erro/gerar`,
   `PATCH|DELETE /material/onde-erro/cards/{card}`.
5. Funcionar no tablet: largura fixa como na questão, a caneta (`pena.js`) **não** entra no card, e os botões têm alvo grande.

### Etapa 3 — Automação e acabamento
1. Ao registrar uma tentativa errada (`MaterialQuestao::registrarResposta`) ou importar um caderno: marcar a questão como pendente (`cards_gerados_em = null`). A geração roda no agendador (a cada hora, junto do backup) ou ao abrir a aba.
2. Em `/concursos/flashcards`: filtro "Onde erro" (já existe filtro por `origem`) e o nome do capítulo no card.
3. Na impressão do livro (`imprimir`): seção opcional "Onde erro" com os cards em lista.

## O que delegar ao Gemini (agente de código)

Pacotes com começo e fim claros e pouco acoplamento com decisões de UX:

| Pacote | Quem | Por quê |
|---|---|---|
| E1.1 migrações + E1.4 comando + E1.5 testes | **Gemini** | mecânico, a especificação está acima |
| E1.2 prompt/schema do `OndeErroGemini` | **Claude** (ou revisão do Claude) | é a parte que decide a qualidade dos cards; precisa testar com questões reais do DTRIB |
| E1.3 `OndeErroCartoes` | Gemini | CRUD + upsert |
| E2 aba e modo treino | **Claude** | mexe no `livro.blade.php` (grande, cheio de detalhes: caneta, foco, acompanhar PC⇄tablet) |
| E3.2 / E3.3 | Gemini | pequenos e isolados |

Ordem: E1.1 → (E1.2 ‖ E1.3) → E1.4/E1.5 → E2 → E3. O Gemini trabalha em branch própria (`feat/concursos-onde-erro-backend`)
e o Claude revisa antes do merge.

## Critérios de pronto

- Num capítulo com questões erradas, a aba "Onde erro" mostra cards e treina com o FSRS.
- Uma ME que errei gera pelo menos o card núcleo e o card da armadilha (a alternativa que marquei).
- Uma CE simples gera 1 card.
- Regerar não duplica e não apaga o histórico.
- Os cards aparecem também em `/concursos/flashcards` com o filtro "Onde erro".

## Decidido (05/12)

1. Os cards entram **direto** no treino; dá para editar, excluir ou suspender na aba.
2. Entram todas as questões que **já tiveram erro**, inclusive as que hoje estão dominadas.
3. Limite de **4 cards por questão**.

## Andamento

- [x] E1.2 `OndeErroGemini` (prompt, schema e validação) + `tests/Unit/OndeErroGeminiTest.php`. Testado em 5 questões reais (DTRIB, contabilidade): ~3 s por questão.
  O código força a "armadilha" a ser a alternativa marcada e aplica o limite por prioridade.
- [x] E1.1 / E1.3 / E1.4 / E1.5: feito pelo Gemini (PR #77), revisado.
- [x] E2 aba no capítulo (`OndeErroController`, `livro/onde-erro.js`): lista, gerar, editar/suspender/excluir e treino C/E com FSRS. Na aba, os atalhos do livro (e, ← →) ficam desligados.
- [x] E3: ao errar no app (Refazer e entrega de teste) os cards saem em segundo plano (`php artisan concursos:onde-erro --ids=…`, log em storage/logs/onde-erro.log; até 15 por vez, trava por questão); filtro "Onde erro" em /concursos/flashcards; cards opcionais na impressão (`?onde_erro=1`). Questões erradas só no TEC continuam pelo botão "Gerar cards" da aba (são ~2.456).
- [x] Vínculo diário → teoria (`material_capitulos.teoria_id`, `OndeErroVinculos`): a aba do capítulo de teoria junta os capítulos do diário de erros vinculados. Sugestão por TF-IDF do título do capítulo do diário no texto das teorias do livro (a melhor teoria leva); o aluno confirma no seletor "🔗 Vincular capítulos do diário".
