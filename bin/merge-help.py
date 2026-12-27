#!/usr/bin/env python3
"""Helpers for the laptop merge round (Ruben, 25 Dec 2026: no PR may need a bypass; GitHub merges by his ruleset).

  bin/merge-help.py auto <owner/repo#n>   # switch on GitHub auto-merge (merge commit); GitHub merges once the ruleset is met
  bin/merge-help.py kick <owner/repo#n>   # re-run cancelled checks on the head; hand back a head on which a required check never ran

`auto` needs GraphQL (the laptop's gh has it; cloud sessions do not). It is called only for a PR that passed the review
gate, so GitHub's own rules (one approval from another user on the current head, the required checks) decide the merge.
"""
import json
import os
import subprocess
import sys

# The account's own GitHub token (environment variable PAT, Ruben 25 Dec 2026) for every gh call this script makes.
if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]

HERE = os.path.dirname(os.path.abspath(__file__))


def gh(*args):
    r = subprocess.run(["gh", "api", *args], capture_output=True, text=True)
    if r.returncode != 0:
        raise RuntimeError((r.stderr or r.stdout).strip()[:300])
    return json.loads(r.stdout) if r.stdout.strip() else {}


def parse(ref):
    repo, n = ref.split("#")
    return (repo if "/" in repo else f"ConductionNL/{repo}"), int(n)


def auto(ref):
    repo, n = parse(ref)
    pr = gh(f"repos/{repo}/pulls/{n}")
    if pr.get("auto_merge"):
        print(f"{ref}: auto-merge already on")
        return
    q = ("mutation($id:ID!){enablePullRequestAutoMerge(input:{pullRequestId:$id,mergeMethod:MERGE})"
         "{pullRequest{number}}}")
    try:
        gh("graphql", "-f", f"query={q}", "-f", f"id={pr['node_id']}")
        print(f"{ref}: auto-merge on")
    except RuntimeError as e:
        print(f"{ref}: auto-merge not switched on ({e})")


def kick(ref):
    repo, n = parse(ref)
    pr = gh(f"repos/{repo}/pulls/{n}")
    head, base = pr["head"]["sha"], pr["base"]["ref"]
    runs = gh(f"repos/{repo}/actions/runs?head_sha={head}&per_page=100").get("workflow_runs", [])
    rerun = 0
    for run in runs:
        if run.get("conclusion") == "cancelled":
            try:
                gh("-X", "POST", f"repos/{repo}/actions/runs/{run['id']}/rerun")
                rerun += 1
            except RuntimeError:
                pass
    required = {c["context"] for r in gh(f"repos/{repo}/rules/branches/{base}")
                if r["type"] == "required_status_checks" for c in r["parameters"]["required_status_checks"]}
    seen = {c["name"] for c in gh(f"repos/{repo}/commits/{head}/check-runs?per_page=100").get("check_runs", [])}
    missing = sorted(required - seen)
    if missing and not runs:
        subprocess.run([sys.executable, os.path.join(HERE, "review-queue.py"), "red", ref, "--why",
                        "no CI ran on this commit, so the required checks (" + ", ".join(missing) + ") never reported; "
                        "merge the base in or push to start them"], capture_output=True)
    print(f"{ref}: re-ran {rerun} cancelled runs" + (f"; required never ran: {', '.join(missing)}" if missing else ""))


if __name__ == "__main__":
    if len(sys.argv) != 3 or sys.argv[1] not in ("auto", "kick"):
        sys.exit(__doc__)
    {"auto": auto, "kick": kick}[sys.argv[1]](sys.argv[2])
