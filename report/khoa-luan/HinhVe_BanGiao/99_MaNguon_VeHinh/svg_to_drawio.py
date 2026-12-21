"""Chuyển các file SVG thiết kế giao diện (chỉ gồm rect, text, line) sang file .drawio sửa được.

Mỗi khung, mỗi dòng chữ, mỗi đường kẻ thành một đối tượng riêng trong draw.io. Chữ canh giữa nằm
trong một khung nhỏ (nút bấm) được gộp vào khung đó để kéo đi cùng nhau.

Cách chạy:  python svg_to_drawio.py <thư mục chứa svg> [--overwrite]
Mặc định không ghi đè file .drawio đã có.
"""
import glob
import html
import os
import sys
import xml.etree.ElementTree as ET

NS = "{http://www.w3.org/2000/svg}"


def num(v, total=None):
    if v is None:
        return 0.0
    if v.endswith("%") and total is not None:
        return float(v[:-1]) / 100 * total
    return float(v)


def color(v):
    if v in (None, "none"):
        return "none"
    return {"white": "#FFFFFF", "black": "#000000"}.get(v, v)


def convert(svg_path, out_path):
    root = ET.parse(svg_path).getroot()
    W, H = num(root.get("width")), num(root.get("height"))
    elems = list(root)
    rects = []
    for e in elems:
        if e.tag == NS + "rect":
            x, y = num(e.get("x")), num(e.get("y"))
            w, h = num(e.get("width"), W), num(e.get("height"), H)
            rects.append({"x": x, "y": y, "w": w, "h": h, "e": e, "label": None})
    cells = []
    nid = [2]

    def new_id():
        nid[0] += 1
        return f"c{nid[0]}"

    merged = set()
    # gộp chữ canh giữa vào khung nhỏ chứa nó (nút bấm)
    for e in elems:
        if e.tag != NS + "text" or e.get("text-anchor") != "middle":
            continue
        tx, ty = num(e.get("x")), num(e.get("y"))
        best = None
        for r in rects:
            if r["label"] is None and r["h"] <= 80 and r["x"] < tx < r["x"] + r["w"] and r["y"] < ty < r["y"] + r["h"]:
                if best is None or r["w"] * r["h"] < best["w"] * best["h"]:
                    best = r
        if best is not None:
            best["label"] = e
            merged.add(id(e))

    def font_style(e):
        fs = num(e.get("font-size", "14"))
        st = f"fontFamily={e.get('font-family', 'Arial')};fontSize={fs:g};fontColor={color(e.get('fill', '#222222'))};"
        if e.get("font-weight") == "bold":
            st += "fontStyle=1;"
        return st

    for e in elems:
        tag = e.tag.replace(NS, "")
        if tag == "rect":
            r = next(r for r in rects if r["e"] is e)
            if r["x"] == 0 and r["y"] == 0 and r["w"] >= W and r["h"] >= H:
                continue  # nền trắng toàn trang
            st = f"rounded=0;whiteSpace=wrap;html=1;fillColor={color(e.get('fill'))};strokeColor={color(e.get('stroke'))};"
            if e.get("stroke"):
                st += f"strokeWidth={num(e.get('stroke-width', '1')):g};"
            val = ""
            if r["label"] is not None:
                val = html.escape(r["label"].text or "", quote=False)
                st += "align=center;verticalAlign=middle;" + font_style(r["label"])
            c = ET.Element("mxCell", id=new_id(), value=val, style=st, vertex="1", parent="1")
            ET.SubElement(c, "mxGeometry", x=f"{r['x']:g}", y=f"{r['y']:g}", width=f"{r['w']:g}", height=f"{r['h']:g}", attrib={"as": "geometry"})
            cells.append(c)
        elif tag == "text":
            if id(e) in merged:
                continue
            fs = num(e.get("font-size", "14"))
            txt = e.text or ""
            x, y = num(e.get("x")), num(e.get("y"))
            w = max(20.0, len(txt) * fs * 0.56 + 6)
            h = fs * 1.25
            anchor = e.get("text-anchor", "start")
            if anchor == "middle":
                x0, align = x - w / 2, "center"
            elif anchor == "end":
                x0, align = x - w, "right"
            else:
                x0, align = x, "left"
            st = (f"text;html=1;whiteSpace=nowrap;align={align};verticalAlign=top;spacing=0;spacingTop=0;"
                  f"spacingLeft=0;spacingRight=0;strokeColor=none;fillColor=none;" + font_style(e))
            c = ET.Element("mxCell", id=new_id(), value=html.escape(txt, quote=False), style=st, vertex="1", parent="1")
            ET.SubElement(c, "mxGeometry", x=f"{x0:g}", y=f"{y - fs * 1.0:g}", width=f"{w:g}", height=f"{h:g}", attrib={"as": "geometry"})
            cells.append(c)
        elif tag == "line":
            st = (f"endArrow=none;html=1;strokeColor={color(e.get('stroke', '#222222'))};"
                  f"strokeWidth={num(e.get('stroke-width', '1')):g};")
            c = ET.Element("mxCell", id=new_id(), value="", style=st, edge="1", parent="1")
            g = ET.SubElement(c, "mxGeometry", relative="1", attrib={"as": "geometry"})
            ET.SubElement(g, "mxPoint", x=e.get("x1"), y=e.get("y1"), attrib={"as": "sourcePoint"})
            ET.SubElement(g, "mxPoint", x=e.get("x2"), y=e.get("y2"), attrib={"as": "targetPoint"})
            cells.append(c)
        else:
            raise SystemExit(f"{svg_path}: phần tử chưa hỗ trợ <{tag}>")

    name = os.path.splitext(os.path.basename(svg_path))[0]
    mxfile = ET.Element("mxfile", host="app.diagrams.net")
    diagram = ET.SubElement(mxfile, "diagram", id=name[:40], name=name[:60])
    model = ET.SubElement(diagram, "mxGraphModel", dx="1000", dy="800", grid="1", gridSize="5", guides="1", tooltips="1",
                          connect="0", arrows="0", fold="1", page="1", pageScale="1", pageWidth=f"{W:g}",
                          pageHeight=f"{H:g}", background="#FFFFFF", math="0", shadow="0")
    root_el = ET.SubElement(model, "root")
    ET.SubElement(root_el, "mxCell", id="0")
    ET.SubElement(root_el, "mxCell", id="1", parent="0")
    root_el.extend(cells)
    ET.indent(mxfile)
    ET.ElementTree(mxfile).write(out_path, encoding="utf-8", xml_declaration=False)
    return len(cells)


if __name__ == "__main__":
    folder = sys.argv[1]
    overwrite = "--overwrite" in sys.argv
    done = skipped = 0
    for svg in sorted(glob.glob(os.path.join(folder, "*.svg"))):
        out = os.path.splitext(svg)[0] + ".drawio"
        if os.path.exists(out) and not overwrite:
            skipped += 1
            continue
        convert(svg, out)
        done += 1
    print(f"tao {done} file .drawio, bo qua {skipped} file da co")
