"""
Converte os cadernos baixados do TEC Concursos (um JSON por caderno, com todas as questões, a
alternativa marcada e o gabarito) para os dois arquivos que o Material de Resumo importa:

  - material (seções, uma por número de caderno: C01, C02...), sem pontos: o resumo é escrito depois;
  - questões erradas (formato de MaterialQuestoesImportador), uma vez cada, na primeira seção em que
    apareceu, com o assunto do TEC (o livro do resumo usa o assunto para montar os capítulos).

Uso:
    python -I converter_tec.py storage/concursos/tec/ctbga --slug ctbga \
        --titulo "Contabilidade Geral e Avançada · Erros dos cadernos" --disciplina "Contabilidade Geral e Avançada" \
        --saida storage/concursos/materiais

Depois:
    php artisan concursos:importar-material storage/concursos/materiais/ctbga.json --questoes=storage/concursos/materiais/ctbga-questoes.json

O conteúdo é do TEC: fica só em storage/concursos (fora do git). Depende só da biblioteca padrão.
"""
import argparse
import glob
import json
import os
import re
import sys
from collections import Counter, OrderedDict
from html import unescape
from html.parser import HTMLParser

BLOCO = {'p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'table', 'ul', 'ol', 'blockquote'}


class Texto(HTMLParser):
    """HTML do TEC para texto corrido, mantendo parágrafos, itens e linhas de tabela."""

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.partes = []
        self.figuras = 0

    def handle_starttag(self, tag, attrs):
        if tag == 'br':
            self.partes.append('\n')
        elif tag in BLOCO:
            self.partes.append('\n')
            if tag == 'li':
                self.partes.append('• ')
        elif tag in ('td', 'th'):
            self.partes.append(' | ')
        elif tag == 'img':
            self.figuras += 1
            self.partes.append(' [figura] ')

    def handle_endtag(self, tag):
        if tag in BLOCO:
            self.partes.append('\n')

    def handle_data(self, data):
        self.partes.append(data)

    def texto(self):
        t = ''.join(self.partes).replace('\xa0', ' ')
        t = re.sub(r'[ \t]+', ' ', t)
        t = re.sub(r' *\n *', '\n', t)
        t = re.sub(r'\n\| ', '\n', t)
        t = re.sub(r'\n{3,}', '\n\n', t)
        return t.strip()


def html_texto(html):
    p = Texto()
    p.feed(html or '')
    p.close()
    return unescape(p.texto()), p.figuras


def numero_caderno(nome):
    m = re.match(r'C(\d{2})', nome)
    return m.group(1) if m else None


def gabarito_do_comentario(q, ce):
    """Questão não resolvida: o TEC não manda o gabarito, mas o comentário do professor termina em
    "Gabarito: X" (ou "Certo"/"Errado"). Devolve a letra (C/E no certo/errado) ou ''."""
    texto = html_texto((q.get('comentario') or {}).get('texto'))[0]
    # Do mais explícito ao menos: "Gabarito: X", "Resposta: (letra) X", e uma linha só com "Letra X" /
    # "Item errado" (fecho comum dos comentários). Vale o primeiro padrão que achar.
    if ce:
        valor = r'(certo|errado|errada|correto|correta|incorreto|incorreta|falso|verdadeiro)'
        conclusao = r'(?:logo|portanto|assim|dessa forma|desse modo|por isso)'
        padroes = [rf'gabarito\W{{0,20}}{valor}', rf'resposta\W{{0,10}}{valor}',
                   rf'^\W*(?:item|assertiva|afirmativa)\s+{valor}\W*$',
                   # "Logo, item incorreto." / "Portanto, a assertiva está correta."
                   rf'^\W*{conclusao}\W+(?:o\s+|a\s+)?(?:item|assertiva|afirmativa|quest[aã]o)\s+(?:est[aá]\s+)?{valor}\W*$']
        for p in padroes:
            m = re.findall(p, texto, re.I | re.M)
            if m:
                return 'C' if m[-1].lower() in ('certo', 'correto', 'correta', 'verdadeiro') else 'E'
        # Sem veredito escrito, mas o professor reescreve o item: só se faz isso com item errado.
        if re.search(r'^\W*corrigindo\s+(?:o\s+|a\s+)?(?:item|assertiva|afirmativa)\W*$', texto, re.I | re.M):
            return 'E'
        return ''
    # A letra não pode ser artigo ("gabarito, a resposta…"): depois dela não vem palavra.
    letra = r'(?:(?:[ée]\s+)?(?:a\s+)?(?:letra|alternativa|item|op[cç][aã]o)\W{0,5})?\(?([A-E])\b(?![ \t]*[^\W\d_])'
    # (padrão, usa a primeira ocorrência?) O "Gabarito: X" do topo vale mais que a discussão que vem depois.
    padroes = [(rf'(?:gabarito|resposta)[^:\n|]{{0,40}}?:\s*{letra}', True),
               (r'^\W*(?:letra|alternativa|gabarito)\s*\(?([A-E])\)?\W*$', False),
               (rf'(?:gabarito|resposta|correta)\W{{0,10}}{letra}', False),
               # A letra antes da palavra: 'letra "E", gabarito da questão'.
               (r'(?:letra|alternativa)\W{0,3}([A-E])\W{0,5}(?:(?:é|e|como)\s+)?(?:o\s+)?gabarito\b', False)]
    for p, primeira in padroes:
        m = re.findall(p, texto, re.I | re.M)
        if m:
            return (m[0] if primeira else m[-1]).upper()
    return ''


def questao_saida(q):
    """Uma questão do TEC no formato de MaterialQuestoesImportador."""
    enun, fig = html_texto(q['enunciado'])
    alts = [html_texto(x)[0] for x in q['alternativas']]
    ce = q['tipo'] == 'CERTO_ERRADO'
    gab_ia = False
    if q.get('correta') is None:  # não resolvida no TEC
        gab = gabarito_do_comentario(q, ce)
        if not gab and q.get('gabaritoIa'):  # caderno só com as questões: gabarito dado pelo Gemini
            gab, gab_ia = q['gabaritoIa'], True
    elif ce:
        gab = 'C' if q['correta'] == 1 else 'E'
    else:
        gab = chr(64 + q['correta'])
    if q.get('marcada') is None:
        marcada = None
    elif ce:
        marcada = 'C' if q['marcada'] == 1 else 'E'
    else:
        marcada = chr(64 + q['marcada'])
    if fig:
        enun += f"\n\n(Esta questão tem {'figura' if fig == 1 else str(fig) + ' figuras'}: veja no TEC, #{q['id']}.)"
    origem = ' · '.join(str(x) for x in [q.get('banca'), q.get('ano'), q.get('orgao'), q.get('cargo')] if x)
    feita = f"No TEC você marcou {marcada}; gabarito {gab}." if marcada else f"Ainda não feita no TEC; gabarito {gab or '?'}."
    if gab_ia:
        feita = (f"Ainda não feita no TEC. Gabarito {gab} dado pelo Gemini, não é o oficial: confira "
                 f"(certeza {q.get('gabaritoIaCerteza') or '?'}).")
    com = [feita + (' Questão marcada como desatualizada no TEC.' if q.get('desatualizada') else '')]
    if q.get('assunto'):
        com.append(f"Assunto: {q['assunto']}")
    # O comentário do professor do TEC não entra: o app gera o próprio com o Gemini (ComentarioGemini).
    # Ele só serve acima para tirar o gabarito das questões não resolvidas.
    return {
        'chave': f"q{q['id']}",
        'id': str(q['id']),
        'origem': origem,
        'assunto': q.get('assunto') or '',
        'tipo': 'CE' if ce else 'ME',
        'enunciado': enun,
        'alternativas': [] if ce else [{'letra': chr(65 + i), 'texto': t} for i, t in enumerate(alts)],
        'gabarito': gab,
        'comentario': '\n\n'.join(com),
        'incompleta': not enun or (not ce and len(alts) < 2),
    }


def caderno_do_app(d):
    """Caderno salvo no TEC para fazer no app ("APP" no nome): as questões entram mesmo sem resposta."""
    return bool(re.search(r'\bAPP\b', d.get('caderno') or ''))


def gerar_todas(a, cadernos):
    """Todas as resolvidas (sem anuladas), uma vez cada, na seção do primeiro caderno em que apareceu.
    Nos cadernos do app entram também as não resolvidas, com "resultado": null (ainda não feitas)."""
    errou = {}
    for _, d in cadernos:
        for q in d['questoes']:
            if q['resolvida'] and not q.get('anulada'):
                errou[q['id']] = errou.get(q['id'], False) or bool(q['errou'])
    secoes, vistas = OrderedDict(), set()
    for num, d in cadernos:
        app = caderno_do_app(d)
        for q in d['questoes']:
            if q.get('anulada') or q['id'] in vistas or not (q['resolvida'] or app):
                continue
            vistas.add(q['id'])
            resultado = None if q['id'] not in errou else ('errada' if errou[q['id']] else 'certa')
            secoes.setdefault(num, []).append(questao_saida(q) | {'resultado': resultado})
    saida = {'material': a.slug, 'secoes': [{'secao': f'c{n}', 'questoes': qs} for n, qs in secoes.items()]}
    os.makedirs(a.saida, exist_ok=True)
    with open(os.path.join(a.saida, f'{a.slug}-todas.json'), 'w', encoding='utf-8') as f:
        json.dump(saida, f, ensure_ascii=False, indent=1)
    sys.stdout.reconfigure(encoding='utf-8')
    certas = sum(1 for v in errou.values() if not v)
    nao_feitas = len(vistas - set(errou))
    print(f"{len(vistas)} questões únicas: {certas} certas, {len(errou) - certas} erradas, {nao_feitas} para fazer no app")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('pasta')
    ap.add_argument('--slug', required=True)
    ap.add_argument('--titulo', required=True)
    ap.add_argument('--disciplina', required=True)
    ap.add_argument('--saida', required=True)
    ap.add_argument('--todas', action='store_true',
                    help='gera só <slug>-todas.json com TODAS as questões resolvidas (certas e erradas, campo "resultado"), '
                         'para concursos:importar-todas; uma questão errada em qualquer caderno conta como errada')
    a = ap.parse_args()

    cadernos = []
    for arq in glob.glob(os.path.join(a.pasta, '*.json')):
        d = json.load(open(arq, encoding='utf-8'))
        num = numero_caderno(d['caderno'])
        if num:
            cadernos.append((num, d))
    cadernos.sort(key=lambda x: (x[0], 'Teste' in x[1]['caderno'], (0, int(x[1]['cadernoId'])) if str(x[1]['cadernoId']).isdigit() else (1, 0)))

    if a.todas:
        return gerar_todas(a, cadernos)

    secoes = OrderedDict()
    vistas = set()
    for num, d in cadernos:
        s = secoes.setdefault(num, {'cadernos': [], 'total': 0, 'erros': 0, 'assuntos': Counter(), 'questoes': []})
        s['cadernos'].append(d['caderno'])
        for q in d['questoes']:
            if not q['resolvida'] or q.get('anulada'):
                continue
            s['total'] += 1
            for ass in (q.get('assunto') or '').split(', ')[:1]:
                if ass:
                    s['assuntos'][ass] += 1
            if not q['errou']:
                continue
            s['erros'] += 1
            if q['id'] in vistas:
                continue
            vistas.add(q['id'])
            s['questoes'].append(q)

    material = {'slug': a.slug, 'titulo': a.titulo, 'disciplina': a.disciplina,
                'descricao': 'Questões que você errou nos cadernos do TEC (Guruja), para refazer. O resumo de cada assunto entra aos poucos.',
                'secoes': []}
    saida_q = {'material': a.slug, 'secoes': []}
    resumo = []
    for num, s in secoes.items():
        if s['total'] == 0:
            continue
        assunto = s['assuntos'].most_common(1)[0][0] if s['assuntos'] else ''
        acertos = s['total'] - s['erros']
        material['secoes'].append({
            'chave': f'c{num}',
            'titulo': f'C{num} · {assunto}' if assunto else f'C{num}',
            'origem': f"{len(s['cadernos'])} caderno(s) · {s['total']} questões · {acertos} acertos ({acertos / s['total']:.0%}) · {s['erros']} erros",
            'pontos': [],
        })
        qs = []
        for q in s['questoes']:
            qs.append(questao_saida(q))
        saida_q['secoes'].append({'secao': f'c{num}', 'questoes': qs})
        resumo.append(f"C{num}: {s['total']} resolvidas, {s['erros']} erros, {len(qs)} questões novas para refazer")

    os.makedirs(a.saida, exist_ok=True)
    for nome, dados in ((f'{a.slug}.json', material), (f'{a.slug}-questoes.json', saida_q)):
        with open(os.path.join(a.saida, nome), 'w', encoding='utf-8') as f:
            json.dump(dados, f, ensure_ascii=False, indent=1)
    sys.stdout.reconfigure(encoding='utf-8')
    print('\n'.join(resumo))
    print(f"Total: {sum(len(s['questoes']) for s in saida_q['secoes'])} questões erradas (sem repetir)")


if __name__ == '__main__':
    main()
