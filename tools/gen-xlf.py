#!/usr/bin/env python3
"""Generate contao/languages/{en,fr}/*.xlf from tools/labels.py. Run: python3 tools/gen-xlf.py"""
import os, sys
from xml.sax.saxutils import escape
sys.path.insert(0, os.path.dirname(__file__))
from labels import LABELS  # {file: {id: (en, fr)}}

root = os.path.join(os.path.dirname(__file__), '..', 'contao', 'languages')
for lang in ('en', 'fr'):
    os.makedirs(os.path.join(root, lang), exist_ok=True)
    for name, units in LABELS.items():
        out = ['<?xml version="1.0" encoding="UTF-8"?>',
               '<xliff version="1.2" xmlns="urn:oasis:names:tc:xliff:document:1.2">',
               f'  <file datatype="php" original="src/Resources/contao/languages/en/{name}.php" source-language="en"' + (' target-language="fr"' if lang == 'fr' else '') + '>',
               '    <body>']
        for uid, (en, fr) in units.items():
            out.append(f'      <trans-unit id="{uid}">')
            out.append(f'        <source>{escape(en)}</source>')
            if lang == 'fr':
                out.append(f'        <target>{escape(fr)}</target>')
            out.append('      </trans-unit>')
        out += ['    </body>', '  </file>', '</xliff>', '']
        with open(os.path.join(root, lang, name + '.xlf'), 'w') as f:
            f.write('\n'.join(out))
