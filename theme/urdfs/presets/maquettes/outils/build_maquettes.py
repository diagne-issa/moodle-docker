"""Construit presets/maquettes/<année>.json à partir des maquettes pédagogiques.

Sources (année 2026-2027) :
  - « Maquettes pédagogiques 26-27.xlsx » (MLT, GIM, GB-BMB, M2RIS), lu par xlsx_dump.py ;
  - « MAQUETTE DE PROGRAMME LDIA V0 » (PDF) : retranscrite dans ldia_2026_2027.py.

    python3 -I xlsx_dump.py "Maquettes pédagogiques 26-27.xlsx" brut.json
    python3 -I build_maquettes.py brut.json ../2026-2027.json

Règles :
  - les lignes « CM + TD + TP » sont des totaux, pas des EC ;
  - en M2RIS, les sous-parties sans code sont rattachées à l'EC précédent ;
  - une UE sans EC devient son propre EC (stage) ;
  - dans un même semestre, une ressource répétée dans plusieurs UE (R1.01,
    SAÉ 1.02, Portfolio…) est UN seul cours : on garde son premier code, la liste
    de tous ses codes, de ses UE, et son coefficient DANS CHAQUE UE (« coefs ») ;
  - un code déjà pris sur la plateforme reçoit un suffixe (-2, -3…).
"""
import json
import re
import sys
import unicodedata

from ldia_2026_2027 import LDIA, LDIA_NAME, LDIA_RENAME

src, out = sys.argv[1], sys.argv[2]
d = json.load(open(src))

# Colonnes par format (indices relatifs à la colonne « Code UE »).
FMT = {
    'mlt': dict(coef=4, cm=5, td=6, tp=7, tpe=8, sae=9, stage=10, vht=11, credits=13),
    'gim': dict(coef=4, cm=5, td=6, tp=7, vht=8, tpe=9, credits=10),
    'mris': dict(coef=4, cm=5, td=7, tp=8, tpe=9, stage=10, vht=11, credits=14),
}
SHEETS = [
    # feuille, format, formation (nom dans Moodle), niveau
    ('Licence1 MLT (S1 & S2)', 'mlt', 'BUT Management de la Logistique et des Transports (MLT)', 'BUT 1'),
    ('Licence2 MLT (S3 & S4)', 'mlt', 'BUT Management de la Logistique et des Transports (MLT)', 'BUT 2'),
    ('Licence1 GIM  (S1 & S2)', 'gim', 'BUT Génie Industriel et Maintenance (GIM)', 'BUT 1'),
    ('Licence2 GIM  (S3 & S4)', 'gim', 'BUT Génie Industriel et Maintenance (GIM)', 'BUT 2'),
    ('Licence1 GB-BMB  (S1 & S2)', 'gim', 'BUT Génie biologique parcours Biologie médicale et biotechnologie', 'BUT 1'),
    # « Licence1 » dans le classeur par erreur : c'est le M1 du master.
    ('Licence1 M2RIS (S1 & S2)', 'mris', 'Master Innovation en soin et Recherche clinique', 'M1'),
]
NUM = re.compile(r'^-?\d+(?:[.,]\d+)?$')


def num(v):
    v = (v or '').strip().replace(',', '.')
    if not NUM.match(v):
        return None
    f = round(float(v), 2)
    return int(f) if f == int(f) else f


def clean(t):
    return re.sub(r'\s+', ' ', (t or '').replace(' ', ' ')).strip()


def norm(t):
    t = unicodedata.normalize('NFKD', t).encode('ascii', 'ignore').decode().lower()
    return re.sub(r'[^a-z0-9]', '', t)


programmes = {}
for sheet, fmt, prog, level in SHEETS:
    rows = d[sheet]['rows']
    off = next((r.index('Code UE') for r in rows if 'Code UE' in r), 0)
    cols = FMT[fmt]
    sems, sem, ue = [], None, None
    firstsem = 1 if level in ('BUT 1', 'M1', 'L1') else 3
    for row in rows:
        row = row + [''] * 20
        m = re.match(r'(?i)^semestre\s*(\d+)', clean(row[0]))
        if m:
            sem = {'name': 'S' + m.group(1), 'ues': []}
            sems.append(sem)
            ue = None
            continue
        c = [row[off + i] for i in range(16)]
        code_ue, name_ue, code_ec, name_ec = clean(c[0]), c[1], re.sub(r'\s+', '', c[2]), clean(c[3])
        if re.match(r'^[A-Z]+\d{3,}$', code_ue):
            if sem is None:
                sem = {'name': 'S%d' % firstsem, 'ues': []}
                sems.append(sem)
            lines = [line.strip() for line in name_ue.split('\n') if line.strip()]
            ue = {'code': code_ue, 'name': clean(lines[0]) if lines else code_ue,
                  'description': clean(' '.join(lines[1:])), 'credits': num(c[cols['credits']]), 'ecs': []}
            sem['ues'].append(ue)
        elif code_ue or not ue:
            continue
        if not name_ec or re.match(r'(?i)^CM *\+', name_ec):
            continue
        if not code_ec:
            if ue['ecs'] and fmt == 'mris':
                ue['ecs'][-1]['parts'].append(name_ec)
                continue
            code_ec = ue['code'] + '1'
        ec = {'code': code_ec, 'name': name_ec, 'parts': []}
        for k in ('coef', 'cm', 'td', 'tp', 'tpe', 'sae', 'stage', 'vht'):
            if k in cols:
                v = num(c[cols[k]])
                if v not in (None, 0):
                    ec[k] = v
        ue['ecs'].append(ec)
    for s in sems:
        for u in s['ues']:
            if not u['ecs']:
                u['ecs'].append({'code': u['code'] + '1', 'name': u['name'], 'parts': []})
    programmes.setdefault(prog, {'name': prog, 'levels': []})['levels'].append({'name': level, 'semestres': sems})

# Licence Data & IA (maquette PDF).
levels = {}
for (lv, sm), ues in LDIA.items():
    sem = {'name': sm, 'ues': []}
    for code, name, cr, ecs in ues:
        u = {'code': code, 'name': name, 'description': '', 'credits': cr, 'ecs': []}
        for ecode, ename, cm, td, tp, tpe, vht in ecs:
            ec = {'code': ecode, 'name': ename, 'parts': [], 'vht': vht}
            if cm == 'stage':
                ec['stage'] = 300
                ec['tpe'] = 300
            else:
                for k, v in (('cm', cm), ('td', td), ('tp', tp), ('tpe', tpe)):
                    if v:
                        ec[k] = v
            u['ecs'].append(ec)
        sem['ues'].append(u)
    levels.setdefault(lv, {'name': lv, 'semestres': []})['semestres'].append(sem)
programmes[LDIA_NAME] = {'name': LDIA_NAME, 'rename': LDIA_RENAME, 'levels': list(levels.values())}


def ref_key(name):
    """Clé d'une ressource dans un semestre : R1.01, S1.02 (SAÉ), PORTFOLIO, ou le nom."""
    m = re.match(r'(?i)^\s*(R|SA[EÉ])\s*(\d+)\s*\.\s*(\d+)', name)
    if m:
        return (m.group(1)[0].upper() + m.group(2) + '.' + m.group(3)).replace('É', 'E')
    if re.match(r'(?i)^\s*portfolio', name):
        return 'PORTFOLIO'
    return norm(name)


used_codes = set()
for p in programmes.values():
    for lv in p['levels']:
        for s in lv['semestres']:
            seen = {}
            for u in s['ues']:
                kept = []
                for ec in u['ecs']:
                    key = ref_key(ec['name'])
                    if key in seen:
                        seen[key]['ues'].append(u['code'])
                        seen[key]['codes'].append(ec['code'])
                        seen[key]['coefs'][u['code']] = ec.get('coef')
                        continue
                    ec['ues'] = [u['code']]
                    ec['codes'] = [ec['code']]
                    ec['coefs'] = {u['code']: ec.get('coef')}
                    seen[key] = ec
                    kept.append(ec)
                u['ecs'] = kept
            for ec in seen.values():
                code, n = ec['code'], 1
                while code in used_codes:
                    n += 1
                    code = '%s-%d' % (ec['code'], n)
                if code != ec['code']:
                    ec['code_origine'] = ec['code']
                    ec['code'] = code
                used_codes.add(code)

json.dump({'annee': '2026-2027',
           'source': 'Maquettes pédagogiques 26-27.xlsx ; MAQUETTE DE PROGRAMME LDIA V0',
           'programmes': list(programmes.values())}, open(out, 'w'), ensure_ascii=False, indent=1)
for p in programmes.values():
    n = sum(len(u['ecs']) for lv in p['levels'] for s in lv['semestres'] for u in s['ues'])
    print(f"{p['name'][:60]:60} cours={n}")
