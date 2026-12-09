---
name: revisar-resumo
description: Confere no resumo (capítulo de teoria do app de concursos) as questões que o aluno errou ou marcou "📌 Faltou no resumo" numa bateria — se o resumo já cobre, só liga a questão ao trecho; se cobre pela metade, completa a seção; se não cobre, escreve a seção nova — e grava tudo com concursos:lacunas --aplicar. Use quando o usuário colar o prompt do botão "Revisar o resumo com estas questões", pedir "revisar o resumo", "fazer as lacunas", "escrever o que faltou no resumo" ou citar pedidos de material_lacunas.
---

# Revisar o resumo com as questões da bateria

No fim de uma bateria, o botão **📝 Revisar o resumo** registra em `material_lacunas` um pedido por questão:

- `tipo: "faltou"`: o aluno marcou "📌 Faltou no resumo". Ele acha que o assunto **não está** no resumo (pode ter deixado uma `nota` dizendo o quê).
- `tipo: "verificar"`: o aluno **errou**. O assunto pode já estar no resumo (ele só caiu na pegadinha) ou não. **Confira antes de escrever.**

O objetivo é enriquecer o resumo **sem inchar**: cada questão acaba ligada a um trecho do resumo (o grifo vira o selo "N questões" com a nota "✘ Q…"), e só se escreve texto novo quando falta mesmo.

## Limites

- **Arquivos que pode criar ou editar:** só `storage/concursos/revisao/*.json`, com as respostas.
- **Comandos permitidos:**
  - `php artisan concursos:lacunas --ids=<ids> --json`: os pedidos, com enunciado, alternativas, gabarito, a resposta do aluno, a nota e o comentário.
  - `php artisan concursos:lacunas --ler=<capitulo_id>`: o capítulo de teoria em texto, um bloco por linha. `#` é o título do capítulo, `##` é uma seção e `###` uma subseção.
  - `php artisan concursos:lacunas --aplicar=storage/concursos/revisao/<arquivo>.json`: grava no resumo. Ele faz o backup do capítulo sozinho, em `storage/espelho-drive/concursos/backups/revisao-resumo-<data>/`.
  - `python -I -X utf8 -c "import json,sys; json.load(open(sys.argv[1],encoding='utf-8'))" <arquivo>`: confere se o JSON é válido.
  - Ler a lei seca em `storage/espelho-drive/concursos/leis/` (os overrides ficam em `leis/overrides/`).
- **Proibido:** mudar código, migrations ou o banco por outro caminho (tinker, SQL); apagar ou reescrever texto que já está no resumo; `git commit`/`push`; discordar do gabarito; inventar artigo, súmula ou número.

## Passo a passo

1. Rode `php artisan concursos:lacunas --ids=<ids> --json`. Os pedidos vêm agrupados por capítulo de teoria (`capitulo_id`).
   - Pedidos com `capitulo_id: null` estão num caderno **sem resumo vinculado**. Não escreva nada para eles; liste-os no fim para o aluno vincular o caderno.
2. Para cada capítulo, rode `--ler=<capitulo_id>` **uma vez** e leia o capítulo inteiro.
3. Para cada pedido, descubra a regra que decide a questão (gabarito + comentário + lei seca) e escolha o desfecho:
   - **coberto**: o capítulo já traz essa regra, com o detalhe que a questão cobra. Não escreva nada; só aponte o `trecho` que responde a questão. É o desfecho mais comum para `verificar`.
   - **completado**: a seção do assunto existe, mas falta o detalhe cobrado (a exceção, o prazo, o inciso, a pegadinha). Acrescente um parágrafo curto ou um item de lista nessa seção.
   - **escrito**: o assunto não está no capítulo. Escreva uma seção nova. Junte numa seção só os pedidos do mesmo tema.
   - Para `faltou`, confira do mesmo jeito: se estiver lá, é `coberto`, e diga no relatório onde estava.
4. Escreva a resposta em `storage/concursos/revisao/revisao-<AAAA-MM-DD>-<HHMM>.json` (formato abaixo), confira se é JSON válido e rode `--aplicar`.
5. Se algum pedido for **RECUSADO**, o motivo vem na saída. O caso típico é um trecho que não foi achado. Corrija só esse pedido num arquivo novo e aplique de novo; os já aplicados não voltam.
6. No fim, mostre ao aluno uma tabela com Q (TEC), desfecho e onde ficou, mais a lista dos sem capítulo.

## Formato da resposta

```json
{
  "pedidos": [
    { "id": 12, "desfecho": "coberto",
      "trecho": "o autor do projeto básico não pode disputar a licitação",
      "por_que": "Art. 14, I: autor do projeto básico fica impedido, seja ou não servidor." },

    { "id": 13, "desfecho": "completado", "na_secao": "Impedimentos para licitar",
      "markdown": "- **Pegadinha:** o impedimento do autor do projeto vale mesmo que ele **não** seja servidor (art. 14, I).",
      "trecho": "o impedimento do autor do projeto vale mesmo que ele não seja servidor",
      "por_que": "Marquei C; o impedimento independe de ser servidor." },

    { "id": 14, "desfecho": "escrito", "depois_de": "texto literal do último bloco da seção anterior",
      "markdown": "## Estudo Técnico Preliminar (ETP)\n\nO ETP é ...\n\n- ...",
      "trecho": "O ETP é o documento constitutivo da primeira etapa do planejamento",
      "por_que": "...", "onde": "cap. 68 · Estudo Técnico Preliminar (ETP)" }
  ]
}
```

- `id`: o id do **pedido**, não o da questão.
- `desfecho`: `coberto`, `completado` ou `escrito`.
- `trecho` (obrigatório): o texto que será grifado e ligado à questão. Tem de estar dentro de **um só** parágrafo, título ou item de lista, copiado **literalmente** do `--ler` (no `coberto`) ou do seu `markdown` (nos outros), sem `**`, sem `- ` e sem `#`. Use a frase que responde a questão, não o título.
- `por_que`: uma frase com a regra que decide a questão e, se houver certeza, o dispositivo. Aparece na nota do grifo, embaixo de "✘ Q…".
- `markdown` (só em `completado` e `escrito`): `##` vira seção e `###` subseção (os mesmos níveis do `--ler`). Pode usar parágrafos, listas com `- `, tabelas com `|`, `**negrito**` e `*itálico*`. Uma linha em branco separa os blocos.
- Onde inserir o `markdown`:
  - `na_secao`: o título (ou parte dele) de uma seção que já existe. O texto entra no fim dessa seção, antes da próxima de mesmo nível. Use em `completado`.
  - `depois_de`: o texto (ou parte) de um bloco do `--ler`. Entra logo depois dele. Use em `escrito` para pôr a seção nova perto do assunto vizinho.
  - Sem nenhum dos dois, entra no fim do capítulo.
- `onde` (opcional): rótulo que o aluno vê no botão "✓ Já no resumo". Por padrão é `cap. <id> · <seção>`.
- `capitulo_id` (opcional): só quando o pedido claramente pertence a outro capítulo de teoria.

## Como escrever

- O resumo é para revisão rápida de concurso: frases curtas, a regra primeiro, depois a exceção e a pegadinha. Siga o tom e a estrutura das seções vizinhas do mesmo capítulo.
- Fundamente na lei seca (artigo, inciso, nome da lei). Quando a questão copia um dispositivo, transcreva o trecho essencial entre aspas. Só cite número de que tenha certeza.
- Não copie o comentário da questão; o resumo explica o tema, não a questão. A pegadinha da banca entra como um item **Pegadinha:** ou **Atenção:**.
- `completado`: no máximo 2–3 linhas. `escrito`: uma seção enxuta (regra, exceções, pegadinhas), e não um capítulo.
- Vários pedidos com o mesmo tema: uma seção só, e cada pedido aponta seu `trecho` dentro dela (pode ser o mesmo trecho).
