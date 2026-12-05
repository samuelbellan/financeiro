# Brief para o Gemini — "Onde erro", parte de backend (E1.1, E1.3, E1.4, E1.5)

Plano completo: `docs/plano-onde-erro-flashcards.md`. Leia antes de começar.
Trabalhe na branch `feat/concursos-onde-erro-backend`, criada a partir de `main` (onde já está o `OndeErroGemini`). **Não mexa** em
`resources/views/concursos/material/livro.blade.php` nem em `app/Services/Concursos/OndeErroGemini.php`
(essas partes são do Claude).

## Contexto em 5 linhas
- Laravel. As questões do caderno de erros são `App\Models\Concursos\MaterialQuestao` (conexão `concursos_pgsql`, tabela `material_questoes`, com `capitulo_id` e `material_id`).
- Os flashcards com FSRS ficam na conexão **padrão**: tabelas `study_flashcard_decks`, `study_flashcards`, `study_flashcard_states`, `study_flashcard_reviews` (migração `database/migrations/2026_11_28_063000_create_study_flashcards_tables.php`). Agenda: `App\Services\FlashcardSrsService`. Fila e revisão: `App\Http\Controllers\Concursos\FlashcardsController`.
- Os cards do "Onde erro" entram nesse motor com `origem = 'onde_erro'`, **um deck por capítulo**.
- A questão e o card ficam em bancos diferentes: **sem foreign key** entre eles.
- Migrações do concursos ficam em `database/migrations/concursos/`. Rode **um arquivo por vez**: `php artisan migrate --path=database/migrations/concursos/<arquivo>.php --database=concursos_pgsql`.

## Contrato com o gerador (feito pelo Claude, já existe)

```php
// App\Services\Concursos\OndeErroGemini
/**
 * @param  list<array{id:int,frente:string}>  $existentes  cards que o capítulo já tem
 * @return ?list<array{
 *   tipo: 'basico'|'certo_errado',
 *   papel: 'nucleo'|'armadilha'|'distratora'|'ideia',
 *   letra: ?string,          // alternativa de origem (A–E) ou null
 *   frente: string,
 *   resposta: string,        // 'Certo' | 'Errado' | resposta curta
 *   verso: string,           // explicação (texto simples, pode ter **negrito**)
 *   dica: ?string,
 *   duplicado_de: ?int       // se preenchido, NÃO criar o card (o conceito já existe)
 * }>  null = Gemini falhou (não marcar a questão como gerada)
 */
public function gerar(MaterialQuestao $q, array $existentes = []): ?array;
```
Nos testes, use um fake: `$this->app->instance(OndeErroGemini::class, $mock)`.

## E1.1 Migrações
1. Conexão padrão, `database/migrations/2026_12_05_000001_add_onde_erro_to_study_flashcards.php`:
   - `study_flashcard_decks.material_capitulo_id` unsignedBigInteger nullable, indexada.
   - `study_flashcards.material_questao_id` unsignedBigInteger nullable, indexada; `papel` string(16) nullable; `letra` char(1) nullable.
2. Conexão concursos, `database/migrations/concursos/2026_12_05_000001_add_cards_gerados_em_to_material_questoes.php`:
   - `material_questoes.cards_gerados_em` timestamp nullable. Siga o padrão das outras migrações da pasta (`$connection = 'concursos_pgsql'`, `Schema::connection(...)`).
3. Acrescente `cards_gerados_em` aos casts de `MaterialQuestao` (`datetime`).

## E1.3 `App\Services\Concursos\OndeErroCartoes`
- `questoesQueEntram(int $capituloId): Collection` → questões do capítulo que **já tiveram erro**: estado `errando`/`revisando`, ou alguma `MaterialTentativa` com `acertou = false`, ou `resultado_tec` indicando erro (veja como `MaterialQuestao::estado()` lê isso).
- `pendentes(int $capituloId): Collection` → as de cima com `cards_gerados_em` nulo.
- `deckDoCapitulo(MaterialCapitulo $cap): object` → acha ou cria o deck com `slug = "onde-erro-cap-{id}"`, `origem = 'onde_erro'`, `material_capitulo_id = id`, `materia` = nome da disciplina do material (ou título do material, se não houver), `assunto` = título do capítulo.
- `gerarParaQuestao(MaterialQuestao $q, bool $refazer = false): int` (devolve quantos cards criou):
  1. Chama `OndeErroGemini::gerar($q, $existentes)`, onde `$existentes` são id+frente dos cards do deck **de outras questões**.
  2. `null` → devolve 0 e **não** preenche `cards_gerados_em`.
  3. Com `$refazer`: antes de gravar, apaga os cards dessa questão que **não têm** linha em `study_flashcard_reviews`. Os que já foram revisados ficam.
  4. Para cada card sem `duplicado_de`: upsert em `study_flashcards` com `external_key = "mq:{questao_id}:{n}"` (n = 1, 2, … pulando chaves que já existem), `deck_id`, `material_questao_id`, `tipo`, `papel`, `letra`, `frente`, `resposta`, `verso`, `dica`, `topico = papel`, `ordem`.
  5. Atualiza `cards_count` do deck e `cards_gerados_em = now()` na questão.
  6. Tudo da conexão padrão dentro de `DB::transaction`.
- `gerarPendentes(int $capituloId, ?int $limite = null): array{criados:int, questoes:int, falhas:int}`.

## E1.4 Comando `concursos:onde-erro`
`app/Console/Commands/OndeErroCommand.php`:
```
concursos:onde-erro {--material=} {--capitulo=} {--questao=} {--refazer} {--dry-run} {--limite=} {--pausa=4}
```
- Sem `--refazer`, só processa as pendentes. Com `--refazer`, processa todas que entram.
- `--dry-run` lista as questões e o que seria enviado, sem chamar o Gemini.
- `sleep(pausa)` entre questões (limite da API). Barra de progresso e resumo no fim (criados / questões / falhas).

## E1.5 Testes (`tests/Feature/ConcursosOndeErroTest.php`)
Siga o setup de `tests/Feature/ConcursosMaterialTest.php` para criar material, capítulo e questões no banco de concursos.
1. ME com tentativa errada; o fake devolve 3 cards → 3 linhas em `study_flashcards` com `origem` do deck = `onde_erro` e `cards_gerados_em` preenchido.
2. Fake devolve um card com `duplicado_de` → esse não é criado.
3. Fake devolve `null` → nada criado e `cards_gerados_em` continua nulo.
4. `--refazer` preserva o card que tem review e substitui o que não tem.
5. Questão que nunca foi errada não entra em `questoesQueEntram`.
6. Rodar duas vezes sem `--refazer` não duplica.

## Pronto quando
`php artisan test --filter=ConcursosOndeErro` passa, e `php artisan concursos:onde-erro --capitulo=<id> --dry-run`
lista as questões. Abra um PR para `main` com a descrição do que foi feito. Não faça merge.
