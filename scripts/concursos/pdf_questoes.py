"""Lê um PDF de caderno de questões (Estratégia/TEC, gabarito no fim) e gera o JSON para importar no material.

    python -I -X utf8 scripts/concursos/pdf_questoes.py caderno.pdf storage/concursos/o-que-cai/<slug>/<fonte>

Saída na pasta:
  questoes.json  lista de {num, id, origem, assunto, tipo CE/ME, enunciado (com [[IMG arquivo]]), alternativas, gabarito}
  img/           tabelas e figuras do enunciado (no PDF elas são imagens: sem isso a questão de conta fica sem dados)
  lista.txt      uma linha por questão (banca, ano, gabarito, fim do enunciado, alternativas) para classificar por tema

Gabarito aceito no fim do PDF: "Respostas:" (1 A 2 B ... / 3D) ou página "Gabarito" (1) D 2) Certo ...).
Só precisa de pypdf; PNG sem compressão JPEG sai pelo ImageMagick (magick). Não grava nada no banco.
"""
import html
import json
import re
import subprocess
import sys
from collections import Counter
from pathlib import Path

import pypdf

CPF = re.compile(r'\d{3}\.\d{3}\.\d{3}-\d{2}')
BANCAS = ('FCC', 'FGV', 'CESPE', 'CEBRASPE', 'VUNESP', 'CESGRANRIO', 'AOCP', 'FURB', 'QUADRIX', 'AJURI', 'Legalle',
          'ACCESS', 'FUNDATEC', 'IDECAN', 'IBFC', 'CONSULPLAN', 'IADES', 'IDCAP', 'FUNCAB', 'ESAF', 'Cesgranrio')


def extrair(pdf: Path, saida: Path) -> str:
    """Texto do PDF na ordem de desenho, com [[IMG arquivo]] onde cada imagem aparece."""
    (saida / 'img').mkdir(parents=True, exist_ok=True)
    r = pypdf.PdfReader(str(pdf))
    paginas = []
    for i, p in enumerate(r.pages):
        buf = []
        xo = p['/Resources'].get('/XObject')
        xo = xo.get_object() if xo else {}

        def texto(t, *_):
            buf.append(t)

        def operador(op, args, *_):
            if op != b'Do':
                return
            nome = str(args[0])
            v = xo.get(nome)
            v = v.get_object() if v is not None else None
            if v is None or v.get('/Subtype') != '/Image':
                return
            w, h = int(v['/Width']), int(v['/Height'])
            if w < 40 or h < 20:  # ícones e logotipos
                return
            base = saida / 'img' / f'p{i + 1}{nome.replace("/", "_")}'
            if v.get('/Filter') == '/DCTDecode':
                arq = base.with_suffix('.jpg')
                arq.write_bytes(v._data)
            else:
                ppm = base.with_suffix('.ppm')
                ppm.write_bytes(b'P6 %d %d 255\n' % (w, h) + v.get_data())
                arq = base.with_suffix('.png')
                subprocess.run(['magick', str(ppm), str(arq)], check=True)
                ppm.unlink()
            buf.append(f'\n[[IMG img/{arq.name}]]\n')

        p.extract_text(visitor_text=texto, visitor_operand_before=operador)
        paginas.append(''.join(buf))
    return '\n'.join(paginas)


def ligaduras(s: str) -> str:
    """O pypdf troca 'fi' por '3' e 'fl' por 'K' em algumas fontes (classi3cados, Kuxo)."""
    s = re.sub(r'(?<=[A-Za-zÀ-ú])3(?=[a-zà-ú])', 'fi', s)
    s = re.sub(r'(?<![A-Za-zÀ-ú0-9])3(?=[a-zà-ú]{2})', 'fi', s)
    s = re.sub(r'(?<=[a-zà-ú])K(?=[a-zà-ú])', 'fl', s)
    return re.sub(r'\bK(?=[a-zà-ú]{2})', 'fl', s)


def gabarito(txt: str) -> dict:
    g = {}
    for n, x in re.findall(r'(\d+)\)?\s*(Certo|Errado|Anulada|[A-E])\b', txt):
        g[int(n)] = {'Certo': 'C', 'Errado': 'E', 'Anulada': None}.get(x, x)
    return g


def main():
    pdf, saida = Path(sys.argv[1]), Path(sys.argv[2])
    t = extrair(pdf, saida)
    m = re.search(r'\n\s*(Respostas:|Gabarito)\s*\n', t)
    if not m:
        sys.exit('Não achei o gabarito no fim do PDF ("Respostas:" ou "Gabarito"). Exporte o caderno com as respostas.')
    corpo, gab = t[:m.start()], gabarito(t[m.end():])

    # Título do caderno = linhas antes da 1ª "Questão 1"; elas se repetem como cabeçalho e como rótulo de assunto.
    topo = corpo.split('Questão 1', 1)[0]
    titulo = [l.strip() for l in topo.split('\n') if l.strip() and not CPF.search(l) and l.strip() != 'Acessar Lista']
    tit_set = set(titulo)

    partes = re.split(r'\n\s*Questão (\d+)\s*\n', corpo)
    qs, avisos = [], []
    for k in range(1, len(partes), 2):
        n = int(partes[k])
        L = [l.rstrip() for l in partes[k + 1].split('\n')]
        L = [l for l in L if l.strip() and not CPF.search(l) and l.strip() != 'Acessar Lista']
        ids = [i for i, l in enumerate(L) if re.fullmatch(r'\d{6,}', l.strip())]
        qid = L[ids[-1]].strip() if ids else None
        if ids:
            L = L[:ids[-1]]
        io = next((i for i, l in enumerate(L) if l.strip() == 'Questões oficiais'), None)
        if io is None:
            avisos.append(f'Q{n}: cabeçalho sem "Questões oficiais"; conferir.')
            io = 0
            head = []
            rest = L
        else:
            head = [l.strip() for l in L[:io]]
            rest = L[io + 2:]

        # Rótulos de assunto antes do enunciado (título do caderno, "Capítulo 3", "Mensuração Inicial"...).
        def rotulo(x):
            x = x.strip()
            if not x or x in tit_set or re.fullmatch(r'Capítulo \d+|\d+', x):
                return True
            w = x.split()
            return (len(w) <= 6 and x[0].isupper() and not re.search(r'[.:?;,]$', x) and not re.search(r'\d|R\$', x)
                    and not x.startswith('[[') and w[0] not in ('A', 'O', 'As', 'Os', 'Um', 'Uma', 'Em', 'No', 'Na'))

        ass = []
        while rest and rotulo(rest[0]):
            x = rest.pop(0).strip()
            if x and x not in ass and x not in tit_set and not re.fullmatch(r'Capítulo \d+|\d+', x):
                ass.append(x)
        if ass and ass[-1] == 'Atenção' and rest and rest[0].strip().startswith(':'):
            ass.pop()
            rest[0] = 'Atenção' + rest[0].strip()

        alts, enun, cur = [], [], None
        for l in rest:
            s = l.strip()
            if re.fullmatch(r'[A-E]', s) and ((cur is None and s == 'A') or (cur is not None and ord(s) == ord(alts[-1]['letra']) + 1)):
                cur = {'letra': s, 'texto': ''}
                alts.append(cur)
                continue
            if cur is None:
                enun.append(s)
            else:
                cur['texto'] += (' ' if cur['texto'] else '') + s
        nota = r'\s*Essa questão possui comentário do professor no site\s*$'
        e = ' '.join(('\n' + s + '\n') if s.startswith('[[IMG') else s for s in enun)
        e = ligaduras(re.sub(r'\s*\n\s*', '\n', re.sub(nota, '', e)).strip())
        e = re.sub(r'^(Objetivo (e )?Alcance.{0,80}?(CPC \d+|Hedge)\s*)', '', e)
        for a in alts:
            a['texto'] = ligaduras(re.sub(nota, '', a['texto']))
        ce = len(alts) == 2 and alts[0]['texto'].startswith('Certo')
        g = gab.get(n)
        if ce and g in ('A', 'B'):
            g = {'A': 'C', 'B': 'E'}[g]
        if g is None:
            avisos.append(f'Q{n}: sem gabarito (anulada?) — não será importada.')
        if not ce and len(alts) < 4:
            avisos.append(f'Q{n}: só {len(alts)} alternativas lidas; conferir.')
        if '[[IMG' not in e and re.search(r'(tabela|quadro) (a seguir|abaixo)|seguintes:|a seguir:', e):
            avisos.append(f'Q{n}: tabela veio como texto corrido (não é imagem); conferir a leitura.')

        ano = head[0] if head else ''
        resto = [x for x in head if x != ano]
        qs.append({
            'num': n, 'id': qid, 'origem': ' · '.join([ano] + resto[:4])[:250],
            'banca': next((x for x in head if any(b in x for b in BANCAS)), None),
            'assunto': ' · '.join(ass)[:500] or ' '.join(titulo), 'tipo': 'CE' if ce else 'ME',
            'enunciado': e, 'alternativas': None if ce else alts, 'gabarito': g,
        })

    (saida / 'questoes.json').write_text(json.dumps({'caderno': ' '.join(titulo), 'questoes': qs}, ensure_ascii=False, indent=1), encoding='utf-8')
    with open(saida / 'lista.txt', 'w', encoding='utf-8') as f:
        for q in qs:
            e = re.sub(r'\[\[IMG[^\]]*\]\]', '[TABELA]', q['enunciado']).replace('\n', ' ')
            alts = ' | '.join(a['texto'][:45] for a in (q['alternativas'] or []))
            f.write(f"{q['num']} {q['banca'] or '?'} {q['origem'][:4]} [{q['gabarito']}] {e[-300:]} :: {alts[:220]}\n")

    print(f"{len(qs)} questões ({sum(q['tipo'] == 'CE' for q in qs)} C/E), {sum(1 for q in qs if q['gabarito'])} com gabarito, "
          f"{sum(q['enunciado'].count('[[IMG') for q in qs)} imagens. Bancas: {dict(Counter(q['banca'] for q in qs).most_common(6))}")
    for a in avisos:
        print('!', a)


if __name__ == '__main__':
    main()
