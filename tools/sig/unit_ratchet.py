#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""The unit ratchet: no change may raise the share of code in a worse risk band for unit size,
unit complexity or unit interfacing, in any language the maintainability report measures.

    python3 tools/sig/unit_ratchet.py --check            # exit 1 when a share rose above its ceiling
    python3 tools/sig/unit_ratchet.py --write-baseline   # record today's rows and any improvement
    python3 tools/sig/unit_ratchet.py --write-baseline --reset   # also accept a worse ceiling
    python3 tools/sig/unit_ratchet.py                    # print the numbers
    python3 tools/sig/unit_ratchet.py --check --full     # re-read every file, not only changed ones
    python3 tools/sig/unit_ratchet.py --new-units --base-ref origin/main   # the per-unit rule below

--new-units holds every unit a change ADDS to the five-star unit bounds (at most 15 code lines,
McCabe 5, 2 parameters, constructors included; HYDRA_GATE_SIG_MAX_NLOC / _CCN / _PARAMS override
them), and every unit it EDITS to not crossing a bound or getting worse while over one. Untouched
units and edited units not made worse are inherited. It is gate 122's unit rule, read with the
same helpers, without the duplication part.

It reads units the way tools/sig/check_sig_maintainability.py does (same file scope, same pinned
lizard, same UnitReader) and records, per production file in tools/sig/unit-baseline.json, the git
blob hash of the file, its unit lines and, per property, the unit lines above each bound
(size 15/30/60 lines, McCabe 5/10/25, 3+/5+/7+ parameters). The language totals and their shares
are summed from those rows, so they are never stored, and two changes in flight only collide in
the baseline when they touch the same file.

The baseline also holds a `ceiling`: per language and property, the share of unit lines above
each bound. --check re-reads only the files whose content differs from their baseline row (and
new files) and takes every other file from the baseline, so a pull request costs seconds. It
fails when, in any language, a share is above its ceiling by more than TOLERANCE_LINES unit lines'
worth (TOLERANCE_LINES / the language's unit lines). --write-baseline lowers a ceiling to today's
share and never raises it, so the tolerance does not add up over many changes: improvements are
kept and the slack stays TOLERANCE_LINES in total. A one-off, deliberate exception (or a new
reader version) is recorded with --reset, which sets every ceiling to today's shares.
"""
import argparse
import json
import os
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
APP = os.path.dirname(os.path.dirname(HERE))
sys.path.insert(0, HERE)
import check_sig_maintainability as tool  # noqa: E402

BASELINE = os.path.join(HERE, "unit-baseline.json")
# Slack per language, in unit lines above a bound: a new 40-line unit with McCabe 11 passes once,
# a 70-line unit fails. The ceiling never rises, so the slack is a total, not a per-change budget.
TOLERANCE_LINES = 50
# Blob hashes are kept to this many hex digits: enough to tell two versions of one file apart.
SHA_LEN = 12
PROPERTIES = {"unit_size": ("s", "nloc"), "unit_complexity": ("c", "ccn"), "unit_interfacing": ("i", "params")}


def file_row(lang, units, sha):
    """The baseline row of one file: unit lines and, per property, the unit lines above each bound."""
    row = {"sha": sha, "lang": lang, "loc": sum(u["nloc"] for u in units)}
    for prop, (short, key) in PROPERTIES.items():
        row[short] = [sum(u["nloc"] for u in units if u[key] > bound) for bound in tool.BOUNDS[prop]]
    return row


def totals(rows):
    """{lang: {"loc": n, prop: {"above": [loc...], "share": [share...]}}} summed over file rows."""
    out = {}
    for row in rows.values():
        t = out.setdefault(row["lang"], {"loc": 0, **{p: [0, 0, 0] for p in PROPERTIES}})
        t["loc"] += row["loc"]
        for prop, (short, _key) in PROPERTIES.items():
            t[prop] = [a + b for a, b in zip(t[prop], row[short])]
    for t in out.values():
        for prop in PROPERTIES:
            above = t[prop]
            t[prop] = {"above": above, "share": [round(a / t["loc"], 6) if t["loc"] else 0.0 for a in above]}
    return dict(sorted(out.items()))


def ceiling_of(now):
    """{lang: {prop: [share...]}} of one totals()."""
    return {lang: {prop: list(t[prop]["share"]) for prop in PROPERTIES} for lang, t in now.items()}


def lowered(ceiling, now, reset=False):
    """The ceiling after --write-baseline: each share lowered to today's, never raised (unless reset).
    A language that is new today gets today's shares."""
    if reset or not ceiling:
        return ceiling_of(now)
    out = {}
    for lang, shares in ceiling_of(now).items():
        old = ceiling.get(lang)
        out[lang] = shares if old is None else {p: [min(a, b) for a, b in zip(old[p], shares[p])] for p in PROPERTIES}
    return dict(sorted(out.items()))


def compare(ceiling, now, tolerance_lines=TOLERANCE_LINES):
    """(failures, notices) between a ceiling and a totals(). The tolerance of a language is
    tolerance_lines of its unit lines."""
    fail, note = [], []
    for lang, t in now.items():
        b = ceiling.get(lang)
        if not b or not t["loc"]:
            continue
        tolerance = tolerance_lines / t["loc"]
        for prop in PROPERTIES:
            for bound, old, new in zip(tool.BOUNDS[prop], b[prop], t[prop]["share"]):
                label = f"{lang} {prop.replace('_', ' ')} above {bound}"
                if new > old + tolerance:
                    fail.append(f"{label}: {old:.3%} -> {new:.3%} "
                                f"(+{round((new - old) * t['loc'])} lines' worth, slack {tolerance_lines})")
                elif (old - new) * t["loc"] >= 1:
                    note.append(f"{label} went down {old:.3%} -> {new:.3%}: --write-baseline records it")
    return fail, note


def blob_hashes(app, rels):
    """{rel: git blob hash of the working-tree file}, in one git call."""
    if not rels:
        return {}
    out = subprocess.run(["git", "-C", app, "hash-object", "--stdin-paths"], input="\n".join(rels) + "\n",
                         capture_output=True, text=True, check=True).stdout.split()
    return {rel: sha[:SHA_LEN] for rel, sha in zip(rels, out)}


def read_baseline(path):
    try:
        with open(path, encoding="utf-8") as fh:
            return json.load(fh)
    except FileNotFoundError:
        return None


def measure(app=APP, base=None, full=False):
    """(rows, re-read files, skipped files): a row for every production file, re-read where the
    content differs from `base`, and everywhere when `full` or the reader versions differ."""
    files = tool.production_files(app, tool.Scope(app))
    hashes = blob_hashes(app, sorted(files))
    old = (base or {}).get("files", {})
    if base and (base.get("lizard") != tool.LIZARD_VERSION or base.get("unit_reader") != tool.UNIT_READER_VERSION):
        full = True
    todo = [rel for rel in sorted(files) if full or rel not in old or old[rel]["sha"] != hashes[rel]
            or old[rel]["lang"] != files[rel]]
    rows = {rel: old[rel] for rel in files if rel not in todo}
    skipped = []
    if todo:
        lizard, why = tool.load_lizard()
        if not lizard:
            raise SystemExit(f"unit ratchet: tooling: {why}")
        reader = tool.UnitReader(lizard)
        for rel in todo:
            units = reader.units(rel, files[rel], tool.read_text(os.path.join(app, rel)))
            rows[rel] = file_row(files[rel], units, hashes[rel])
        skipped = reader.skipped
    return dict(sorted(rows.items())), todo, skipped


def worse_files(base_rows, rows, changed):
    """The re-read files whose lines above a bound grew, one line each."""
    out = []
    for rel in changed:
        new, old = rows[rel], base_rows.get(rel)
        grew = []
        for prop, (short, _key) in PROPERTIES.items():
            delta = [n - (old[short][i] if old else 0) for i, n in enumerate(new[short])]
            if any(d > 0 for d in delta):
                grew.append(f"{prop.replace('unit_', '')} +{'/'.join(str(d) for d in delta)}")
        if grew:
            out.append(f"  {rel}: {', '.join(grew)} lines above the bounds")
    return out


def write_baseline(path, rows, ceiling):
    """The ceiling, then one file row per line, sorted, so concurrent changes merge unless they
    touch the same file."""
    head = {"note": "Unit lines per production file above each bound of unit size (15/30/60 lines), unit "
                    "complexity (McCabe 5/10/25) and unit interfacing (3+/5+/7+ parameters). Written by "
                    "tools/sig/unit_ratchet.py --write-baseline; do not edit by hand.",
            "lizard": tool.LIZARD_VERSION, "unit_reader": tool.UNIT_READER_VERSION,
            "tolerance_lines": TOLERANCE_LINES}
    lines = ["{"] + [f" {json.dumps(k)}: {json.dumps(v)}," for k, v in head.items()] + [' "ceiling": {']
    langs = list(ceiling.items())
    for n, (lang, shares) in enumerate(langs):
        lines.append(f"  {json.dumps(lang)}: {json.dumps(shares, sort_keys=True)}{',' if n < len(langs) - 1 else ''}")
    lines += [" },", ' "files": {']
    items = list(rows.items())
    for n, (rel, row) in enumerate(items):
        lines.append(f"  {json.dumps(rel)}: {json.dumps(row, sort_keys=True)}{',' if n < len(items) - 1 else ''}")
    lines += [" }", "}"]
    with open(path, "w", encoding="utf-8") as fh:
        fh.write("\n".join(lines) + "\n")


def summary(t):
    def shares(v, prop):
        return "/".join(f"{s:.2%}" for s in v[prop]["share"])
    return "; ".join(f"{lang} {v['loc']} unit lines, size {shares(v, 'unit_size')}, complexity "
                     f"{shares(v, 'unit_complexity')}, interfacing {shares(v, 'unit_interfacing')}"
                     for lang, v in t.items())


def new_unit_findings(app, base_ref):
    """(new findings, inherited findings, error) for the units the change since `base_ref` touches."""
    rc, mb = tool.git(app, "merge-base", base_ref, "HEAD")
    if rc != 0 or not mb.strip():
        return [], [], f"the base '{base_ref}' has no merge base with HEAD"
    lizard, why = tool.load_lizard()
    if lizard is None:
        return [], [], f"lizard is not available: {why}"
    scope = tool.Scope(app)
    changed = {}
    for new, old in tool.changed_paths(app, mb.strip()).items():
        lang = scope.language(new)
        if lang and os.path.isfile(os.path.join(app, new)):
            changed[new] = (lang, old)
    new_findings, inherited = [], []
    tool.ratchet_units(app, mb.strip(), changed, tool.UnitReader(lizard), new_findings, inherited)
    return new_findings, inherited, None


def report_new_units(app, base_ref):
    """Print the --new-units verdict; 0 when no new or changed unit breaks a bound, 1 otherwise, 2 on error."""
    found, inherited, error = new_unit_findings(app, base_ref)
    if error:
        print(f"unit ratchet --new-units: {error}")
        return 2
    for f in found:
        was = f" (was {f['before']})" if f.get("before") is not None else ""
        print(f"  {f['file']}:{f['line']} {f['unit']}: {f['rule']}: {f['value']}{was}")
    if found:
        print(f"unit ratchet --new-units FAILED: {len(found)} finding(s) on new or changed units "
              f"({len(inherited)} inherited). Split the unit, or pass fewer parameters: a value object "
              "for parameters that belong together, a service split by responsibility.")
        return 1
    print(f"unit ratchet --new-units passed ({len(inherited)} inherited finding(s) not counted)")
    return 0


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--check", action="store_true")
    ap.add_argument("--write-baseline", action="store_true")
    ap.add_argument("--full", action="store_true", help="re-read every file, not only the changed ones")
    ap.add_argument("--reset", action="store_true", help="with --write-baseline: set every ceiling to today")
    ap.add_argument("--baseline", default=BASELINE)
    ap.add_argument("--app", default=APP)
    ap.add_argument("--new-units", action="store_true", help="hold new and changed units to the unit bounds")
    ap.add_argument("--base-ref", default="origin/main", help="with --new-units: the base of the change")
    args = ap.parse_args(argv)
    if args.new_units:
        return report_new_units(args.app, args.base_ref)
    base = read_baseline(args.baseline)
    rows, changed, skipped = measure(args.app, base, args.full)
    now = totals(rows)
    for s in skipped:
        print(f"skipped (lizard): {s['file']}: {s['reason']}")
    if args.write_baseline:
        old = (base or {}).get("ceiling")
        new = lowered(old, now, args.reset)
        write_baseline(args.baseline, rows, new)
        kept = "" if args.reset or not old else ("; a share rose within the slack and its ceiling was kept "
                                                  "(--reset accepts the higher share)")
        print(f"wrote {os.path.relpath(args.baseline, args.app)}: {summary(now)}"
              + (kept if new != ceiling_of(now) else ""))
        return 0
    if args.check:
        if base is None:
            print(f"unit ratchet: no baseline at {args.baseline}; run --write-baseline")
            return 1
        problems, notices = compare(base["ceiling"], now, base.get("tolerance_lines", TOLERANCE_LINES))
        for p in problems + notices:
            print(p)
        if problems:
            print("files that added lines above a bound:")
            print("\n".join(worse_files(base["files"], rows, changed))
                  or "  (none: the shares grew because lines below the bounds were removed)")
            print("unit ratchet FAILED: split the unit, or pass fewer parameters. After a deliberate "
                  "improvement: python3 tools/sig/unit_ratchet.py --write-baseline")
            return 1
        print(f"unit ratchet passed ({len(changed)} file(s) re-read): {summary(now)}")
        return 0
    print(summary(now))
    return 0


if __name__ == "__main__":
    sys.exit(main())
