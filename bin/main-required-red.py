#!/usr/bin/env python3
"""Open a priority-1 fix story for every required check that is red on a fleet app's main (Ruben, 25 Dec 2026: a red
required check on main is fixed first; PRs wait for it instead of being merged past the ruleset).

  bin/main-required-red.py            # DRY=1 prints what it would open

One story per app and check, under the app's epic (accounts/coord/stories-ledger.tsv, key app:<repo>); an open story
with the same title is left alone. REST only.
"""
import json
import os
import subprocess

# The account's own GitHub token (environment variable PAT, Ruben 25 Dec 2026) for every gh call this script makes.
if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]

ST = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
APPS = ("openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq "
        "portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq").split()
DRY = bool(os.environ.get("DRY"))


def gh(*args, data=None):
    cmd = ["gh", "api", *args] + (["--input", "-"] if data is not None else [])
    r = subprocess.run(cmd, input=json.dumps(data) if data is not None else None, capture_output=True, text=True)
    if r.returncode != 0:
        raise RuntimeError(r.stderr.strip()[:300])
    return json.loads(r.stdout) if r.stdout.strip() else {}


def epics():
    out = {}
    for line in open(os.path.join(ST, "accounts/coord/stories-ledger.tsv")):
        f = line.rstrip("\n").split("\t")
        if len(f) > 4 and f[0].startswith("app:") and f[4] == "epic":
            out[f[0][4:]] = int(f[2])
    return out


def main():
    ep, opened = epics(), 0
    for app in APPS:
        repo = f"ConductionNL/{app}"
        try:
            required = {c["context"] for r in gh(f"repos/{repo}/rules/branches/main")
                        if r["type"] == "required_status_checks" for c in r["parameters"]["required_status_checks"]}
            head = gh(f"repos/{repo}/commits/main")["sha"]
            runs = gh(f"repos/{repo}/commits/{head}/check-runs?per_page=100").get("check_runs", [])
        except RuntimeError:
            continue
        red = sorted({c["name"] for c in runs if c["name"] in required and c.get("conclusion") in ("failure", "timed_out")})
        for check in red:
            title = f"{app} main passes the required check {check}"
            q = f'repo:{repo}+is:issue+is:open+in:title+"{title}"'.replace(" ", "+")
            if gh(f"search/issues?q={q}&per_page=1").get("total_count"):
                continue
            body = (f"As a maintainer of {app}, I want the required check `{check}` green on main, so that pull "
                    f"requests merge by the ruleset instead of waiting or needing a bypass.\n\n"
                    f"## Acceptance criteria\n- [ ] **Scenario: main is green**\n  - GIVEN main at {head[:12]} fails "
                    f"`{check}`\n  - WHEN the fix is merged\n  - THEN `{check}` passes on main\n\n"
                    f"## Definition of done\n- `{check}` green on main, proven by a run link in a comment\n\n"
                    f"## Tasks\n- [ ] Read the failing job on main and find the cause\n- [ ] Fix it in a PR into main\n\n"
                    f"## Spec\nNot an OpenSpec change (main health).")
            print(f"open: {title}")
            if DRY:
                continue
            issue = gh(f"repos/{repo}/issues", "-X", "POST", data={
                "title": title, "body": body,
                "labels": ["story", "kind:fix", "priority:1", "points:3", "model:any", "status:ready"]})
            opened += 1
            if app in ep:
                try:
                    gh(f"repos/{repo}/issues/{ep[app]}/sub_issues", "-X", "POST", data={"sub_issue_id": issue["id"]})
                except RuntimeError:
                    pass
    print(f"main-required-red: opened {opened}")


if __name__ == "__main__":
    main()
