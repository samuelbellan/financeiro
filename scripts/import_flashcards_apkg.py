#!/usr/bin/env python3
"""
Importa baralhos Anki (.apkg) das pastas locais de estudos (Esquematiza Aí e X Resumos)
para as tabelas `study_flashcard_decks` e `study_flashcards` do SQLite do Laravel,
extraindo imagens reais para `public/img/flashcards-media/`.

Suporta .apkg legado (collection.anki2 / anki21) e moderno (collection.anki21b com zstd).
Idempotente: pode ser reexecutado sem duplicar cards ou apagar o progresso de revisão do usuário.
"""

from __future__ import annotations

import hashlib
import html
import json
import os
import re
import sqlite3
import sys
import tempfile
import unicodedata
import urllib.parse
import zipfile
from compression import zstd
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DB_PATH = ROOT / "database" / "database.sqlite"
MEDIA_DIR = ROOT / "public" / "img" / "flashcards-media"

SOURCES = [
    (
        "esquematizaai",
        Path(
            r"G:\Meu Drive\Estudos\Esquematizaai\Combo Flashcards Fiscal Regular Esquematiza ai-20260628T201705Z-3-001\Combo Flashcards Fiscal Regular Esquematiza ai"
        ),
    ),
    (
        "x_resumos",
        Path(
            r"G:\Meu Drive\Estudos\Materias piratas\X_Resumos Esquematizados\X_Resumos esquematizados\4. FlashCards"
        ),
    ),
]

ZSTD_MAGIC = b"\x28\xb5\x2f\xfd"


def slugify(text: str) -> str:
    nfkd = unicodedata.normalize("NFKD", text)
    ascii_str = "".join(c for c in nfkd if not unicodedata.combining(c))
    slug = re.sub(r"[^a-zA-Z0-9]+", "-", ascii_str.lower()).strip("-")
    return slug[:90] or "geral"


def strip_num_prefix(name: str) -> str:
    s = name.strip()
    s = re.sub(r"^\d+(?:\.\d+)*\.?\s*[-–]?\s*", "", s)
    return re.sub(r"\s+", " ", s).strip()


def normalize_materia(raw: str) -> str:
    s = strip_num_prefix(raw)
    s = re.sub(r"\s*\[v\.\d+\]\s*$", "", s, flags=re.I)
    s = re.sub(r"\s*-v\d+-att.*$", "", s, flags=re.I)
    s = re.sub(r"\s*att\s+\d{2}-\d{2}-\d{2,4}.*$", "", s, flags=re.I)
    s = s.replace("_", " ").strip(" .-_")

    mapping = {
        "infomatica basica": "Informática Básica",
        "informatica basica": "Informática Básica",
        "jurisprudencia direito tributario": "Jurisprudência — Direito Tributário",
        "jurisprudencia de direito administrativo": "Jurisprudência — Direito Administrativo",
        "jurisprudencia direito constitucional": "Jurisprudência — Direito Constitucional",
        "direito tributario": "Direito Tributário",
        "direito administrativo": "Direito Administrativo",
        "direito constitucional": "Direito Constitucional",
        "direito civil": "Direito Civil",
        "direito penal": "Direito Penal",
        "direito empresarial": "Direito Empresarial",
        "administracao financeira e orcamentaria (afo)": "Administração Financeira e Orçamentária (AFO)",
        "legislacao tributaria estadual geral": "Legislação Tributária Estadual",
        "legislacao tributaria municipal geral": "Legislação Tributária Municipal",
        "ec no 132/23 (reforma tributaria)": "Reforma Tributária (EC 132 e LC 214)",
        "ec no 132 23 (reforma tributaria)": "Reforma Tributária (EC 132 e LC 214)",
        "lc 214/2025": "Reforma Tributária (EC 132 e LC 214)",
        "lc 214 2025": "Reforma Tributária (EC 132 e LC 214)",
        "tecnologia da informacao": "Tecnologia da Informação",
        "simples nacional": "Simples Nacional",
        "portugues": "Português",
        "raciocinio logico": "Raciocínio Lógico",
        "estatistica": "Estatística",
        "matematica financeira": "Matemática Financeira",
        "contabilidade geral": "Contabilidade Geral",
        "contabilidade de custos": "Contabilidade de Custos",
        "analise das demonstracoes contabeis": "Análise das Demonstrações Contábeis",
        "pronunciamentos contabeis": "Pronunciamentos Contábeis",
        "auditoria privada": "Auditoria Privada",
        "administracao publica": "Administração Pública",
    }
    key = slugify(s).replace("-", " ")
    if key in mapping:
        return mapping[key]
    return s or "Geral"


def parse_anki21b_media_protobuf(raw_bytes: bytes) -> dict[str, str]:
    """Decodifica o arquivo `media` (zstd + protobuf MediaEntries) de .apkg moderno."""
    if not raw_bytes:
        return {}
    data = zstd.decompress(raw_bytes) if raw_bytes[:4] == ZSTD_MAGIC else raw_bytes
    if not data:
        return {}

    def read_varint(buf: bytes, pos: int) -> tuple[int, int]:
        val = 0
        shift = 0
        while pos < len(buf):
            b = buf[pos]
            pos += 1
            val |= (b & 0x7F) << shift
            if not (b & 0x80):
                break
            shift += 7
        return val, pos

    result: dict[str, str] = {}
    pos = 0
    idx = 0
    while pos < len(data):
        tag, pos = read_varint(data, pos)
        field_num = tag >> 3
        wire_type = tag & 7
        if field_num == 1 and wire_type == 2:
            length, pos = read_varint(data, pos)
            entry_bytes = data[pos : pos + length]
            pos += length
            # Parse MediaEntry: field 1 = name (string)
            ep = 0
            fname = None
            while ep < len(entry_bytes):
                etag, ep = read_varint(entry_bytes, ep)
                ef = etag >> 3
                ew = etag & 7
                if ew == 2:
                    elen, ep = read_varint(entry_bytes, ep)
                    eb = entry_bytes[ep : ep + elen]
                    ep += elen
                    if ef == 1:
                        fname = eb.decode("utf-8", errors="replace")
                elif ew == 0:
                    _, ep = read_varint(entry_bytes, ep)
                elif ew == 5:
                    ep += 4
                elif ew == 1:
                    ep += 8
                else:
                    break
            if fname:
                result[str(idx)] = fname
            idx += 1
        elif wire_type == 2:
            length, pos = read_varint(data, pos)
            pos += length
        elif wire_type == 0:
            _, pos = read_varint(data, pos)
        else:
            break
    return result


def extract_media(z: zipfile.ZipFile, is_anki21b: bool) -> dict[str, str]:
    """Extrai mídias reais (ignora logos de marca d'água) e retorna mapa original_name -> /img/flashcards-media/..."""
    if "media" not in z.namelist():
        return {}
    raw = z.read("media")
    if is_anki21b:
        mapping = parse_anki21b_media_protobuf(raw)
    else:
        try:
            mapping = json.loads(raw.decode("utf-8"))
        except Exception:
            mapping = {}

    url_map: dict[str, str] = {}
    MEDIA_DIR.mkdir(parents=True, exist_ok=True)
    namelist_set = set(z.namelist())

    for num_key, orig_name in mapping.items():
        if num_key not in namelist_set:
            continue
        low = orig_name.lower()
        if "logo para anki" in low or low.startswith("logo"):
            continue
        ext = Path(orig_name).suffix.lower()
        if ext not in {".png", ".jpg", ".jpeg", ".gif", ".webp", ".svg"}:
            continue
        blob = z.read(num_key)
        if is_anki21b and blob[:4] == ZSTD_MAGIC:
            try:
                blob = zstd.decompress(blob)
            except Exception:
                continue
        h = hashlib.sha1(blob).hexdigest()[:16]
        out_name = f"{h}{ext}"
        out_path = MEDIA_DIR / out_name
        if not out_path.exists():
            out_path.write_bytes(blob)
        url_map[orig_name] = f"/img/flashcards-media/{out_name}"
    return url_map


def sanitize_html(raw: str, media_map: dict[str, str]) -> str:
    if not raw:
        return ""
    s = raw.strip()
    # Remove scripts/styles/event handlers
    s = re.sub(r"<(script|style)[^>]*>.*?</\1>", "", s, flags=re.I | re.S)
    s = re.sub(r"\son[a-z]+\s*=\s*(['\"]).*?\1", "", s, flags=re.I | re.S)
    # Remove logo watermark img
    s = re.sub(r"<img[^>]*logo\s+para\s+anki[^>]*>", "", s, flags=re.I)

    # Rewrite <img src="..."> using media_map
    def repl_img(match: re.Match) -> str:
        full = match.group(0)
        src = match.group(2)
        decoded = urllib.parse.unquote(html.unescape(src))
        target = media_map.get(src) or media_map.get(decoded)
        if target:
            return f'<img src="{target}" class="fc-img" loading="lazy">'
        return ""  # remove broken/unmapped image references

    s = re.sub(r"<img\b[^>]*\bsrc=(['\"])(.*?)\1[^>]*>", repl_img, s, flags=re.I)
    # Clean excessive empty divs/breaks at edges
    s = re.sub(r"^(?:<br\s*/?>|\s|&nbsp;)+", "", s, flags=re.I)
    s = re.sub(r"(?:<br\s*/?>|\s|&nbsp;)+$", "", s, flags=re.I)
    return s.strip()


def plain_text(h: str) -> str:
    t = re.sub(r"<[^>]+>", " ", h or "")
    t = html.unescape(t)
    return re.sub(r"\s+", " ", t).strip()


def clean_tag_assunto(tags_str: str, materia: str) -> str:
    tokens = [t.strip() for t in (tags_str or "").split() if t.strip()]
    if not tokens:
        return "Geral"
    tag = tokens[0].replace("_", " ")
    # Remove prefixo da matéria se existir
    mat_norm = slugify(materia).replace("-", " ")
    tag_norm = slugify(tag).replace("-", " ")
    if tag_norm.startswith(mat_norm + " "):
        # Remove primeiras N palavras correspondentes
        mat_words = len(materia.split())
        parts = tag.split()
        if len(parts) > mat_words:
            tag = " ".join(parts[mat_words:])
    return tag.strip(" -:") or "Geral"


def parse_tags_label(tags_str: str) -> str:
    tokens = [t.strip() for t in (tags_str or "").split() if t.strip()]
    labels = []
    for t in tokens:
        up = t.upper()
        if up.startswith("T_"):
            labels.append("Teoria")
        elif up.startswith("LS_"):
            labels.append("Lei Seca")
        elif up.startswith("JURIS_"):
            labels.append("Jurisprudência")
    return ", ".join(dict.fromkeys(labels))


def extract_deck_hierarchy(full_deck_name: str, fallback_file_stem: str) -> tuple[str, str]:
    parts = [strip_num_prefix(p) for p in full_deck_name.split("::") if p.strip() and p.strip() != "Default"]
    if not parts:
        return normalize_materia(fallback_file_stem), "Geral"
    materia = normalize_materia(parts[0])
    if len(parts) == 1:
        # Ex.: EC 132/23 ou LC 214/2025 -> mantém o nome original como assunto
        if materia == "Reforma Tributária (EC 132 e LC 214)":
            return materia, parts[0]
        return materia, "Geral"
    # Para TI, agrupa o sub-bloco + assunto (ex.: "Banco de Dados Relacional — Modelagem")
    if materia == "Tecnologia da Informação" and len(parts) >= 2:
        sub = re.sub(r"^TI\s*-\s*", "", parts[1], flags=re.I).strip()
        if len(parts) >= 3:
            assunto = f"{sub}: {parts[2]}"
        else:
            assunto = sub
        return materia, assunto[:190]
    if materia == "Reforma Tributária (EC 132 e LC 214)":
        prefix = "LC 214/2025" if "214" in parts[0] else "EC 132/23"
        return materia, f"{prefix} — {parts[1]}"[:190]
    assunto = parts[1]
    if len(parts) >= 3 and len(assunto) < 45:
        assunto = f"{assunto} — {parts[2]}"
    return materia, assunto[:190]


def file_priority(path: Path) -> tuple[int, int, str]:
    """Ordena arquivos mais novos/completos primeiro para deduplicação preferir versões mais recentes."""
    name = path.name.lower()
    v_match = re.search(r"v\.?(\d+)", name)
    ver = int(v_match.group(1)) if v_match else 0
    # Prefer Reforma Tributária completa (688 cards) sobre Direito Tributário [v.5] (534 cards)
    size = path.stat().st_size
    return (-ver, -size, name)


def import_all() -> None:
    if not DB_PATH.exists():
        print(f"Erro: banco não encontrado em {DB_PATH}", file=sys.stderr)
        sys.exit(1)

    conn = sqlite3.connect(str(DB_PATH))
    conn.execute("PRAGMA foreign_keys = ON")
    conn.execute("PRAGMA journal_mode = WAL")
    cur = conn.cursor()

    now_iso = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")

    # Carrega decks e external_keys já existentes para idempotência
    deck_cache: dict[str, int] = {
        slug: did for did, slug in cur.execute("SELECT id, slug FROM study_flashcard_decks").fetchall()
    }
    seen_external_keys: set[str] = {
        k for (k,) in cur.execute("SELECT external_key FROM study_flashcards").fetchall()
    }
    seen_content_hashes: set[str] = set()

    total_inserted = 0
    total_skipped_dup = 0
    total_media_urls = set()
    files_processed = 0

    for origem, folder in SOURCES:
        if not folder.exists():
            print(f"Aviso: pasta não encontrada: {folder}")
            continue

        apkg_files = sorted(folder.rglob("*.apkg"), key=file_priority)
        for apkg_path in apkg_files:
            files_processed += 1
            with zipfile.ZipFile(apkg_path, "r") as z:
                names = z.namelist()
                is_anki21b = "collection.anki21b" in names
                if is_anki21b:
                    db_bytes = zstd.decompress(z.read("collection.anki21b"))
                elif "collection.anki21" in names:
                    db_bytes = z.read("collection.anki21")
                elif "collection.anki2" in names:
                    db_bytes = z.read("collection.anki2")
                else:
                    continue
                media_map = extract_media(z, is_anki21b)
                total_media_urls.update(media_map.values())

            with tempfile.NamedTemporaryFile(delete=False, suffix=".db") as tmp:
                tmp.write(db_bytes)
                tmp_path = tmp.name

            try:
                aconn = sqlite3.connect(tmp_path)
                acur = aconn.cursor()
                tables = {
                    r[0] for r in acur.execute("SELECT name FROM sqlite_master WHERE type='table'").fetchall()
                }
                if "decks" in tables:
                    decks_by_id = {
                        int(did): name.replace("\x1f", "::")
                        for did, name in acur.execute("SELECT id, name FROM decks").fetchall()
                    }
                else:
                    decks_json = json.loads(acur.execute("SELECT decks FROM col").fetchone()[0])
                    decks_by_id = {int(k): v["name"] for k, v in decks_json.items()}

                # Mapeia note_id -> did (primeiro card da nota)
                note_deck: dict[int, int] = {}
                for nid, did in acur.execute("SELECT nid, did FROM cards ORDER BY id").fetchall():
                    if nid not in note_deck:
                        note_deck[nid] = int(did)

                # Carrega nomes de campos por notetype (quando existir)
                notetype_fields: dict[int, list[str]] = {}
                if "fields" in tables:
                    for ntid, fname in acur.execute("SELECT ntid, name FROM fields ORDER BY ntid, ord").fetchall():
                        notetype_fields.setdefault(int(ntid), []).append(fname)
                elif "col" in tables:
                    try:
                        models_json = json.loads(acur.execute("SELECT models FROM col").fetchone()[0])
                        for mid_s, mobj in models_json.items():
                            notetype_fields[int(mid_s)] = [f["name"] for f in mobj.get("flds", [])]
                    except Exception:
                        pass

                rows = acur.execute("SELECT id, guid, mid, tags, flds FROM notes ORDER BY id").fetchall()
                aconn.close()
            finally:
                os.unlink(tmp_path)

            file_inserted = 0
            for idx_row, (nid, guid, mid, tags_str, flds_raw) in enumerate(rows):
                flds = flds_raw.split("\x1f")
                did = note_deck.get(nid, 1)
                full_deck = decks_by_id.get(did, "")

                if origem == "x_resumos":
                    materia, _ = extract_deck_hierarchy(full_deck, apkg_path.stem)
                    assunto = clean_tag_assunto(tags_str, materia)
                    topico = assunto
                    frente = sanitize_html(flds[0] if len(flds) > 0 else "", media_map)
                    verso = sanitize_html(flds[1] if len(flds) > 1 else "", media_map)
                    resposta = None
                    dica = None
                    saiba_mais = None
                    tipo = "cloze" if "{{c" in frente else "basico"
                    tags_label = ""
                else:
                    materia, assunto = extract_deck_hierarchy(full_deck, apkg_path.stem)
                    field_names = [fn.lower() for fn in notetype_fields.get(int(mid), [])]

                    if len(flds) >= 6:
                        topico_raw = plain_text(flds[1])
                        topico = topico_raw[:250] if topico_raw else assunto
                        if assunto == "Geral" and topico_raw:
                            assunto = topico_raw.split(">")[0].strip()[:190] or "Geral"
                        frente = sanitize_html(flds[2], media_map)
                        if "{{c" in frente or any("cloze" in fn for fn in field_names):
                            tipo = "cloze"
                            resposta = None
                            verso = sanitize_html(flds[3], media_map)
                            dica = sanitize_html(flds[4], media_map) if len(flds) > 4 else None
                            saiba_mais = sanitize_html(flds[5], media_map) if len(flds) > 5 else None
                        else:
                            resp_raw = sanitize_html(flds[3], media_map)
                            resp_plain = plain_text(resp_raw).lower()
                            tipo = "certo_errado" if resp_plain in {"certo", "errado", "correto", "incorreto"} else "basico"
                            resposta = resp_raw or None
                            verso = sanitize_html(flds[4], media_map) if len(flds) > 4 else ""
                            dica = sanitize_html(flds[5], media_map) if len(flds) > 5 else None
                            saiba_mais = sanitize_html(flds[6], media_map) if len(flds) > 6 else None
                    else:
                        topico = assunto
                        frente = sanitize_html(flds[0] if len(flds) > 0 else "", media_map)
                        verso = sanitize_html(flds[1] if len(flds) > 1 else "", media_map)
                        resposta = None
                        dica = None
                        saiba_mais = None
                        tipo = "cloze" if "{{c" in frente else "basico"

                    tags_label = parse_tags_label(tags_str)

                frente_plain = plain_text(frente)
                if not frente_plain or "please update to the latest anki" in frente_plain.lower():
                    continue

                # Deduplicação por conteúdo dentro da mesma origem+matéria (evita duplicatas entre v3/v4/v5)
                content_sig = hashlib.sha1(
                    f"{origem}|{slugify(materia)}|{frente_plain[:180].lower()}".encode("utf-8")
                ).hexdigest()
                if content_sig in seen_content_hashes:
                    total_skipped_dup += 1
                    continue
                seen_content_hashes.add(content_sig)

                ext_key = f"{origem}:{hashlib.sha1(f'{guid}:{content_sig}'.encode('utf-8')).hexdigest()[:32]}"
                if ext_key in seen_external_keys:
                    total_skipped_dup += 1
                    continue

                deck_slug = f"{origem}:{slugify(materia)}:{slugify(assunto)}"
                deck_id = deck_cache.get(deck_slug)
                if deck_id is None:
                    cur.execute(
                        """
                        INSERT INTO study_flashcard_decks (materia, assunto, origem, slug, cards_count, created_at, updated_at)
                        VALUES (?, ?, ?, ?, 0, ?, ?)
                        """,
                        (materia, assunto, origem, deck_slug, now_iso, now_iso),
                    )
                    deck_id = int(cur.lastrowid)
                    deck_cache[deck_slug] = deck_id

                cur.execute(
                    """
                    INSERT INTO study_flashcards
                    (deck_id, external_key, tipo, topico, frente, resposta, verso, dica, saiba_mais, tags, ordem, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    """,
                    (
                        deck_id,
                        ext_key,
                        tipo,
                        topico,
                        frente,
                        resposta,
                        verso or resposta or "",
                        dica or None,
                        saiba_mais or None,
                        tags_label or None,
                        idx_row,
                        now_iso,
                        now_iso,
                    ),
                )
                seen_external_keys.add(ext_key)
                total_inserted += 1
                file_inserted += 1

            print(f"[{origem:13}] {apkg_path.name:65} -> +{file_inserted} cards")

    # Recalcula cards_count de todos os decks
    cur.execute(
        """
        UPDATE study_flashcard_decks
        SET cards_count = (
            SELECT COUNT(*) FROM study_flashcards WHERE study_flashcards.deck_id = study_flashcard_decks.id
        ),
        updated_at = ?
        """,
        (now_iso,),
    )
    # Remove eventuais decks vazios
    cur.execute("DELETE FROM study_flashcard_decks WHERE cards_count = 0")

    conn.commit()

    # Resumo final por matéria
    print("\n=== RESUMO POR MATÉRIA ===")
    rows = cur.execute(
        """
        SELECT materia, COUNT(*) as assuntos, SUM(cards_count) as cards
        FROM study_flashcard_decks
        GROUP BY materia
        ORDER BY cards DESC
        """
    ).fetchall()
    for mat, assuntos, cards in rows:
        print(f"  {mat:48} | {assuntos:3} assuntos | {cards:5} cards")

    total_decks = cur.execute("SELECT COUNT(*) FROM study_flashcard_decks").fetchone()[0]
    total_db_cards = cur.execute("SELECT COUNT(*) FROM study_flashcards").fetchone()[0]
    conn.close()

    print(
        f"\nCONCLUÍDO: arquivos={files_processed} | inseridos={total_inserted} | duplicatas_ignoradas={total_skipped_dup} | "
        f"total_banco={total_db_cards} cards em {total_decks} assuntos ({len(rows)} matérias) | midias={len(total_media_urls)}"
    )


if __name__ == "__main__":
    import_all()
