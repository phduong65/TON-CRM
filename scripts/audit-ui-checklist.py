"""Ensure the UI redesign checklist includes every current Blade view and icon count."""

from __future__ import annotations

import re
from pathlib import Path


SOURCE = Path(__file__).resolve().parents[1]
CHECKLIST = SOURCE.parent / "docs/03-implementation/full-ui-redesign-checklist.md"
ROW = re.compile(r"^- \[[ x]\] `([^`]+\.blade\.php)` — (\d+) tham chiếu icon$", re.M)
ICON = re.compile(r"\b(?:bi|ph)-[a-z0-9-]+\b")


def main() -> int:
    text = CHECKLIST.read_text(encoding="utf-8")
    listed_rows = ROW.findall(text)
    listed = {name: int(count) for name, count in listed_rows}
    actual = {
        path.relative_to(SOURCE / "resources/views").as_posix(): len(ICON.findall(path.read_text(encoding="utf-8")))
        for path in (SOURCE / "resources/views").rglob("*.blade.php")
    }
    errors = []
    if len(listed_rows) != len(listed):
        errors.append("The checklist contains duplicate view rows")
    for name in sorted(actual.keys() - listed.keys()):
        errors.append(f"Missing: {name}")
    for name in sorted(listed.keys() - actual.keys()):
        errors.append(f"No longer exists: {name}")
    for name in sorted(actual.keys() & listed.keys()):
        if actual[name] != listed[name]:
            errors.append(f"Icon count changed: {name}: checklist {listed[name]}, actual {actual[name]}")
    static = SOURCE / "public/html/Luat_Thuong_Phat_NhanVien.html"
    if static.is_file() and "`source/public/html/Luat_Thuong_Phat_NhanVien.html`" not in text:
        errors.append("Missing static policy HTML page")
    print(f"Checklist: {len(listed)} of {len(actual)} Blade views; {sum(actual.values())} icon references")
    for error in errors:
        print(error)
    return 1 if errors else 0


if __name__ == "__main__":
    raise SystemExit(main())
