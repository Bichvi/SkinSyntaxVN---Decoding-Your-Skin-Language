# -*- coding: utf-8 -*-
"""Chuyển SVG sang PNG bằng Chrome headless (không cần cairosvg). Dùng: python svg2png.py in.svg out.png [tỉ_lệ=2]"""
import os, re, subprocess, sys, tempfile
from PIL import Image

CHROME = r"C:\Program Files\Google\Chrome\Application\chrome.exe"


def convert(svg, png, scale=2):
    t = open(svg, encoding="utf-8").read(4000)
    w = int(float(re.search(r'<svg[^>]*\swidth="([\d.]+)', t).group(1)))
    h = int(float(re.search(r'<svg[^>]*\sheight="([\d.]+)', t).group(1)))
    tmp = tempfile.mkdtemp()
    html = os.path.join(tmp, "a.html")
    open(html, "w", encoding="utf-8").write(
        f'<html><body style="margin:0;background:#fff"><img src="file:///{os.path.abspath(svg).replace(chr(92), "/")}" width="{w}" height="{h}" style="display:block"></body></html>')
    out = os.path.join(tmp, "o.png")
    subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", f"--force-device-scale-factor={scale}",
                    f"--window-size={w},{h}", f"--screenshot={out}", "file:///" + html.replace("\\", "/")],
                   check=True, capture_output=True, timeout=120)
    im = Image.open(out).convert("RGB")
    im.crop((0, 0, w * scale, h * scale)).save(png, dpi=(200, 200))


if __name__ == "__main__":
    convert(sys.argv[1], sys.argv[2], float(sys.argv[3]) if len(sys.argv) > 3 else 2)
