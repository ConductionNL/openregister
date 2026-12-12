#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""The rating estimate of tools/sig/check_sig_maintainability.py next to a calibrated column.

    python3 tools/sig/calibrate_rating.py                       # measure this tree (two reports, a few minutes)
    python3 tools/sig/calibrate_rating.py --report r.json [--functional f.json]

The offsets in tools/sig/rating-calibration.json are the difference, per property, between the
rating the external maintainability scan published for one snapshot and our raw estimate of the
same snapshot. Calibrated = raw + offset, kept within 0.5 to 5.5.

This is a ONE-POINT calibration. It assumes the gap between the two measurements is a constant
per property, which one snapshot cannot show: the gap may scale with the code, or come from a
file scope or a unit definition that differs. Read the calibrated column as "where the scan
would land if the gap stayed what it was on that snapshot", and a change between two of our own
raw measurements as more trustworthy than either calibrated value.

`--report` is the JSON of `check_sig_maintainability.py report . --json r.json` (the component view
the tree's sigrid.yaml declares); `--functional` the same with SIG_COMPONENTS_YAML pointing at
sigrid.components.yaml, used only for the functional-view entanglement row. Without them both
reports are measured here; the functional one is skipped when sigrid.components.yaml is absent.
"""
import argparse
import json
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
APP = os.path.dirname(os.path.dirname(HERE))
sys.path.insert(0, HERE)
import check_sig_maintainability as tool  # noqa: E402

CALIBRATION = os.path.join(HERE, "rating-calibration.json")
ROWS = (("duplication", "duplication"), ("unit_size", "unit size"), ("unit_complexity", "unit complexity"),
        ("unit_interfacing", "unit interfacing"), ("module_coupling", "module coupling"),
        ("component_independence", "component independence"),
        ("component_entanglement", "entanglement (sigrid.yaml view)"),
        ("component_entanglement_functional", "entanglement (functional view)"),
        ("maintainability_p1", "maintainability, p = 1"), ("maintainability_p-1", "maintainability, p = -1"))


def load_calibration(path=CALIBRATION):
    with open(path, encoding="utf-8") as fh:
        return json.load(fh)


def raw_ratings(report, functional=None):
    """{row key: raw rating or None} from one report and, optionally, the functional-view report."""
    rating = report["rating"]
    out = {k: v["rating"] for k, v in rating["properties"].items()}
    out["maintainability_p1"] = rating["overall"]["p1"]
    out["maintainability_p-1"] = rating["overall"]["p-1"]
    out["component_entanglement_functional"] = (
        functional["rating"]["properties"]["component_entanglement"]["rating"] if functional else None)
    return out


def calibrated(raw, offset):
    if raw is None or offset is None:
        return None
    return round(max(0.5, min(5.5, raw + offset)), 2)


def table(raw, cal):
    """Markdown lines: property, raw, offset, calibrated, and the reference point it was fitted on."""
    ref = cal["reference"]
    out = [f"One-point calibration on {ref['snapshot']} ({ref['source']}, measured {ref['measured']}); "
           "calibrated = raw + offset. A constant offset is an assumption, not a measurement.", "",
           f"| property | raw estimate | offset | calibrated | scan on {ref['snapshot']} | raw on {ref['snapshot']} |",
           "|---|---|---|---|---|---|"]

    def f(x, sign=False):
        return "n/a" if x is None else (f"{x:+.2f}" if sign else f"{x:.2f}")
    for key, label in ROWS:
        p = cal["properties"].get(key)
        if p is None:
            continue
        offset = round(p["reference"] - p["raw"], 2)
        out.append(f"| {label} | {f(raw.get(key))} | {f(offset, True)} | {f(calibrated(raw.get(key), offset))} "
                   f"| {f(p['reference'])} | {f(p['raw'])} |")
    return out


def measure(app):
    lizard, why = tool.load_lizard()
    if not lizard:
        raise SystemExit(f"calibrate: tooling: {why}")
    report = tool.build_report(app, lizard, None)
    yaml = os.path.join(app, "sigrid.components.yaml")
    functional = None
    if os.path.exists(yaml):
        saved = os.environ.get("SIG_COMPONENTS_YAML")
        os.environ["SIG_COMPONENTS_YAML"] = yaml
        try:
            functional = tool.build_report(app, lizard, None)
        finally:
            if saved is None:
                os.environ.pop("SIG_COMPONENTS_YAML", None)
            else:
                os.environ["SIG_COMPONENTS_YAML"] = saved
    return report, functional


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--report")
    ap.add_argument("--functional")
    ap.add_argument("--app", default=APP)
    ap.add_argument("--calibration", default=CALIBRATION)
    args = ap.parse_args(argv)
    if args.report:
        with open(args.report, encoding="utf-8") as fh:
            report = json.load(fh)
        functional = None
        if args.functional:
            with open(args.functional, encoding="utf-8") as fh:
                functional = json.load(fh)
    else:
        report, functional = measure(os.path.abspath(args.app))
    print("\n".join(table(raw_ratings(report, functional), load_calibration(args.calibration))))
    return 0


if __name__ == "__main__":
    sys.exit(main())
