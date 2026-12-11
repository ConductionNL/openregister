#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Component independence and entanglement of the frontend under two component definitions.

    python3 tools/sig/frontend_components.py [--json OUT]

The module graph has one node per measured JavaScript, TypeScript and Vue file (the scope of
tools/sig/check_sig_maintainability.py) and an edge from a file to every other measured file it
names in an `import ... from`, a bare `import '...'`, an `export ... from`, a dynamic `import()` or
a `require()`. A specifier is resolved the way webpack.config.js resolves it: relative to the
file, or `@/` for src/, trying the extensions .ts .tsx .js .jsx .vue and an `index` file. Package
imports (node_modules, @nextcloud/...) are no edge.

Two definitions are measured with the scorer's own structure() and rating scale:

- one: every frontend file in one component, as the `Frontend` component of sigrid.yaml;
- areas: the frontend split over the ten functional areas, by the feature words in the path
  (AREA_WORDS; a directory named after a kind of file, such as views/ or store/, is no feature
  word); a file without a feature word (the shell, the shared components, composables and
  helpers) goes to Kernel.

The frontend has no code dependency on the PHP backend: it talks to it over HTTP only, so neither
definition gains or loses a line to the backend.
"""
import argparse
import collections
import copy
import json
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
APP = os.path.dirname(os.path.dirname(HERE))
sys.path.insert(0, HERE)
import check_sig_maintainability as tool  # noqa: E402

FRONTEND_LANGS = ("javascript", "typescript", "vue")
EXTENSIONS = (".ts", ".tsx", ".js", ".jsx", ".vue")
SPECIFIER = re.compile(
    r"""(?:\bimport\s+(?:[^'"`;]*?\s+from\s+)?|\bexport\s+[^'"`;]*?\s+from\s+|\bimport\s*\(\s*|\brequire\s*\(\s*)['"]([^'"]+)['"]""",
    re.S,
)

# The first area whose word occurs in a path segment (lower case, file extension dropped) owns the file.
AREA_WORDS = (
    ("Compliance", ("audit", "audittrail", "objectaudittrail", "avg", "logs", "trail", "trailfilters", "trailquery",
                    "quality", "retention", "access-links", "accesslink", "accesslinks", "tokens", "tokengrant", "rbactable",
                    "rightsmatrix")),
    ("Processes", ("flows", "workflow", "task", "rules", "organisationlifecycle")),
    ("Integrations", ("source", "endpoint", "endpoints", "consumers", "webhook", "webhooks", "webhookform", "integration",
                      "integrations", "talk", "github", "gitlab", "githubpublish", "gitlabpublish", "mdm", "connections")),
    ("Configuration", ("configuration", "migrationpack", "migrationpacks", "settings", "translations", "i18n",
                       "application", "applications")),
    ("Files", ("files", "file", "files-sidebar", "mail", "mail-sidebar", "filemetadata", "savefile", "registerfilesshare")),
    ("Search", ("search", "searchtrail", "views", "view", "listfilter")),
    ("Notifications", ("notificationsubscriptions", "notifications")),
    ("Platform", ("agents", "agent", "dashboard", "reports", "user-dashboard", "reference", "roadmap", "operations",
                  "account", "graphqlexplorer")),
    ("Core", ("register", "registers", "schema", "schemas", "object", "objects", "object-relations", "object-drafts",
              "deleted", "organisation", "recordimport", "records", "recordtemplates", "recordstree",
              "propertyeditor", "propertyvalues", "publicform", "public-form", "geo", "cards", "tables")),
)


def frontend_files(app=APP):
    """{rel: language} of the measured frontend files."""
    return {rel: lang for rel, lang in tool.production_files(app, tool.Scope(app)).items()
            if lang in FRONTEND_LANGS and rel.startswith("src/")}


def resolve(app, src, spec, files):
    """The measured file a specifier names, or None."""
    if spec.startswith("@/"):
        base = "src/" + spec[2:]
    elif spec.startswith("."):
        base = os.path.normpath(os.path.join(os.path.dirname(src), spec)).replace(os.sep, "/")
    else:
        return None
    for candidate in [base] + [base + ext for ext in EXTENSIONS] + [base + "/index" + ext for ext in EXTENSIONS]:
        if candidate in files:
            return candidate
    return None


def js_dependencies(app, files):
    """{rel: set of measured files it imports}."""
    deps = {}
    for rel in files:
        text = tool.read_text(os.path.join(app, rel))
        targets = {resolve(app, rel, spec, files) for spec in SPECIFIER.findall(text)}
        deps[rel] = {t for t in targets if t and t != rel}
    return deps


# Directories named after a kind of file, not a feature: their name is no feature word.
KIND_DIRS = {"components", "views", "modals", "dialogs", "store", "modules", "services", "sidebars", "entities",
             "composables"}


def area_of(rel):
    """The functional area of a frontend file by the feature words in its path."""
    segments = [s.lower() for s in rel[len("src/"):].split("/")]
    segments[-1] = re.sub(r"[.][^.]+$", "", segments[-1])
    segments = [s for s in segments[:-1] if s not in KIND_DIRS] + segments[-1:]
    for area, words in AREA_WORDS:
        if any(s in words for s in segments):
            return area
    return "Kernel"


def measure(app, files, deps, comp):
    """The structure inputs and the estimated ratings of one component function."""
    loc = {m: len(tool.code_lines(tool.read_text(os.path.join(app, m)), files[m])) for m in deps}
    incoming = collections.defaultdict(set)
    for src, targets in deps.items():
        for t in targets:
            incoming[t].add(src)
    total = sum(loc.values()) or 1
    hidden = sum(loc[m] for m in deps if all(comp(s) == comp(m) for s in incoming[m]))
    lines = collections.Counter()
    for src, targets in deps.items():
        for t in targets:
            if comp(src) != comp(t):
                lines[(comp(src), comp(t))] += 1
    degree, kinds, examples = tool.violation_degree(dict(lines))
    cyclic_pairs = sorted({tuple(sorted(k)) for k in lines if (k[1], k[0]) in lines})
    sizes = collections.Counter()
    for m in deps:
        sizes[comp(m)] += loc[m]
    share = round(hidden / total, 4)
    return {
        "components": dict(sizes.most_common()),
        "loc": total,
        "hidden_share": share,
        "communication_lines": len(lines),
        "violation_degree": degree,
        "violations": kinds,
        "cyclic_pairs": [f"{a} <-> {b}" for a, b in cyclic_pairs],
        "independence": round(tool.interpolate(1 - share, tool.rating_caps("component_independence")), 2),
        "entanglement": round(tool.interpolate(degree, tool.rating_caps("component_entanglement")), 2),
    }


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--json", help="write the results here")
    args = ap.parse_args(argv)
    files = frontend_files()
    deps = js_dependencies(APP, files)
    out = {
        "files": len(files),
        "edges": sum(len(t) for t in deps.values()),
        "one": measure(APP, files, deps, lambda _rel: "Frontend"),
        "areas": measure(APP, files, deps, area_of),
    }
    print(f"{out['files']} frontend files, {out['edges']} import edges")
    for key in ("one", "areas"):
        v = out[key]
        print(f"{key}: {len(v['components'])} components, hidden {v['hidden_share']:.1%}, "
              f"{v['communication_lines']} lines, violation degree {v['violation_degree']:.4f}, "
              f"{len(v['cyclic_pairs'])} cyclic pairs; independence {v['independence']}, entanglement {v['entanglement']}")
    if args.json:
        with open(args.json, "w", encoding="utf-8") as fh:
            json.dump(out, fh, indent=2)
    return 0


if __name__ == "__main__":
    sys.exit(main())
