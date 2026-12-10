"""Count Blade UI hygiene issues per directory under resources/views.

Run from source/:
  python scripts/audit-blade-ui.py            # report every directory (never fails)
  python scripts/audit-blade-ui.py --check    # only layouts/ and components/ ; exit 1 on violations

Metrics (per directory):
  hex      Tailwind arbitrary-hex class, e.g. bg-[#2F55E7]            (violation)
  style    inline style="..."                                          (informational)
  family   colour families outside the palette (blue/indigo/violet/
           purple/cyan/teal/pink)                                      (violation)
  dead     colour steps that do not exist (450/550/650/750, pcrm-950)  (violation)
  label    <label> without `for` that does not wrap a control          (violation)
"""

from __future__ import annotations

import argparse
import re
from collections import defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
VIEWS = ROOT / "resources" / "views"
CHECK_DIRS = ("layouts", "components")

HEX = re.compile(r"(?<![\w-])(?:[a-z0-9-]+:)*[a-z-]+-\[#[0-9A-Fa-f]{3,8}\]")
STYLE = re.compile(r"""\sstyle\s*=\s*["']""")
FAMILY = re.compile(r"(?<![\w-])(?:[a-z0-9-]+:)*[a-z]+-(?:blue|indigo|violet|purple|cyan|teal|pink)-\d{2,3}\b")
DEAD = re.compile(r"(?<![\w-])(?:[a-z0-9-]+:)*[a-z]+-(?:[a-z]+)-(?:450|550|650|750)\b|(?<![\w-])(?:[a-z0-9-]+:)*[a-z]+-pcrm-950\b")
LABEL = re.compile(r"<label\b([^>]*)>(.*?)</label>", re.S | re.I)
CONTROL = re.compile(r"<(?:input|select|textarea)\b|<x-[\w.-]*(?:input|select|toggle|checkbox|radio)", re.I)
BLADE_COMMENT = re.compile(r"\{\{--.*?--\}\}", re.S)


def scan(path: Path) -> dict[str, list[str]]:
    text = BLADE_COMMENT.sub("", path.read_text(encoding="utf-8", errors="replace"))
    found: dict[str, list[str]] = {k: [] for k in ("hex", "style", "family", "dead", "label")}
    found["hex"] = HEX.findall(text)
    found["style"] = STYLE.findall(text)
    found["family"] = FAMILY.findall(text)
    found["dead"] = DEAD.findall(text)
    for attrs, inner in LABEL.findall(text):
        if re.search(r"\bfor\s*=", attrs) or CONTROL.search(inner):
            continue
        found["label"].append(attrs.strip()[:40])
    return found


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--check", action="store_true", help="Check layouts/ and components/ only; nonzero exit on violations")
    args = parser.parse_args()

    totals: dict[str, dict[str, int]] = defaultdict(lambda: defaultdict(int))
    details: list[str] = []
    for path in sorted(VIEWS.rglob("*.blade.php")):
        rel = path.relative_to(VIEWS)
        group = rel.parts[0] if len(rel.parts) > 1 else "(root)"
        if args.check and group not in CHECK_DIRS:
            continue
        for key, items in scan(path).items():
            totals[group][key] += len(items)
            if args.check and items and key != "style":
                details.append(f"{rel.as_posix()}: {key} x{len(items)} {items[:3]}")

    keys = ("hex", "style", "family", "dead", "label")
    print(f"{'directory':<28}" + "".join(f"{k:>8}" for k in keys))
    for group in sorted(totals):
        print(f"{group:<28}" + "".join(f"{totals[group][k]:>8}" for k in keys))
    print(f"{'TOTAL':<28}" + "".join(f"{sum(totals[g][k] for g in totals):>8}" for k in keys))

    if args.check:
        violations = sum(totals[g][k] for g in totals for k in keys if k != "style")
        if violations:
            print("\n".join(details))
            print(f"FAIL: {violations} violation(s) (inline style is informational only).")
            return 1
        print("OK: layouts/ and components/ clean.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
