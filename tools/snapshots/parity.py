"""Compare Standalone vs TEC snapshot baselines for the same edition.

usage: python3 parity.py <tec_baseline_dir> <standalone_baseline_dir>

Whitespace is collapsed and the HTML split into tags/text before diffing
(Standalone writes its own markup), so only differences in content,
attributes, classes and order are reported. Prints one example per distinct
difference, with the number of files that show it.

Env: EVF_PARITY_SHOW (number of distinct differences to print, default 20).
"""
import difflib, os, re, sys

tec, sa = sys.argv[1], sys.argv[2]


def tokens(path):
    s = open(path, encoding="utf-8").read()
    s = re.sub(r"\s+", " ", s)
    s = re.sub(r">\s+<", "><", s)
    return [t.strip() for t in re.split(r"(<[^>]+>)", s) if t.strip()]


files = sorted(f for f in os.listdir(tec) if f.endswith(".html"))
same, differ, missing, groups = 0, 0, [], {}
for f in files:
    b = os.path.join(sa, f)
    if not os.path.exists(b):
        missing.append(f)
        continue
    x, y = tokens(os.path.join(tec, f)), tokens(b)
    if x == y:
        same += 1
        continue
    differ += 1
    for tag, i1, i2, j1, j2 in difflib.SequenceMatcher(None, x, y, autojunk=False).get_opcodes():
        if tag == "equal":
            continue
        a = " ".join(x[i1:i2])[:220]
        b2 = " ".join(y[j1:j2])[:220]
        groups.setdefault((a, b2), set()).add(f)

print(f"identical (normalized): {same}/{len(files)}   differ: {differ}   missing in standalone: {len(missing)}   distinct differences: {len(groups)}")
for (a, b2), fs in sorted(groups.items(), key=lambda kv: -len(kv[1]))[: int(os.environ.get("EVF_PARITY_SHOW", "20"))]:
    print(f"\n[{len(fs)} files, e.g. {sorted(fs)[0]}]\n  TEC: {a or '(nothing)'}\n  SA : {b2 or '(nothing)'}")
if missing:
    print("\nmissing:", ", ".join(missing[:20]))
sys.exit(0 if not differ and not missing else 1)
