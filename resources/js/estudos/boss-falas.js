// Falas dos bosses da Jornada, por número. Cada boss tem um lema (lore) e quatro grupos de falas:
//  - provoca: vida cheia, quando você toca nele ou ele te encara
//  - ferido: já levou golpes (metade da vida ou menos)
//  - quase: falta um golpe
//  - derrota: a fala do nocaute
// Os vilões misturam fantasia com o que atrapalha o estudo para concurso.

export const BOSS_FALAS = {
    1: { lore: 'Emboscada entre as raízes.', provoca: ['Você nem me viu chegar. Igual ao edital.', 'Na floresta, quem para de andar vira presa.', 'Mais um que acha que meia hora por dia basta.'], ferido: ['Hm. Você tem pernas, afinal.', 'Essas flechas eram para outro…'], quase: ['Se eu cair, outros virão!', 'Só mais um passo e você me alcança… se conseguir.'], derrota: ['A trilha… é sua.'] },
    2: { lore: 'Uiva para quem dorme cedo demais.', provoca: ['Grrr… sinto cheiro de soneca.', 'Eu devoro tardes inteiras.', 'Um cochilo de vinte minutos. Só isso. Confia.'], ferido: ['Auuu… isso doeu.', 'Você ainda está acordado?'], quase: ['A matilha vai vingar o alfa!'], derrota: ['…cainn.'] },
    3: { lore: 'Força bruta, nenhum método.', provoca: ['ORC NÃO LÊ. ORC ESMAGA.', 'Pra que resumo? Decora tudo!', 'Você contra mim? Hahaha!'], ferido: ['Orc… sente… dor?', 'GRRAAH! Para de estudar!'], quase: ['Orc… cansado…'], derrota: ['Orc… devia ter… feito revisão…'] },
    4: { lore: 'Põe fogo nas suas anotações.', provoca: ['Hihihi! Queimei seu marca-texto!', 'Olha que bonita essa notificação brilhando!', 'Fogo! Fogo no resumo!'], ferido: ['Ai! Ai! Minha barba!', 'Não vale! Você trouxe extintor!'], quase: ['Tá bom, tá bom, eu paro!'], derrota: ['Pfff… apagou.'] },
    5: { lore: 'Prende o tempo em teias de rolagem.', provoca: ['Só mais um vídeo… só mais um…', 'Minha teia é feita de abas abertas.', 'Venha, a rede é confortável.'], ferido: ['Você cortou meus fios!', 'Como você escapou do feed?'], quase: ['Minhas filhas… vão te pegar…'], derrota: ['A teia… se desfaz…'] },
    6: { lore: 'Juramento quebrado, aço intacto.', provoca: ['Prometi estudar amanhã. Todo dia.', 'Meu escudo é a desculpa perfeita.', 'Ajoelhe-se diante da procrastinação.'], ferido: ['Uma fenda na armadura…', 'Você mantém a palavra. Raro.'], quase: ['Meu juramento… pesa…'], derrota: ['Que o aço descanse.'] },
    7: { lore: 'Ruína que aprendeu a andar.', provoca: ['EU. SOU. A. MATÉRIA. ACUMULADA.', 'Cada pedra é um capítulo que você pulou.', 'Pesado demais para você.'], ferido: ['RACHADURA. DETECTADA.', 'Você remove pedra por pedra…'], quase: ['ESTRUTURA… INSTÁVEL…'], derrota: ['…cascalho.'] },
    8: { lore: 'Ressuscita o que você esqueceu.', provoca: ['Lembra daquela lei? Nem eu deixo você lembrar.', 'Esquecer é natural. Eu só ajudo.', 'Erga-se, matéria esquecida!'], ferido: ['Você… revisou?!', 'Meus mortos estão sendo lembrados!'], quase: ['A curva do esquecimento… me abandona…'], derrota: ['Eu… serei lembrado…?'] },
    9: { lore: 'Três cabeças, três matérias ao mesmo tempo.', provoca: ['Estude tudo junto! Ao mesmo tempo! Sem foco!', 'Leão, bode, serpente: escolha uma. Não consegue?', 'Multitarefa é meu nome.'], ferido: ['Uma cabeça a menos para te distrair.', 'Foco? Que arma é essa?'], quase: ['Só sobrou… a serpente…'], derrota: ['Uma coisa de cada vez… entendi.'] },
    10: { lore: 'Mora no fundo da preguiça.', provoca: ['Ugh… fica aqui… no escuro… quentinho…', 'Troll não sai da caverna. Nem você.', 'Amanhã. Amanhã você começa.'], ferido: ['Luz! Muita luz!', 'Por que você levantou?!'], quase: ['Troll… vira… pedra…'], derrota: ['…zzz.'] },
    11: { lore: 'O fantasma da reprovação passada.', provoca: ['Lembra da última prova? Eu lembro.', 'Você vai falhar de novo…', 'Uuuuh… nota de corte…'], ferido: ['Você não tem mais medo de mim?', 'O passado não te prende mais…'], quase: ['Eu… me desfaço…'], derrota: ['Que finalmente… você passe.'] },
    12: { lore: 'Queima de ansiedade antes da prova.', provoca: ['Sinta o calor da véspera!', 'Seu coração acelera? Sou eu.', 'Tudo arde! Nada fica!'], ferido: ['Respirar fundo não vale!', 'Você está… calmo?!'], quase: ['Minhas chamas… baixam…'], derrota: ['Fffsss… brasa.'] },
    13: { lore: 'Corte uma dúvida, nascem duas.', provoca: ['Dúvida? Tenho cinco!', 'Cada questão errada me dá outra cabeça.', 'Afunde no pântano das alternativas.'], ferido: ['Você está lendo os comentários!', 'Minhas cabeças… não crescem mais!'], quase: ['A última cabeça… é a mais teimosa.'], derrota: ['Glub… glub…'] },
    14: { lore: 'Vê de cima e julga cada erro.', provoca: ['Do alto, vejo todas as suas lacunas.', 'Você voa baixo demais.', 'Cuidado com as pegadinhas da banca!'], ferido: ['Uma pena a menos…', 'Você enxerga longe agora.'], quase: ['Minhas asas… cedem…'], derrota: ['O céu… é seu.'] },
    15: { lore: 'Comanda o exército dos concorrentes.', provoca: ['Milhares disputam a SUA vaga!', 'Meu exército estuda enquanto você dorme.', 'Renda-se, candidato!'], ferido: ['Meus soldados estão desertando!', 'Você estuda mais que eles?!'], quase: ['Retirada! RETIRADA!'], derrota: ['A vaga… é sua.'] },
    16: { lore: 'Engrenagens da rotina sem pausa.', provoca: ['TRABALHO. CASA. SEM. TEMPO.', 'Vapor demais, horas de menos.', 'A máquina não para para você estudar.'], ferido: ['ENGRENAGEM… SOLTA…', 'Você encaixou estudo na rotina?!'], quase: ['PRESSÃO… CRÍTICA…'], derrota: ['…clank.'] },
    17: { lore: 'Guarda os detalhes que caem na prova.', provoca: ['Os incisos… os prazos… os parágrafos…', 'Decorar? Hahaha, impossível.', 'Minha magia verde apaga artigos.'], ferido: ['Você sabe o inciso III?!', 'Minha filactéria… treme!'], quase: ['O detalhe… era você…'], derrota: ['Esmeralda… sem brilho…'] },
    18: { lore: 'Engole a semana inteira sem você ver.', provoca: ['Segunda? Já é sexta.', 'Eu devoro dias inteiros.', 'O deserto do tempo perdido é infinito.'], ferido: ['Você contou as horas!', 'A areia… para de escorrer…'], quase: ['Volto para as dunas…'], derrota: ['Sssshhhh…'] },
    19: { lore: 'Guarda o tesouro da aprovação.', provoca: ['Minha pilha de ouro é a sua posse.', 'Fogo para quem chega perto da nomeação!', 'Você é só mais um aventureiro.'], ferido: ['Uma escama partida?!', 'Você é diferente dos outros…'], quase: ['Meu tesouro… não…'], derrota: ['Leve… o ouro…'] },
    20: { lore: 'Arrasta para o fundo o mar de conteúdo.', provoca: ['O edital é um oceano. Afunde!', 'Oito tentáculos, oito disciplinas.', 'Ninguém atravessa meu mar.'], ferido: ['Um tentáculo a menos!', 'Você sabe nadar?!'], quase: ['Volto… para as profundezas…'], derrota: ['Blub.'] },
    21: { lore: 'Suga a energia das madrugadas.', provoca: ['Fique acordado… mais um pouco… sem render.', 'Sua noite de sono é meu banquete.', 'Café não te salva de mim.'], ferido: ['Você dormiu bem?! Inaceitável!', 'O sol… o sol!'], quase: ['A aurora… se aproxima…'], derrota: ['Pó… ao pó…'] },
    22: { lore: 'O inverno caminha sobre você.', provoca: ['Congelo sua motivação.', 'Aqui faz frio. Desista.', 'O platô… eterno…'], ferido: ['Você… derrete o gelo?', 'Calor de quem não para.'], quase: ['Primavera… chegando…'], derrota: ['…degelo.'] },
    23: { lore: 'Sussurra que você não é capaz.', provoca: ['Você não nasceu para isso.', 'Outros são mais inteligentes que você.', 'Desista agora e poupe a vergonha.'], ferido: ['Você não acredita mais em mim!', 'Minhas palavras… perdem força!'], quase: ['Talvez… você seja capaz…'], derrota: ['Eu… menti.'] },
    24: { lore: 'Caiu por excesso de confiança.', provoca: ['Você já sabe isso. Pra que revisar?', 'Já está aprovado. Relaxe.', 'Questões fáceis? Pule!'], ferido: ['Você revisou o que já sabia?!', 'Humildade… dói…'], quase: ['Minhas asas… negras…'], derrota: ['A queda… foi minha.'] },
    25: { lore: 'Pressão que vem de dentro da terra.', provoca: ['A pressão sobe… sobe…', 'Sinta o peso de todas as expectativas!', 'Erupção!'], ferido: ['O magma… esfria…', 'Você aguenta a pressão?!'], quase: ['Rachando… por dentro…'], derrota: ['…rocha fria.'] },
    26: { lore: 'Raios de cobrança em todas as direções.', provoca: ['Família! Trabalho! Prova! CHUVA DE RAIOS!', 'Os céus cobram resultados!', 'Tremei!'], ferido: ['Você desviou do raio?!', 'Meu martelo… pesado…'], quase: ['A tempestade… passa…'], derrota: ['…silêncio no céu.'] },
    27: { lore: 'Aquilo que você não sabe que não sabe.', provoca: ['Ph\'nglui… matéria… não estudada…', 'Existem assuntos que você nem imagina.', 'A loucura do edital completo.'], ferido: ['Você… mapeou o desconhecido?!', 'Impossível… compreender…'], quase: ['Voltarei… ao vazio…'], derrota: ['…'] },
    28: { lore: 'Seis braços, seis distrações.', provoca: ['Celular, TV, geladeira, janela, conversa, cama!', 'Seis braços para te puxar para longe.', 'Dance comigo, esqueça a mesa.'], ferido: ['Você bloqueou meus feitiços!', 'Modo avião?! Covarde!'], quase: ['Meus braços… cansaram…'], derrota: ['Encantamento… desfeito.'] },
    29: { lore: 'Máquina de questões de banca.', provoca: ['PROCESSANDO… PEGADINHA… ATIVADA.', 'ALTERNATIVA CORRETA: NENHUMA. HAHA.', 'EU SOU A BANCA.'], ferido: ['ERRO 404: CANDIDATO NÃO ENCONTRADO NA ARMADILHA.', 'DANO… NO NÚCLEO…'], quase: ['SISTEMA… EM… COLAPSO…'], derrota: ['DESLIGANDO…'] },
    30: { lore: 'O nada que vem depois da desistência.', provoca: ['Para que continuar? Ninguém vê.', 'No vazio, não há meta.', 'Seus esforços somem em mim.'], ferido: ['Você preenche o vazio… com horas?!', 'Luz… no vazio?'], quase: ['O vazio… se fecha…'], derrota: ['Tudo… tinha sentido…'] },
    31: { lore: 'A prova em si. O último desafio.', provoca: ['Eu sou o dia da prova.', 'Tudo o que você estudou será posto à prova.', 'Chegou até aqui. Prove.'], ferido: ['Você… está preparado.', 'Cada dia contou.'], quase: ['Mais um. Só mais um dia.'], derrota: ['Parabéns, servidor.'] },
};

/** Fala aleatória do boss para o estado de vida (evita repetir a anterior quando possível). */
export function bossFala(numero, estado, anterior = '') {
    const grupo = BOSS_FALAS[numero]?.[estado] ?? BOSS_FALAS[numero]?.provoca ?? ['…'];
    const opcoes = grupo.length > 1 ? grupo.filter((f) => f !== anterior) : grupo;
    return opcoes[Math.floor(Math.random() * opcoes.length)];
}

/** Estado de vida para escolher o grupo de falas. */
export function bossHumor(hp, maxHp) {
    if (hp <= 0) return 'derrota';
    if (hp === 1) return 'quase';
    if (hp <= maxHp / 2) return 'ferido';
    return 'provoca';
}
