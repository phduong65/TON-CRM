"""Tạo phông icon Reicon đặt đúng mã ký tự của Bootstrap Icons (class bi-* giữ nguyên).

Cần: pip install fonttools brotli picosvg
Chạy từ source/: python scripts/build-icon-font.py, rồi npm run build
Thêm/đổi hình: sửa resources/icons/reicon.json. Tên không có trong đó tự hiện hình Bootstrap.
"""

import json
from pathlib import Path

from fontTools.fontBuilder import FontBuilder
from fontTools.misc.transform import Transform
from fontTools.pens.cu2quPen import Cu2QuPen
from fontTools.pens.transformPen import TransformPen
from fontTools.pens.ttGlyphPen import TTGlyphPen
from fontTools.svgLib.path import parse_path
from picosvg.svg import SVG

ROOT = Path(__file__).resolve().parents[1]
EM = 1200
ZOOM = 1.12  # Reicon chừa lề trong khung 24px, phóng nhẹ để bằng cỡ Bootstrap.


def main() -> None:
    icons = json.loads((ROOT / "resources/icons/reicon.json").read_text(encoding="utf-8"))
    codes = json.loads((ROOT / "node_modules/bootstrap-icons/font/bootstrap-icons.json").read_text())
    scale = EM / 24 * ZOOM
    offset = EM * (1 - ZOOM) / 2
    place = Transform(scale, 0, 0, -scale, offset, EM - offset)

    glyphs = {".notdef": TTGlyphPen(None).glyph()}
    cmap = {}
    for name, icon in icons.items():
        pen = TTGlyphPen(None)
        quad = Cu2QuPen(pen, max_err=1, reverse_direction=True)
        # picosvg: đổi nét vẽ, hình cơ bản, clip-path và fill-rule evenodd thành đường viền thường.
        for shape in SVG.fromstring(icon["svg"].replace("currentColor", "#000")).topicosvg().shapes():
            parse_path(shape.as_path().d, TransformPen(quad, place))
        glyphs[name] = pen.glyph()
        cmap[codes[name]] = name

    font = FontBuilder(EM, isTTF=True)
    font.setupGlyphOrder(list(glyphs))
    font.setupCharacterMap(cmap)
    font.setupGlyf(glyphs)
    table = font.font["glyf"]
    font.setupHorizontalMetrics({g: (EM, getattr(table[g], "xMin", 0)) for g in glyphs})
    font.setupHorizontalHeader(ascent=EM, descent=0)
    font.setupOS2(sTypoAscender=EM, sTypoDescender=0, sTypoLineGap=0, usWinAscent=EM, usWinDescent=0)
    font.setupNameTable({"familyName": "HRM Icons", "styleName": "Regular"})
    font.setupPost()
    font.font.flavor = "woff2"
    target = ROOT / "resources/fonts/hrm-icons.woff2"
    font.save(target)

    ranges = ", ".join(f"U+{code:X}" for code in sorted(cmap))
    face = f"""\
/* Hình Reicon thay cho Bootstrap Icons, sinh bởi scripts/build-icon-font.py. Mã ngoài unicode-range dùng phông Bootstrap. */
@font-face {{
    font-family: "bootstrap-icons";
    src: url("../fonts/hrm-icons.woff2") format("woff2");
    font-display: block;
    unicode-range: {ranges};
}}
"""
    (ROOT / "resources/css/icon-font.css").write_text(face, encoding="utf-8", newline="\n")
    print(f"{len(cmap)} icon, {target.stat().st_size // 1024} KB")


if __name__ == "__main__":
    main()
