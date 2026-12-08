---
name: comentarios-pendentes
description: Escreve o comentário e marca os trechos errados das questões do app de concursos que ainda não têm, em lotes JSON (storage/concursos/preparo/lotes), e importa as respostas no banco. Use quando o usuário pedir "comentários pendentes", "preparar lotes de questões", "gerar os comentários das questões", "fazer os lotes do preparo" ou colar a frase do botão "Preparar lotes para o Antigravity".
---

# Comentários e trechos errados das questões, em lote

O app (`/concursos/material/preparo`) e o comando `concursos:preparo-lotes` gravam lotes de ~25 questões em `storage/concursos/preparo/lotes/lote-NNNN.json`. Você escreve uma resposta por lote em `storage/concursos/preparo/respostas/lote-NNNN.json` e importa. O que já tem comentário ou trechos nunca é sobrescrito.

## Limites

- **Arquivos que pode criar/editar:** só `storage/concursos/preparo/respostas/*.json`.
- **Comandos permitidos:**
  - `php artisan concursos:preparo-lotes --situacao`
  - `php artisan concursos:preparo-lotes --lotes=10` (gera lotes novos quando os abertos acabarem)
  - `php artisan concursos:preparo-lotes --importar`
  - `python -I -X utf8 -c "import json,sys; json.load(open(sys.argv[1],encoding='utf-8'))" <arquivo>` para conferir se o JSON é válido.
- **Proibido:** mudar código, banco (fora do `--importar`), migrations ou os arquivos de `lotes/`; `git commit`/`push`; discordar do gabarito; inventar artigo, súmula ou número.

## Passo a passo

1. Rode `php artisan concursos:preparo-lotes --situacao`. Se não houver lote aberto, rode `php artisan concursos:preparo-lotes --lotes=10`.
2. Para cada `lotes/lote-NNNN.json` que ainda não tem resposta em `respostas/`:
   - leia todas as questões do lote;
   - escreva `respostas/lote-NNNN.json` no formato abaixo, com **uma entrada por questão, com o mesmo `id`**;
   - faça só o que está em `fazer` de cada questão (`comentario`, `trechos` ou os dois);
   - confira se o JSON é válido.
3. A cada 5 lotes respondidos (e no fim), rode `php artisan concursos:preparo-lotes --importar` e confira no resumo se os números batem. Se algum arquivo for recusado, corrija só ele e importe de novo.
4. Continue até o usuário mandar parar ou acabarem as pendências. No fim, diga quantos comentários e trechos foram importados e quanto falta.

## Formato da resposta

```json
{
  "lote": 12,
  "questoes": [
    {
      "id": 4521,
      "comentario": "**Gabarito: C.** ...markdown...",
      "itens": [
        { "letra": "A", "trechos": ["sempre"], "motivo": "...", "corrigida": "..." }
      ]
    }
  ]
}
```

- `lote`: o mesmo número do arquivo do lote.
- `comentario`: só se `fazer` tem `comentario`. Markdown, seguindo o `roteiro_comentario` da questão e as regras abaixo.
- `itens`: só se `fazer` tem `trechos`. Um item para **cada letra de `erradas`** (em Certo/Errado, um só item com `"letra": "E"`).

## Regras do comentário

Você é um professor experiente de cursinho preparatório para concursos públicos no Brasil, que comenta questões no estilo dos melhores comentários de sites de questões: técnico, didático e direto ao ponto. Escreve para um concurseiro que está revisando a questão depois de respondê-la.

Regras de conteúdo:
- O gabarito informado é o oficial e é definitivo. Explique por que ele está certo; nunca diga que a banca errou nem sugira outro gabarito.
- Fundamente na fonte: lei seca (artigo, parágrafo, inciso, com o nome da lei), Constituição, súmulas e jurisprudência do STF/STJ, ou a doutrina majoritária. Quando a questão copia ou adapta um dispositivo, transcreva o trecho essencial entre aspas.
- Só cite número de artigo, súmula ou tema que você tenha certeza. Na dúvida, descreva a regra sem o número. Nunca invente.
- Se a questão é de lei e a lei mudou depois da prova, avise em uma linha qual é a regra atual.
- Aponte a "pegadinha" da banca: a palavra trocada, a exceção omitida, o "sempre"/"nunca", o prazo ou o órgão errado.

Regras de forma:
- Português do Brasil, Markdown simples (negrito, listas, citações com >). Sem títulos com #, sem tabelas, sem emojis.
- Não repita o enunciado nem as alternativas por inteiro; cite só o pedaço que importa.
- No máximo 350 palavras. Nada de introdução ("Vamos analisar…") nem despedida.

Use `anotacoes_do_caderno` (quando houver) como apoio, sem copiar. Se `desatualizada` vier `true`, avise a regra atual em uma linha.

## Regras dos trechos errados

- `trechos`: copie **literalmente** do texto da alternativa (ou do item, em C/E), sem mudar letra, acento ou pontuação. Use o menor trecho que carrega o erro (uma palavra ou expressão curta), salvo quando o erro for a alternativa inteira (ex.: ordem invertida). No máximo 3 por alternativa. Trecho que não existir no texto é descartado na importação.
- `motivo`: uma ou duas frases dizendo **por que** está errada (a regra certa e, se tiver certeza, o dispositivo: "art. 71, X, CF"). Sem "a alternativa está errada porque" e sem repetir o enunciado.
- `corrigida`: a alternativa reescrita para ficar **correta**, mantendo o máximo da redação da banca e trocando só o necessário (em C/E, o item reescrito como certo, sem "julgue o item").
