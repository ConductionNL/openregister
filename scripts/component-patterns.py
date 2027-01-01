#!/usr/bin/env python3
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V.
"""Generate the components block of sigrid.yaml from scripts/component-map.csv (ADR-012, ADR-014).

The block is written into sigrid.yaml between the GENERATED markers (BEGIN_MARKER and END_MARKER);
the rest of sigrid.yaml is maintained by hand. The same block is written to sigrid.components.yaml,
which the backend tools (tools/sig/, scripts/component-deps.py, deptrac) read.

Every measured file in the repository belongs to one component:

- the ten functional areas over lib/, from the csv (below);
- appinfo/ and templates/ in Platform, next to lib/AppInfo, lib/Settings and lib/Sections: the
  route table and the page shells Nextcloud loads for the app;
- the frontend (src/, the hand-written scripts in js/ and css/) as one component, Frontend. It has no code dependency on the PHP
  backend, and tools/sig/frontend_components.py measures it as one component and split over the
  areas: the split exposes most of its code and has cycles between the areas;
- the flow code runner ExApp (exapps/), a separately deployed Node service, as CodeRunner.

The functional components of ADR-012 are defined by file pattern over the
unchanged Nextcloud layout. The `component` column of scripts/component-map.csv
names the component of every PHP file under lib/ (lib/Migration excepted: Sigrid
excludes it). A row whose `file` ends in `/` is a directory row: it covers every
file under that directory, recursively, unless a file row or a deeper directory
row covers the file. A directory row is only correct when the whole directory
belongs to one component; lib/Kernel/, lib/Support/ and lib/Contract/ are such
rows, so a file moved into them needs no row of its own.

The patterns are built the way sig-measure/components.yaml was built:

- Kernel is listed first, then the other components in a fixed order.
- In the flat layer directories (FLAT below) one alternation of class names per
  component and directory: `.*/lib/Db/(Foo|Bar)[.]php`.
- Every other directory whose files share one component is one pattern
  `.*/lib/<dir>/[^/]*`; a directory whose files do not gets one pattern per file.
- lib/Kernel and lib/Support are recursive (`.*/lib/Kernel/.*`), because the
  contract lanes add subdirectories to them (Kernel/Context, Support/Jobs, ...).

Usage:
    python3 scripts/component-patterns.py                 # write the block into sigrid.yaml and sigrid.components.yaml
    python3 scripts/component-patterns.py --rows          # exit 1 when a file has no component; writes nothing
    python3 scripts/component-patterns.py --out-dir DIR   # write both files into DIR instead (the repository is untouched)
    python3 scripts/component-patterns.py --check         # exit 1 when either is stale or a file has no component

The two yaml files are generated, and a pull request does not commit them (openregister#20275): a
parallel slice that regenerates them conflicts with every other open slice. A pull request adds
only its own rows to scripts/component-map.csv. CI generates the files before it reads them
(.github/workflows/modularity.yml; tests/Unit/Architecture/ComponentDefinitionTest.php through
--out-dir), and .github/workflows/component-files.yml regenerates and commits them once after
each merge. Run the script locally when a tool you run by hand reads them.

Stale rows (a file that moved away or was deleted) are reported, never fatal, so
lanes that move files do not collide on the csv. A file without a row is fatal:
add a row for it (or a directory row when its whole directory is one component).
tests/Unit/Architecture/ComponentDefinitionTest.php enforces the same rules.
"""

from __future__ import annotations

import csv
import os
import re
import sys
from collections import defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
LIB = ROOT / "lib"
MAP_FILE = ROOT / "scripts" / "component-map.csv"
OUT_FILE = ROOT / "sigrid.components.yaml"
SIGRID_FILE = ROOT / "sigrid.yaml"

# Kernel first, so its patterns are read first; the order of the rest is fixed for a stable diff.
ORDER = ["Kernel", "Core", "Processes", "Configuration", "Compliance", "Integrations", "Files", "Search", "Notifications", "Platform"]

# The components outside lib/ and the patterns they add, after the csv-derived ones. Every pattern
# names a file type, so no pattern puts a PHP file and a frontend file in one component.
EXTRA = {
    "Platform": [".*/appinfo/[^/]*[.]php", ".*/templates/.*[.]php", ".*/lean[.]php"],
    "Frontend": [".*/src/.*[.](js|mjs|cjs|jsx|ts|tsx|vue|css|scss)", ".*/js/[^/]*[.](js|mjs)", ".*/css/.*[.]css"],
    "CodeRunner": [".*/exapps/.*[.](js|mjs|cjs|ts)"],
    # The official client libraries (openspec/changes/api-client-libraries): their own packages.
    # One component per language family, as ComponentDefinitionTest requires.
    "TypeScriptClient": [".*/clients/ts/.*[.](js|mjs|cjs|ts)"],
    "PythonClient": [".*/clients/python/.*[.]py"],
}
# Patterns an EXTRA component must leave to another: clients/ts/src would otherwise also be Frontend.
EXTRA_EXCLUDE = {"Frontend": [".*/clients/.*"]}
COMPONENTS = ORDER + [name for name in EXTRA if name not in ORDER]

BEGIN_MARKER = "# BEGIN GENERATED components: scripts/component-patterns.py writes this block. Do not edit by hand.\n"
END_MARKER = "# END GENERATED components\n"

# The Nextcloud layer directories: one alternation of class names per component.
FLAT = {
    "lib/BackgroundJob",
    "lib/BulkAction",
    "lib/Command",
    "lib/Controller",
    "lib/Db",
    "lib/Event",
    "lib/Exception",
    "lib/Listener",
    "lib/Repair",
    "lib/Service",
}

# Matched recursively, so subdirectories the contract lanes add need no new pattern.
RECURSIVE = {"lib/Kernel": "Kernel", "lib/Support": "Kernel"}

# A contract an area offers others lives in lib/Kernel/Contracts/<Area>/ and belongs to that area
# (hydra ADR-119 Decision 1), so a call through it counts as a line to its owner. These directories
# are matched recursively for their area and excluded from Kernel's recursive pattern.
OWNED_CONTRACTS = "lib/Kernel/Contracts"

# Sigrid excludes migrations by default; they belong to no component.
EXCLUDED = ("lib/Migration/",)

HEADER = """# Components of OpenRegister (ADR-012 Rule 1, ADR-014): the ten functional areas over the
# unchanged Nextcloud layout, appinfo/ and templates/ in Platform, the frontend as Frontend and the
# flow code runner ExApp as CodeRunner.
#
# GENERATED by scripts/component-patterns.py from the `component` column of
# scripts/component-map.csv. Do not edit by hand: change the csv and rerun the script.
# This block is identical to the generated block in sigrid.yaml, which is the definition the
# external maintainability scan reads; this copy is what the backend tools read.
# tests/Unit/Architecture/ComponentDefinitionTest.php fails when either is stale.
"""

BLOCK_INTRO = """# Kernel is listed first. Every measured file (lib/Migration excepted, which the scan excludes
# by default) matches exactly one component; nothing falls in a Remainder.
components:
"""


def lib_files() -> list[str]:
    """Every PHP file under lib/, as `lib/...`, sorted; lib/Migration excepted."""
    found = []
    for directory, _dirs, files in os.walk(LIB):
        for name in files:
            if name.endswith(".php"):
                rel = os.path.relpath(os.path.join(directory, name), ROOT).replace(os.sep, "/")
                if not rel.startswith(EXCLUDED):
                    found.append(rel)
    return sorted(found)


def read_rows(map_file: Path = MAP_FILE) -> tuple[dict[str, str], dict[str, str]]:
    """Return (file rows, directory rows) as `lib/...` path => component."""
    files: dict[str, str] = {}
    dirs: dict[str, str] = {}
    with open(map_file, encoding="utf-8", newline="") as handle:
        for row in csv.DictReader(handle):
            component = (row.get("component") or "").strip()
            path = "lib/" + row["file"].strip()
            if component == "":
                raise SystemExit(f"{map_file.name}: row {row['file']} has no component")
            if component not in ORDER:
                raise SystemExit(f"{map_file.name}: row {row['file']} names unknown component {component}")
            if path.endswith("/"):
                dirs[path.rstrip("/")] = component
            else:
                files[path] = component
    return files, dirs


def contract_owner(path: str) -> str | None:
    """The area that owns a file under lib/Kernel/Contracts/<Area>/, if any."""
    prefix = OWNED_CONTRACTS + "/"
    if not path.startswith(prefix):
        return None
    head = path[len(prefix):].split("/")[0]
    return head if head in ORDER and head != "Kernel" and "/" in path[len(prefix):] else None


def assign(files: list[str], file_rows: dict[str, str], dir_rows: dict[str, str]) -> tuple[dict[str, str], list[str]]:
    """Return (path => component, paths without a row). An owned contract goes to its area; otherwise a
    file row wins over the deepest directory row."""
    assigned: dict[str, str] = {}
    missing: list[str] = []
    for path in files:
        owner = contract_owner(path)
        if owner is not None:
            assigned[path] = owner
            continue
        if path in file_rows:
            assigned[path] = file_rows[path]
            continue
        directory = os.path.dirname(path)
        while directory not in ("lib", ""):
            if directory in dir_rows:
                assigned[path] = dir_rows[directory]
                break
            directory = os.path.dirname(directory)
        else:
            missing.append(path)
    return assigned, missing


def esc(path: str) -> str:
    """Escape regex metacharacters the way the design did: `.` becomes `[.]`."""
    return re.sub(r"([.\[\]()+?^$])", lambda match: "[" + match.group(1) + "]", path)


def recursive_root(directory: str) -> str | None:
    """The RECURSIVE directory a directory lies in, if any."""
    for root in RECURSIVE:
        if directory == root or directory.startswith(root + "/"):
            return root
    return None


def render(assigned: dict[str, str]) -> str:
    """Render the components block for a complete assignment."""
    by_dir: dict[str, dict[str, list[str]]] = defaultdict(lambda: defaultdict(list))
    for path, component in assigned.items():
        by_dir[os.path.dirname(path)][component].append(path)

    patterns: dict[str, list[str]] = defaultdict(list)
    excludes: dict[str, list[str]] = defaultdict(list)
    emitted_roots: set[str] = set()
    owned = sorted({contract_owner(p) for p in assigned if contract_owner(p)})
    for area in owned:
        patterns[area].append(f".*/{esc(OWNED_CONTRACTS)}/{area}/.*")
    if owned:
        excludes["Kernel"].append(f".*/{esc(OWNED_CONTRACTS)}/({'|'.join(owned)})/.*")
    for directory in sorted(by_dir):
        components = by_dir[directory]
        if any(contract_owner(p) for ps in components.values() for p in ps):
            continue
        root = recursive_root(directory)
        if root is not None:
            if set(components) != {RECURSIVE[root]}:
                stray = sorted(p for c, ps in components.items() if c != RECURSIVE[root] for p in ps)
                raise SystemExit(f"{root} is matched recursively as {RECURSIVE[root]}, but the csv puts these elsewhere: {stray}")
            if root not in emitted_roots:
                patterns[RECURSIVE[root]].append(f".*/{esc(root)}/.*")
                emitted_roots.add(root)
            continue
        if directory in FLAT:
            for component in sorted(components):
                stems = sorted(os.path.basename(path)[:-4] for path in components[component])
                patterns[component].append(f".*/{esc(directory)}/({'|'.join(stems)})[.]php")
            continue
        if len(components) == 1:
            (component,) = components
            patterns[component].append(f".*/{esc(directory)}/[^/]*")
            continue
        for component in sorted(components):
            for path in sorted(components[component]):
                patterns[component].append(f".*/{esc(path)}")

    for component, extra in EXTRA.items():
        patterns[component].extend(extra)
    for component, extra in EXTRA_EXCLUDE.items():
        excludes[component].extend(extra)

    out = [BLOCK_INTRO]
    for component in COMPONENTS:
        out.append(f"  - name: {component}\n")
        out.append("    include:\n")
        for pattern in patterns[component]:
            out.append(f'      - "{pattern}"\n')
        if excludes[component]:
            out.append("    exclude:\n")
            for pattern in excludes[component]:
                out.append(f'      - "{pattern}"\n')
    return "".join(out)


def build() -> tuple[str, list[str], list[str]]:
    """Return (components block, files without a row, stale rows)."""
    files = lib_files()
    file_rows, dir_rows = read_rows()
    assigned, missing = assign(files, file_rows, dir_rows)
    present = set(files)
    stale = sorted(path for path in file_rows if path not in present and not path.startswith(EXCLUDED))
    stale += sorted(d + "/" for d in dir_rows if not (ROOT / d).is_dir())
    return render(assigned), missing, stale


def with_block(text: str, block: str) -> str:
    """sigrid.yaml's text with the generated block between the markers replaced by `block`."""
    begin, end = text.find(BEGIN_MARKER), text.find(END_MARKER)
    if begin < 0 or end < begin:
        raise SystemExit(f"{SIGRID_FILE.name} has no GENERATED components markers: add the two marker lines")
    return text[:begin + len(BEGIN_MARKER)] + block + text[end:]


def option(argv: list[str], name: str) -> str | None:
    """The value after `name` in argv (`--name VALUE` or `--name=VALUE`), or None."""
    for i, arg in enumerate(argv):
        if arg == name:
            if i + 1 >= len(argv):
                raise SystemExit(f"{name} needs a value")
            return argv[i + 1]
        if arg.startswith(name + "="):
            return arg[len(name) + 1:]
    return None


def main(argv: list[str]) -> int:
    block, missing, stale = build()
    content = HEADER + "\n" + block
    sigrid_now = SIGRID_FILE.read_text(encoding="utf-8")
    sigrid = with_block(sigrid_now, block)
    for path in stale:
        print(f"stale row (no such file under lib/; remove the row when convenient): {path[4:]}", file=sys.stderr)
    if missing:
        for path in missing:
            top = path[4:].split("/")[0]
            print(f"no component for {path}: add the row `{path[4:]},,{top},,,,,<component>` to scripts/component-map.csv", file=sys.stderr)
        return 1
    if "--rows" in argv:
        print("every measured file has a component")
        return 0
    if "--check" in argv:
        current = OUT_FILE.read_text(encoding="utf-8") if OUT_FILE.exists() else ""
        stale_files = [name for name, now, want in ((OUT_FILE.name, current, content), (SIGRID_FILE.name, sigrid_now, sigrid))
                       if now != want]
        for name in stale_files:
            print(f"{name} is stale: run python3 scripts/component-patterns.py", file=sys.stderr)
        return 1 if stale_files else 0
    out_dir = option(argv, "--out-dir")
    out_file, sigrid_file = OUT_FILE, SIGRID_FILE
    if out_dir is not None:
        Path(out_dir).mkdir(parents=True, exist_ok=True)
        out_file, sigrid_file = Path(out_dir) / OUT_FILE.name, Path(out_dir) / SIGRID_FILE.name
    out_file.write_text(content, encoding="utf-8")
    sigrid_file.write_text(sigrid, encoding="utf-8")
    print(f"wrote {out_file} and the components block of {sigrid_file}")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
