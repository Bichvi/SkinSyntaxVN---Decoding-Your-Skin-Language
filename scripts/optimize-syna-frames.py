"""Build the six supplied frames at a consistent scale; no AI/morphing/crop.
Run from the repository root with Pillow already installed.
"""
from pathlib import Path
from PIL import Image
import json

root=Path(__file__).resolve().parents[1]/'frontend/public/assets/images/syna-running'
output=[]
for index in range(1,7):
    source=Image.open(root/'frames'/f'frame-{index:02}.png').convert('RGBA')
    # Equal source canvases preserve pose registration and every extremity.
    source.thumbnail((256,256),Image.Resampling.LANCZOS)
    frame=Image.new('RGBA',(256,256))
    frame.alpha_composite(source,((256-source.width)//2,(256-source.height)//2))
    target=root/f'run-{index:02}-v2.webp'
    frame.save(target,'WEBP',quality=76,method=6,exact=True)
    output.append({'file':target.name,'bytes':target.stat().st_size,'width':256,'height':256})
print(json.dumps(output))
