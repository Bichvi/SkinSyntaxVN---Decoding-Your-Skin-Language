"""Build smaller icon faces from local sources; retain every other glyph via original fonts.

Offline developer utility, never run by HTTP or container startup. Requires the existing
FontTools/WOFF2 tooling. Original SIL OFL / Bootstrap MIT license metadata is retained.
"""
from __future__ import annotations

import hashlib
import json
import re
from pathlib import Path

from fontTools import subset
from fontTools.pens.recordingPen import DecomposingRecordingPen
from fontTools.ttLib import TTFont

ROOT = Path(__file__).resolve().parents[1]
ASSETS = ROOT / 'frontend/public/assets'


def ranges(points):
    result = []
    for point in sorted(points):
        if result and result[-1][1] + 1 == point:
            result[-1][1] = point
        else:
            result.append([point, point])
    return ','.join(f'U+{a:X}' if a == b else f'U+{a:X}-{b:X}' for a, b in result)


def icon_points(css: str, prefix: str, source: str):
    names = set(re.findall(r'\b' + prefix + r'-[a-z0-9-]+\b', source))
    points = set()
    for selectors, hexcode in re.findall(r'([^{}]+)\{[^{}]*?content:["\']\\([0-9a-fA-F]+)["\'][^{}]*\}', css):
        if names.intersection(name[1:] for name in re.findall(r'\.' + prefix + r'-[a-z0-9-]+', selectors)):
            points.add(int(hexcode, 16))
    return points


def verify_shapes(original, optimized, points):
    old, new = original.getBestCmap(), optimized.getBestCmap()
    old_glyphs, new_glyphs = original.getGlyphSet(), optimized.getGlyphSet()
    for code in points:
        a, b = DecomposingRecordingPen(old_glyphs), DecomposingRecordingPen(new_glyphs)
        old_glyphs[old[code]].draw(a)
        new_glyphs[new[code]].draw(b)
        assert a.value == b.value, f'Outline changed U+{code:X}'
        assert original['hmtx'][old[code]] == optimized['hmtx'][new[code]], f'Width changed U+{code:X}'
    for table in ['head', 'hhea']:
        for field in (['unitsPerEm'] if table == 'head' else ['ascent', 'descent', 'lineGap']):
            assert getattr(original[table], field) == getattr(optimized[table], field)


def main():
    # Include customer/admin templates and hand-written client handlers. Missing dynamic
    # class names still resolve through the original font's complementary unicode-range.
    source = '\n'.join(p.read_text(encoding='utf-8', errors='ignore')
                       for folder in [ROOT / 'frontend/views', ASSETS / 'js']
                       for p in sorted(folder.rglob('*')) if p.suffix in ('.php', '.js'))
    awesome = (ASSETS / 'css/fontawesome.min.css').read_text(encoding='utf-8')
    bootstrap = (ASSETS / 'css/bootstrap-icons.min.css').read_text(encoding='utf-8')
    configurations = [
        ('fa-solid-900.woff2', 'webfonts', 'Font Awesome 6 Free', 900, icon_points(awesome, 'fa', source)),
        ('fa-regular-400.woff2', 'webfonts', 'Font Awesome 6 Free', 400, icon_points(awesome, 'fa', source)),
        ('fa-brands-400.woff2', 'webfonts', 'Font Awesome 6 Brands', 400, icon_points(awesome, 'fa', source)),
        ('bootstrap-icons.woff2', 'css/fonts', 'bootstrap-icons', 400, icon_points(bootstrap, 'bi', source)),
    ]
    output = ASSETS / 'fonts/icons'
    output.mkdir(parents=True, exist_ok=True)
    lines = ['/* Generated offline by scripts/build_storefront_icon_fonts.py. Original fonts remain the complete fallback.',
             ' * Font Awesome Free 6.5.1: SIL OFL 1.1; Bootstrap Icons: MIT. License metadata retained in font files. */']
    manifest = []
    for filename, directory, family, weight, requested in configurations:
        path = ASSETS / directory / filename
        font = TTFont(path, recalcTimestamp=False)
        points = requested.intersection(font.getBestCmap())
        assert points, f'No icon mapping extracted for {filename}'
        options = subset.Options()
        options.recalc_timestamp = False
        options.recalc_bounds = False
        options.name_IDs = ['*']
        worker = subset.Subsetter(options=options)
        worker.populate(unicodes=points)
        reduced = TTFont(path, recalcTimestamp=False, recalcBBoxes=False)
        worker.subset(reduced)
        temporary = output / (filename + '.tmp')
        reduced.flavor = 'woff2'
        reduced.save(temporary)
        content = temporary.read_bytes()
        digest = hashlib.sha256(content).hexdigest()[:12]
        target = output / (path.stem + '-' + digest + '.woff2')
        temporary.replace(target)
        verified = TTFont(target)
        verify_shapes(font, verified, points)
        remaining = set(font.getBestCmap()) - points
        common = f"font-family:'{family}';font-style:normal;font-weight:{weight};font-display:block;"
        if remaining:
            lines.append(f"@font-face{{{common}src:url('../{directory}/{filename}') format('woff2');unicode-range:{ranges(remaining)};}}")
        lines.append(f"@font-face{{{common}src:url('../fonts/icons/{target.name}') format('woff2');unicode-range:{ranges(points)};}}")
        manifest.append({'source': f'{directory}/{filename}', 'subset': f'fonts/icons/{target.name}',
                         'original_bytes': path.stat().st_size, 'subset_bytes': len(content),
                         'verified_glyphs': len(points), 'fallback_glyphs': len(remaining),
                         'codepoints': sorted(points),
                         'fallback_probe': next((p for p in sorted(remaining) if 0xE000 <= p <= 0xF8FF), None),
                         'family': family, 'weight': weight, 'sha256': hashlib.sha256(content).hexdigest()})
    (ASSETS / 'css/storefront-icons.css').write_text('\n'.join(lines) + '\n', encoding='utf-8')
    (output / 'manifest.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
    print(json.dumps(manifest, indent=2))


if __name__ == '__main__':
    main()
