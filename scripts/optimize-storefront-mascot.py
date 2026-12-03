"""Convert existing 300px mascot poses without changing canvas, alpha or geometry."""
from pathlib import Path
from PIL import Image

assets = Path(__file__).resolve().parents[1] / 'frontend/public/assets/images'
names = ['syna_talking_1', 'syna_talking_2', 'syna_listening', 'syna_greeting',
         'syna_thinking', 'syna_recommend', 'syna_processing', 'syna_active', 'syna_happy', 'syna_bye']
for name in names:
    source = assets / (name + '.png')
    target = assets / (name + '-storefront-v1.webp')
    with Image.open(source) as image:
        image.convert('RGBA').save(target, 'WEBP', quality=84, method=6)
    print(name, source.stat().st_size, target.stat().st_size)
