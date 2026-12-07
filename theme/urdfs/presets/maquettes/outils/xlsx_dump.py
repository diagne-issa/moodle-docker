"""Lit un classeur .xlsx sans bibliothèque externe (zip + XML) et écrit ses
feuilles en JSON : {feuille: {"rows": [[cellules...]], "merges": [...]}}.

    python3 -I xlsx_dump.py maquettes.xlsx maquettes-brut.json
"""
import json
import re
import sys
import zipfile
import xml.etree.ElementTree as ET

NS = {'m': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main',
      'r': 'http://schemas.openxmlformats.org/officeDocument/2006/relationships'}


def col(ref):
    n = 0
    for ch in re.match(r'[A-Z]+', ref).group(0):
        n = n * 26 + ord(ch) - 64
    return n - 1


def main(path, out):
    z = zipfile.ZipFile(path)
    shared = []
    if 'xl/sharedStrings.xml' in z.namelist():
        for si in ET.fromstring(z.read('xl/sharedStrings.xml')).findall('m:si', NS):
            shared.append(''.join(t.text or '' for t in si.iter('{%s}t' % NS['m'])))
    wb = ET.fromstring(z.read('xl/workbook.xml'))
    rels = ET.fromstring(z.read('xl/_rels/workbook.xml.rels'))
    target = {r.get('Id'): r.get('Target') for r in rels}
    res = {}
    for sh in wb.find('m:sheets', NS):
        name = sh.get('name')
        t = target[sh.get('{%s}id' % NS['r'])].lstrip('/')
        t = t if t.startswith('xl/') else 'xl/' + t
        root = ET.fromstring(z.read(t))
        rows = []
        for row in root.iter('{%s}row' % NS['m']):
            cells = {}
            for c in row.findall('m:c', NS):
                v = c.find('m:v', NS)
                typ = c.get('t')
                if typ == 'inlineStr':
                    val = ''.join(x.text or '' for x in c.iter('{%s}t' % NS['m']))
                elif v is None:
                    continue
                elif typ == 's':
                    val = shared[int(v.text)]
                else:
                    val = v.text
                val = (val or '').strip()
                if val:
                    cells[col(c.get('r'))] = val
            if cells:
                rows.append([cells.get(i, '') for i in range(max(cells) + 1)])
        res[name] = {'rows': rows, 'merges': [m.get('ref') for m in root.iter('{%s}mergeCell' % NS['m'])]}
    json.dump(res, open(out, 'w'), ensure_ascii=False)
    for n, d in res.items():
        print(f"{n!r}: {len(d['rows'])} lignes")


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2])
