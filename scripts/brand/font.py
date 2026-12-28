"""Build the two static GD faces from the locked variable web font."""
from pathlib import Path
from shutil import copyfile
from fontTools.ttLib import TTFont
from fontTools.varLib.instancer import instantiateVariableFont

root = Path(__file__).resolve().parents[2]
src = root / 'node_modules/@fontsource-variable/plus-jakarta-sans'
out = root / 'resources/brand'
out.mkdir(parents=True, exist_ok=True)
copyfile(src / 'LICENSE', out / 'OFL.txt')
for style, weight in [('Regular', 565), ('Bold', 740)]:
    font = TTFont(src / 'files/plus-jakarta-sans-latin-wght-normal.woff2')
    instantiateVariableFont(font, {'wght': weight}, inplace=True)
    font.flavor = None
    for name in font['name'].names:
        value = {1: 'Prism Display', 2: style, 3: f'PrismDisplay-{style}',
                 4: f'Prism Display {style}', 6: f'PrismDisplay-{style}',
                 16: 'Prism Display', 17: style}.get(name.nameID)
        if value:
            name.string = value.encode(name.getEncoding())
    font.save(out / f'Prism-{style}.ttf', reorderTables=True)
