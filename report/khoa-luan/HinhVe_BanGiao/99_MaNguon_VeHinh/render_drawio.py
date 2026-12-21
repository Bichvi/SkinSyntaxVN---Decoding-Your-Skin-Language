# -*- coding: utf-8 -*-
"""Dựng PNG từ trang HTML (viewer draw.io) bằng Chrome headless. Dùng: python render_drawio.py <thư_mục> [tỉ_lệ=2]"""
import json, os, subprocess, sys
from PIL import Image
CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"
d = sys.argv[1]; scale = float(sys.argv[2]) if len(sys.argv) > 2 else 2
sizes = json.load(open(os.path.join(d, "sizes.json")))
for name, (w, h) in sizes.items():
    page = os.path.abspath(os.path.join(d, name + ".html")).replace("\\", "/")
    out = os.path.abspath(os.path.join(d, name + "_raw.png"))
    subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", f"--force-device-scale-factor={scale}",
                    f"--window-size={w},{h}", "--virtual-time-budget=15000", f"--screenshot={out}", "file:///" + page],
                   check=True, capture_output=True, timeout=180)
    im = Image.open(out).convert("RGB")
    from PIL import ImageChops
    im = im.crop((0, 0, int(w * scale), int(h * scale)))
    bb = ImageChops.difference(im, Image.new("RGB", im.size, "white")).getbbox()
    p = int(6 * scale)
    im = im.crop((max(bb[0] - p, 0), max(bb[1] - p, 0), min(bb[2] + p, im.width), min(bb[3] + p, im.height)))
    im.save(os.path.join(d, name + ".png"), dpi=(200, 200))
    os.remove(out)
    print(name, im.size)
