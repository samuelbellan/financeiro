"""Caderno do TEC impresso em PDF ("Imprimir" → Salvar como PDF, com o gabarito no fim) → o mesmo JSON que a
extração pelo navegador gravava, na subpasta da matéria em storage/concursos/tec. Depois é só rodar
`php artisan concursos:tec-novos`, que cria a seção Cnn, não duplica questão que já existe e marca o
caderno como "para fazer no app" (o nome ganha " APP").

    python -I -X utf8 scripts/concursos/pdf_para_caderno.py "C:/Users/.../Caderno C06. AUD ... .pdf" [mais.pdf ...]

Quem lê o PDF é o `php artisan concursos:ler-pdf` (TecCadernoParser): se as questões não baterem com o
gabarito, o PDF é recusado e nada é gravado. Opções: --raiz (padrão storage/concursos/tec), --sobrescrever.
Sem dependências além da biblioteca padrão.
"""
import argparse
import html
import json
import os
import re
import subprocess
import sys
import tempfile

AQUI = os.path.dirname(os.path.abspath(__file__))
REPO = os.path.abspath(os.path.join(AQUI, '..', '..'))

# Sigla do nome do caderno ("C06. AUD ...") → subpasta (mesma tabela do vigiar_tec.js).
MATERIAS = {
    'AUD': 'aud', 'CTBGA': 'ctbga', 'DADM': 'dadm', 'DCIV': 'dciv', 'DCON': 'dcon', 'DEMP': 'demp', 'DPEN': 'dpen',
    'DTRIB': lambda n: 'dtrib-expert' if re.search(r'Expert', n, re.I) else 'dtrib', 'DTRIBCOMP': 'dtrib',
    'MATFI': 'mfin', 'PORT': 'port', 'RLOG': 'rlog', 'TINFO': 'tinfo',
    'TI': lambda n: {'BD': 'ti-bd', 'CD': 'ti-cd', 'ENG': 'ti-eng', 'GOV': 'ti-gov'}.get(
        (re.match(r'^C\d{2}\.\s*TI\s+(\w+)', n) or [None, ''])[1].upper()),
}


def subpasta(nome):
    m = re.match(r'^C\d{2}\.\s*([A-Z]+)', nome)
    v = MATERIAS.get(m[1]) if m else None
    return v(nome) if callable(v) else v


def paragrafos(texto):
    return ''.join(f'<p>{html.escape(p)}</p>' for p in texto.split('\n') if p.strip())


def ler_pdf(pdf):
    with tempfile.TemporaryDirectory() as tmp:
        saida = os.path.join(tmp, 'c.json')
        p = subprocess.run(['php', 'artisan', 'concursos:ler-pdf', pdf, '--json=' + saida], cwd=REPO,
                           capture_output=True, text=True, encoding='utf-8', errors='replace')
        if p.returncode != 0 or not os.path.isfile(saida):
            erros = [l for l in p.stdout.splitlines() if l.startswith(' - ') or 'recusado' in l.lower()]
            raise RuntimeError('PDF recusado pelo leitor:\n' + '\n'.join(erros[:8] or [p.stdout[-800:], p.stderr[-800:]]))
        with open(saida, encoding='utf-8') as f:
            return json.load(f)


def converter(d):
    cad = d['caderno']
    nome = re.sub(r'\s+', ' ', cad['titulo']).strip().replace('(Expert )', '(Expert)')
    if not re.search(r'\bAPP\b', nome):
        nome += ' APP'
    hash_ = (re.search(r'/s/(\w+)', cad.get('url') or '') or [None, None])[1]
    cid = cad.get('id') or ('pdf' + (hash_ or re.sub(r'\W+', '', nome)[:20]))
    qs = []
    for i, q in enumerate(d['questoes'], 1):
        ce = q['tipo'] == 'CE'
        g = q.get('gabarito')
        if q.get('anulada') or g in (None, '', 'Anulada', 'Anulado'):
            correta = None
        elif ce:
            correta = 1 if g == 'Certo' else 2
        else:
            correta = ord(g.upper()) - 64
        ass = q.get('assuntos') or []
        qs.append({
            'pos': i, 'id': int(q['id_externo']), 'tipo': 'CERTO_ERRADO' if ce else 'MULTIPLA_ESCOLHA',
            'banca': q.get('banca_sigla') or q.get('banca'), 'orgao': q.get('orgao'), 'orgaoNome': q.get('orgao'),
            'cargo': q.get('cargo'), 'ano': int(q['ano']) if str(q.get('ano') or '').isdigit() else q.get('ano'),
            'materia': ass[0]['disciplina'] if ass else None,
            'assunto': ', '.join(a['assunto'] for a in ass if a.get('assunto')),
            'anulada': bool(q.get('anulada')), 'desatualizada': False,
            'enunciado': paragrafos(q['enunciado']),
            'alternativas': [] if ce else [paragrafos(a['texto']) for a in q['alternativas']],
            'marcada': None, 'correta': correta, 'resolvida': False, 'errou': False,
        })
    return cid, nome, {'caderno': nome, 'cadernoId': str(cid), 'origem': 'pdf', 'questoes': qs}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('pdfs', nargs='+')
    ap.add_argument('--raiz', default=os.path.join(REPO, 'storage', 'concursos', 'tec'))
    ap.add_argument('--sobrescrever', action='store_true')
    a = ap.parse_args()
    falhas = 0
    for pdf in a.pdfs:
        try:
            cid, nome, out = converter(ler_pdf(pdf))
            sub = subpasta(nome)
            if not sub:
                raise RuntimeError(f'não sei a matéria da sigla de "{nome}" (acrescente em MATERIAS)')
            destino = os.path.join(a.raiz, sub, f"{cid}-{re.sub(r'[^A-Za-z0-9]+', '_', nome).strip('_')[:80]}.json")
            if os.path.exists(destino) and not a.sobrescrever:
                raise RuntimeError(f'já existe {destino} (use --sobrescrever)')
            os.makedirs(os.path.dirname(destino), exist_ok=True)
            with open(destino, 'w', encoding='utf-8') as f:
                json.dump(out, f, ensure_ascii=False, indent=1)
            sem = sum(1 for q in out['questoes'] if q['correta'] is None)
            print(f'OK {nome}: {len(out["questoes"])} questões → {sub}/{os.path.basename(destino)}'
                  + (f' ({sem} anuladas/sem gabarito)' if sem else ''))
        except Exception as e:  # noqa: BLE001 — segue para o próximo PDF
            falhas += 1
            print(f'ERRO {os.path.basename(pdf)}: {e}')
    sys.exit(1 if falhas else 0)


if __name__ == '__main__':
    main()
