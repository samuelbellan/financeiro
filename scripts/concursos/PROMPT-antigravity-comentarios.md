# Prompt para o Antigravity — comentários e trechos errados das questões

Cole no Antigravity, com a pasta do projeto `financeiro` aberta. Ele usa a skill
`.agents/skills/comentarios-pendentes` (regras completas e formato do JSON).

---

Use a skill **comentarios-pendentes** (`.agents/skills/comentarios-pendentes/SKILL.md`). Leia a skill inteira antes de começar e siga os limites dela à risca.

**Objetivo:** adiantar o comentário e os trechos errados das questões do meu app de concursos que ainda não têm, para eu estudar com o comentário pronto. Qualidade vale mais que velocidade: um comentário errado fica salvo e me ensina errado.

**Como trabalhar:**
1. Rode `php artisan concursos:preparo-lotes --situacao`. Se não houver lote aberto, gere com `php artisan concursos:preparo-lotes --lotes=10`.
2. Responda os lotes abertos em `storage/concursos/preparo/lotes/`, **um de cada vez, em ordem**, gravando a resposta em `storage/concursos/preparo/respostas/` com o mesmo nome.
3. Em cada questão, faça só o que está em `fazer`. Siga o `roteiro_comentario` da própria questão e as regras da skill.
4. Antes de gravar cada lote, revise todas as questões dele:
   - a linha **Gabarito** do comentário é igual ao `gabarito` do lote (nunca discorde da banca);
   - todo artigo, súmula ou tema citado existe e diz o que você afirmou; se tiver qualquer dúvida sobre o número, tire o número e descreva a regra;
   - cada `trechos` foi copiado letra por letra da alternativa (ou do item, em Certo/Errado);
   - há um item para cada letra de `erradas`, e a `corrigida` ficou de fato correta;
   - o JSON é válido (confira com o comando de Python da skill).
5. A cada 5 lotes, rode `php artisan concursos:preparo-lotes --importar` e confira se o número de comentários e trechos importados bate com o que você escreveu. Se algum arquivo for recusado, corrija só ele e importe de novo.
6. Quando os lotes abertos acabarem, gere mais 10 e continue.

**Pare e me avise** se:
- uma questão estiver ilegível, sem alternativas ou com gabarito que parece trocado (deixe a questão fora da resposta e anote o `id`);
- a mesma recusa na importação se repetir duas vezes;
- eu mandar parar.

**Não faça:** mudar código, banco (fora do `--importar`), migrations ou os arquivos de `lotes/`; `git commit`/`push`; copiar comentário de professor; inventar artigo, súmula, número ou jurisprudência.

**No fim de cada sessão**, me diga: quantos lotes respondeu, quantos comentários e trechos foram importados, os `id`s que deixou de fora e por quê, e quanto ainda falta (`--situacao`).
