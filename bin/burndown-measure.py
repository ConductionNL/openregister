#!/usr/bin/env python3
"""Daily measurement for the fleet burndown dashboard (story ConductionNL/.github#1185).

Overwrites accounts/burndown/{apps,history,snapshot}.json in the {"rows": [...]} shape
described in app-lanes/prompts/burndown-measure.md. REST only (gh api), no GraphQL.

With --e2e, the e2e figures are measured: a sparse clone of each app's main
(openspec/, tests/ and the root files) is scanned by the gate-19 checker from
ConductionNL/.github (hydra-gates/scripts/lib/check_e2e_coverage.py) in report mode.
A scenario counts as covered when a running test cites it or it carries a reasoned
`@e2e exclude`, as the lane prompt asks. An app whose clone or scan fails keeps its
last value, and the script names it. With the same flag unit_line_coverage is read
from each app's committed .coverage-baseline on main (the PHPUnit line coverage the
Coverage Baseline Protection gate holds it to); an app without one reports null.

Usage: python3 bin/burndown-measure.py [--dry-run] [--e2e]   (--e2e also measures unit coverage)
"""
import datetime as dt
import glob
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile

ORG = "ConductionNL"
APPS = ("openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq "
        "pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq").split()
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DIR = os.path.join(ROOT, "accounts", "burndown")


def gh(path):
    env = dict(os.environ)
    if env.get("PAT"):
        env["GH_TOKEN"] = env["PAT"]
    out = subprocess.run(["gh", "api", path], capture_output=True, text=True, env=env, timeout=120)
    if out.returncode != 0:
        return None
    return json.loads(out.stdout)


def changes_tree(app):
    """Names under openspec/changes and under openspec/changes/archive on main."""
    top = gh(f"repos/{ORG}/{app}/contents/openspec/changes?ref=main") or []
    names = [e["name"] for e in top if e.get("type") == "dir"]
    archived = []
    arch = next((e for e in top if e.get("name") == "archive" and e.get("type") == "dir"), None)
    if arch:
        tree = gh(f"repos/{ORG}/{app}/git/trees/{arch['sha']}") or {}
        archived = [e["path"] for e in tree.get("tree", []) if e.get("type") == "tree"]
    return [n for n in names if n != "archive"], archived


def main_ci(app):
    """(state, red_jobs) of the latest ci.yml run on main that finished (cancelled and skipped runs say nothing)."""
    runs = gh(f"repos/{ORG}/{app}/actions/workflows/ci.yml/runs?branch=main&status=completed&per_page=20")
    finished = [r for r in (runs or {}).get("workflow_runs", []) if r.get("conclusion") not in ("cancelled", "skipped")]
    if not finished:
        return None, ""
    run = finished[0]
    concl = run.get("conclusion")
    state = {"success": "green", "failure": "red"}.get(concl, concl)
    red = []
    if concl == "failure":
        page = 1
        while True:
            jobs = gh(f"repos/{ORG}/{app}/actions/runs/{run['id']}/jobs?per_page=100&page={page}") or {}
            batch = jobs.get("jobs", [])
            for j in batch:
                if j.get("conclusion") == "failure":
                    name = re.sub(r"^quality / ", "", j["name"])
                    name = re.sub(r" \(.*\)$", "", name)
                    if name != "Quality Report" and name not in red:
                        red.append(name)
            if len(batch) < 100:
                break
            page += 1
    return state, ", ".join(red)


def maintainability(app):
    f = gh(f"repos/{ORG}/{app}/contents/.maintainability-floor.json?ref=main")
    if not f:
        return None
    import base64
    try:
        data = json.loads(base64.b64decode(f["content"]))
    except Exception:
        return None
    for key in ("overall", "maintainability"):
        if isinstance(data.get(key), (int, float)):
            return data[key]
        if isinstance(data.get(key), dict) and isinstance(data[key].get("value"), (int, float)):
            return data[key]["value"]
    return None


def unit_coverage(app):
    """PHPUnit line coverage % on main: the committed .coverage-baseline the coverage gate holds the app to."""
    f = gh(f"repos/{ORG}/{app}/contents/.coverage-baseline?ref=main")
    if not f:
        return None
    import base64
    try:
        value = float(base64.b64decode(f["content"]).decode().strip())
    except (KeyError, ValueError, UnicodeDecodeError):
        return None
    return value if 0 <= value <= 100 else None


def lane_passes(day):
    n = 0
    for path in glob.glob(os.path.join(ROOT, "accounts", "heartbeat", "*.log")):
        with open(path, encoding="utf-8", errors="replace") as fh:
            n += sum(1 for line in fh if day in line and " end " in line)
    return n


def git(args, cwd=None, timeout=600):
    """Run git quietly; True when it succeeded."""
    env = dict(os.environ, GIT_TERMINAL_PROMPT="0")
    try:
        return subprocess.run(["git", *args], cwd=cwd, env=env, capture_output=True,
                              timeout=timeout).returncode == 0
    except subprocess.TimeoutExpired:
        return False


def sparse_clone(repo, dest, paths):
    """A depth-1 clone of main holding only `paths` (plus the root files)."""
    url = f"https://github.com/{ORG}/{repo}"
    return (git(["clone", "-q", "--depth", "1", "--filter=blob:none", "--sparse", "--single-branch",
                 "--branch", "main", url, dest])
            and git(["sparse-checkout", "set", *paths], cwd=dest))


def e2e_counts(app, work, checker):
    """(covered, total) scenarios on the app's main by the gate-19 report, or None."""
    dest = os.path.join(work, app)
    if not sparse_clone(app, dest, ["openspec", "tests"]):
        return None
    try:
        out = subprocess.run([sys.executable, checker, "--mode", "report", dest],
                             capture_output=True, text=True, timeout=600)
        totals = json.loads(out.stdout)["totals"]
    except (subprocess.TimeoutExpired, ValueError, KeyError):
        return None
    finally:
        shutil.rmtree(dest, ignore_errors=True)
    return totals["covered"] + totals["excluded"], totals["scenarios"]


def load(name):
    with open(os.path.join(DIR, name), encoding="utf-8") as fh:
        return json.load(fh)


def save(name, data):
    text = json.dumps(data, indent=1, ensure_ascii=False) + "\n"
    json.loads(text)
    with open(os.path.join(DIR, name), "w", encoding="utf-8") as fh:
        fh.write(text)


def run(dry, measure_e2e=False):
    work = checker = None
    if measure_e2e:
        work = tempfile.mkdtemp(prefix="burndown-")
        gates = os.path.join(work, ".github")
        if sparse_clone(".github", gates, ["hydra-gates/scripts/lib"]):
            checker = os.path.join(gates, "hydra-gates", "scripts", "lib", "check_e2e_coverage.py")
        if not checker or not os.path.exists(checker):
            print("e2e: the gate-19 checker could not be fetched; e2e figures carried forward")
            checker = None
    kept = []
    today = dt.datetime.now(dt.timezone.utc).date()
    yday = today - dt.timedelta(days=1)
    old_apps = {r["app"]: r for r in load("apps.json")["rows"]}
    rows, archived_all = [], []
    for app in APPS:
        open_changes, archived = changes_tree(app)
        archived_all += archived
        state, red = main_ci(app)
        prev = old_apps.get(app, {})
        e2e = e2e_counts(app, work, checker) if checker else None
        if checker and e2e is None:
            kept.append(app)
        rows.append({
            "app": app,
            "open_changes": len(open_changes),
            "main": state,
            "red_jobs": red,
            "maintainability": maintainability(app) or prev.get("maintainability"),
            "unit_line_coverage": unit_coverage(app) if measure_e2e else prev.get("unit_line_coverage"),
            "e2e_scenarios_covered": e2e[0] if e2e else prev.get("e2e_scenarios_covered"),
            "e2e_scenarios_total": e2e[1] if e2e else prev.get("e2e_scenarios_total"),
        })
        print(f"{app}: {len(open_changes)} open, main {state}, red: {red or '-'}")

    green = sum(1 for r in rows if r["main"] == "green")
    covs = [r["unit_line_coverage"] for r in rows if isinstance(r["unit_line_coverage"], (int, float))]
    cov_avg = round(sum(covs) / len(covs), 1) if covs else None
    e2e_cov = sum(r["e2e_scenarios_covered"] or 0 for r in rows)
    e2e_tot = sum(r["e2e_scenarios_total"] or 0 for r in rows)

    hist = load("history.json")
    by_date = {r["date"]: r for r in hist["rows"]}

    def day_row(day):
        d = day.isoformat()
        row = by_date.get(d) or {"date": d}
        row["changes_archived"] = sum(1 for n in archived_all if n.startswith(d))
        by_date[d] = row
        return row

    y = day_row(yday)
    merged = gh(f"search/issues?q=org:{ORG}+is:pr+is:merged+merged:{yday.isoformat()}")
    y["prs_merged"] = merged.get("total_count") if merged else y.get("prs_merged")
    y["lane_passes"] = lane_passes(yday.isoformat())
    y.setdefault("green_apps", None)
    t = day_row(today)
    t.update({"prs_merged": None, "lane_passes": None, "green_apps": green,
              "unit_line_coverage_avg": cov_avg, "e2e_scenarios_covered": e2e_cov,
              "e2e_scenarios_total": e2e_tot})
    hist["rows"] = [by_date[k] for k in sorted(by_date)]

    perf_open = perf_done = 0
    perf = os.path.join(ROOT, "PERF-HANDOFF.md")
    if os.path.exists(perf):
        with open(perf, encoding="utf-8") as fh:
            for line in fh:
                s = line.lstrip()
                perf_open += s.startswith("- [ ]")
                perf_done += s.startswith("- [x]")
    snap = {"rows": [{
        "measured": today.isoformat(), "open_changes": sum(r["open_changes"] for r in rows),
        "apps_total": len(APPS), "apps_green": green, "perf_open": perf_open, "perf_done": perf_done,
        "unit_line_coverage_avg": cov_avg, "e2e_scenarios_covered": e2e_cov, "e2e_scenarios_total": e2e_tot,
    }]}
    print(json.dumps(snap["rows"][0]))
    if work:
        shutil.rmtree(work, ignore_errors=True)
    if checker:
        print("unit_line_coverage from each app's .coverage-baseline; e2e measured" +
              (f", except {', '.join(kept)} (kept the last value)" if kept else ""))
    else:
        print("coverage figures carried forward from the previous measurement")
    if not dry:
        save("apps.json", {"rows": rows})
        save("history.json", hist)
        save("snapshot.json", snap)


if __name__ == "__main__":
    run("--dry-run" in sys.argv, "--e2e" in sys.argv)
