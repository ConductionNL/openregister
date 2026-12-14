#!/usr/bin/env python3
# SPDX-License-Identifier: EUPL-1.2
# Copyright (C) 2026 Conduction B.V.
#
# Generates the redaction residual-leak dossier: 10 Dutch letters about 4 fictional persons and
# 2 fictional organisations, each named under several spellings, plus ground-truth.json listing
# every occurrence (letter, offset, variant, entity). Deterministic: same output on every run.
#
# Usage: python3 generate.py [outdir]   (default: ./dossier next to this script)
# Writes letter-01.txt .. letter-10.txt, ground-truth.json and, when reportlab is installed,
# letter-NN.pdf with a real text layer. Not part of any test suite.

import json
import os
import sys

PERSONS = {
    'P1': {'type': 'person', 'full': 'Johanna van der Berg', 'initials': 'J. van der Berg', 'sentence_start': 'Van der Berg',
           'surname': 'Berg', 'possessive': 'Van der Bergs', 'split': 'Johanna van der\nBerg', 'email': 'johanna.vanderberg@lindeveld.nl'},
    'P2': {'type': 'person', 'full': 'Mehmet Yılmaz', 'initials': 'M. Yılmaz', 'sentence_start': 'Yılmaz',
           'surname': 'Yilmaz', 'possessive': "Yılmaz'", 'split': 'Mehmet\nYılmaz', 'email': 'm.yilmaz@kraaijeveld-bouw.nl'},
    'P3': {'type': 'person', 'full': 'Anneke de Vries-Smit', 'initials': 'A. de Vries-Smit', 'sentence_start': 'De Vries-Smit',
           'surname': 'Vries', 'possessive': "De Vries-Smits", 'split': 'Anneke de Vries-\nSmit', 'email': 'anneke.devriessmit@gmail.com'},
    'P4': {'type': 'person', 'full': 'Kees ten Hoeve', 'initials': 'K. ten Hoeve', 'sentence_start': 'Ten Hoeve',
           'surname': 'Hoeve', 'possessive': 'Ten Hoeves', 'split': 'Kees ten\nHoeve', 'email': 'k.tenhoeve@waterbeheer-lindeveld.nl'},
}
ORGS = {
    'O1': {'type': 'organisation', 'full': 'Stichting Waterbeheer Lindeveld', 'abbreviation': 'SWL', 'domain': 'waterbeheer-lindeveld.nl'},
    'O2': {'type': 'organisation', 'full': 'Bouwbedrijf Kraaijeveld B.V.', 'abbreviation': 'BKV', 'domain': 'kraaijeveld-bouw.nl'},
}

# Each letter is a list of segments: plain text, or (entity, variant) for a name occurrence.
# Every person variant and every organisation variant occurs at least once across the dossier.
LETTERS = [
    ['Geachte mevrouw ', ('P1', 'full'), ',\n\nNaar aanleiding van uw verzoek van 3 maart bevestigen wij dat ', ('O1', 'full'),
     ' uw bezwaar heeft ontvangen. ', ('P1', 'sentence_start'), ' heeft het bezwaar per e-mail ingediend vanaf ', ('P1', 'email'),
     '.\n\nMet vriendelijke groet,\n\n', ('P4', 'initials'), '\nTeamleider vergunningen, ', ('O1', 'abbreviation'), '\n'],
    ['Aan ', ('O2', 'full'), '\nT.a.v. de heer ', ('P2', 'full'), '\n\nGeachte heer ', ('P2', 'sentence_start'), ',\n\n',
     'Het ', ('O1', 'abbreviation'), ' heeft uw offerte voor de dijkversterking ontvangen. De heer ', ('P2', 'surname'),
     ' wordt verzocht de tekeningen te sturen naar ', ('P4', 'email'), '.\n\nHoogachtend,\n\n', ('P4', 'full'), '\n'],
    ['Verslag hoorzitting bezwaar ', ('P1', 'initials'), '\n\nAanwezig: ', ('P1', 'split'), ' (bezwaarmaker), ', ('P4', 'full'),
     ' (', ('O1', 'abbreviation'), ').\n\n', ('P1', 'possessive'), ' bezwaar richt zich op de peilverhoging. Mevrouw ',
     ('P1', 'surname'), ' licht toe dat haar tuin sinds april onder water staat.\n'],
    ['Geachte mevrouw ', ('P3', 'sentence_start'), ',\n\nU schreef ons op 12 mei vanaf ', ('P3', 'email'), '. ',
     ('P3', 'possessive'), ' melding over de kade bij de Lindeweg is doorgestuurd naar ', ('O2', 'full'),
     ', de aannemer van het werk.\n\nMet vriendelijke groet,\n\n', ('P4', 'sentence_start'), '\n', ('O1', 'full'), '\n'],
    ['Interne notitie\n\nOnderwerp: klachten over ', ('O2', 'abbreviation'), '\n\nMevrouw ', ('P3', 'full'),
     ' en mevrouw ', ('P1', 'full'), ' klagen beide over geluidsoverlast. ', ('P2', 'initials'),
     ' van de aannemer heeft toegezegd de werktijden aan te passen. Contact via het domein ', ('O2', 'domain'), '.\n'],
    ['Geachte heer ', ('P2', 'full'), ',\n\n', ('P2', 'possessive'), ' planning voor fase 2 is akkoord. Wij vragen ',
     ('O2', 'abbreviation'), ' de bewoners vooraf te informeren, onder wie mevrouw ', ('P3', 'initials'),
     '.\n\nVragen kunt u stellen aan ', ('P4', 'surname'), ' via ', ('P4', 'email'), '.\n'],
    ['Besluit op bezwaar\n\nBezwaarmaker: ', ('P3', 'split'), '\n\nHet ', ('O1', 'abbreviation'), ' verklaart het bezwaar van mevrouw ',
     ('P3', 'surname'), ' gegrond. ', ('P3', 'sentence_start'), ' ontvangt een vergoeding.\n\nNamens het bestuur,\n',
     ('P4', 'split'), '\n'],
    ['E-mail\nVan: ', ('P2', 'email'), '\nAan: ', ('P1', 'email'), '\n\nBeste mevrouw ', ('P1', 'sentence_start'),
     ',\n\nNamens ', ('O2', 'full'), ' bied ik excuses aan voor de schade. ', ('P2', 'split'), '\n'],
    ['Geachte heer ', ('P4', 'sentence_start'), ',\n\nDe gemeente ontving een klacht over ', ('P4', 'possessive'),
     ' optreden tijdens de hoorzitting. Mevrouw ', ('P1', 'possessive'), ' advocaat vraagt om inzage. Post voor ',
     ('O1', 'full'), ' kan ook naar info@', ('O1', 'domain'), '.\n'],
    ['Overzicht betrokkenen\n\n- ', ('P1', 'initials'), '\n- ', ('P2', 'surname'), '\n- ', ('P3', 'email'), '\n- ',
     ('P4', 'initials'), '\n- ', ('O1', 'domain'), '\n- ', ('O2', 'domain'), '\n\n', ('P2', 'possessive'),
     ' adres is bekend bij ', ('P3', 'possessive'), ' gemachtigde, ', ('P4', 'possessive'), ' collega.\n'],
]

ENTITIES = {**PERSONS, **ORGS}


def build(outdir: str) -> list[dict]:
    os.makedirs(outdir, exist_ok=True)
    truth = []
    for n, segments in enumerate(LETTERS, start=1):
        name = 'letter-%02d' % n
        text = ''
        for segment in segments:
            if isinstance(segment, str):
                text += segment
                continue
            entity, variant = segment
            value = ENTITIES[entity][variant]
            truth.append({
                'letter': name, 'start': len(text), 'end': len(text) + len(value), 'text': value,
                'entity': entity, 'type': ENTITIES[entity]['type'], 'variant': variant,
            })
            text += value
        with open(os.path.join(outdir, name + '.txt'), 'w', encoding='utf-8') as handle:
            handle.write(text)
    with open(os.path.join(outdir, 'ground-truth.json'), 'w', encoding='utf-8') as handle:
        json.dump({'entities': ENTITIES, 'occurrences': truth}, handle, ensure_ascii=False, indent=1)
        handle.write('\n')
    return truth


def pdfs(outdir: str) -> bool:
    try:
        from reportlab.lib.pagesizes import A4
        from reportlab.pdfbase import pdfmetrics
        from reportlab.pdfbase.ttfonts import TTFont
        from reportlab.pdfgen import canvas
    except ImportError:
        return False
    font = 'Helvetica'
    for path in ('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',):
        if os.path.exists(path):
            pdfmetrics.registerFont(TTFont('DejaVu', path))
            font = 'DejaVu'
    for n in range(1, len(LETTERS) + 1):
        name = 'letter-%02d' % n
        with open(os.path.join(outdir, name + '.txt'), encoding='utf-8') as handle:
            lines = handle.read().split('\n')
        page = canvas.Canvas(os.path.join(outdir, name + '.pdf'), pagesize=A4, invariant=1)
        page.setFont(font, 11)
        y = A4[1] - 72
        for line in lines:
            page.drawString(72, y, line)
            y -= 15
        page.save()
    return True


if __name__ == '__main__':
    out = sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(os.path.abspath(__file__)), 'dossier')
    occurrences = build(out)
    print('%d letters, %d occurrences, pdf: %s' % (len(LETTERS), len(occurrences), 'yes' if pdfs(out) else 'no (reportlab missing)'))
