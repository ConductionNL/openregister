#!/usr/bin/env python3
"""The merge worker (Ruben, 27 Dec 2026): run as mergingmary-conduction from a scheduled workflow in ConductionNL/hydra,
so merging no longer needs the laptop or Ruben's API budget.

  bin/auto-merge-worker.py [--max N]       # DRY=1 prints what it would do and changes nothing

For every open, non-draft PR with an approving review, into main from a feature/hotfix/dependabot/release branch or
into a workstream branch (feature/test-coverage, feature/performance, feature/refactoring), in the fleet repos:
  - it applies the pool's review gate (bin/review-queue.py: another worker approved the current head, no later change
    request), the hold and needs-ruben labels, the trusted authors and the never-land list;
  - a PR GitHub can merge now is merged with a merge commit, pinned to its head;
  - any other PR gets GitHub's auto-merge, so GitHub merges it by the ruleset once its required checks pass;
  - cancelled CI runs on its head run again, because a cancelled required check would hold it forever.
It never merges past the ruleset and never touches a conflicting PR (the review queue hands those to a worker).
Ruben decided on 27 Dec 2026 that auto-merge without "tested against the latest main" is enough.
"""
import argparse
import threading
from collections import defaultdict
from concurrent.futures import ThreadPoolExecutor
import importlib.util
import json
import os
import subprocess
import sys
import time
from datetime import datetime, timezone

if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]
HERE = os.path.dirname(os.path.abspath(__file__))
spec = importlib.util.spec_from_file_location("rq", os.path.join(HERE, "review-queue.py"))
rq = importlib.util.module_from_spec(spec)
spec.loader.exec_module(rq)
DRY = bool(os.environ.get("DRY"))
sys.stdout.reconfigure(line_buffering=True)  # every line reaches the log, even when a run is cut off
NEVER_LAND = {("openregister", n) for n in (9880, 10464, 10466, 10280, 10281, 11622)}
BASES = ("feature/test-coverage", "feature/refactoring", "feature/performance", "main", "development") + rq.PROTO_BASES


def helper(cmd, ref):
    r = subprocess.run([sys.executable, os.path.join(HERE, "merge-help.py"), cmd, ref], capture_output=True, text=True)
    return (r.stdout or r.stderr).strip().splitlines()[-1:] or [""]


# Repo and base pairs only shard 0 (Ruben's login) can merge: mergingmary's fine-grained token is refused there with
# "Resource not accessible by personal access token" (29 Dec 2026: 15 of 15 openregister refactoring PRs).
SHARD0_ONLY = {("openregister", "feature/refactoring")}


def frozen():
    """Repos whose merges are frozen (accounts/merge-freeze.txt on the state branch: `<repo> <until UTC ISO>
    [from=<UTC ISO>] <reason>`, one per line, # for comments): nothing merges into them from `from` (default now) until
    `until` (2 Jan 2027: a rename of the Tables prototype's proto/integration needed an exclusive window, and merges
    landed in the middle of it)."""
    out = {}
    try:
        for line in open(os.path.join(rq.ST, "accounts", "merge-freeze.txt")):
            parts = line.split("#")[0].split()
            if len(parts) >= 2:
                try:
                    until = rq.ts(parts[1])
                except ValueError:
                    continue
                now = datetime.now(timezone.utc)
                start = next((p[5:] for p in parts[2:] if p.startswith("from=")), None)
                try:
                    start = rq.ts(start) if start else now
                except ValueError:
                    continue
                if start <= now < until:
                    out[parts[0]] = until
    except OSError:
        pass
    return out


def handed_off():
    """PRs another shard could not merge with its token (MERGE_HANDOFF names the file; one owner/repo#n per line)."""
    try:
        return {l.strip() for l in open(os.environ.get("MERGE_HANDOFF", ""))}
    except OSError:
        return set()


def in_shard(repo, base=""):
    """MERGE_SHARD=i/n keeps the repos whose place in rq.REPOS is i modulo n, so n workers with their own API budgets
    merge side by side without racing on one PR (29 Dec 2026: one login's 5,000 calls an hour capped merging)."""
    shard = os.environ.get("MERGE_SHARD", "")
    if not shard:
        return True
    i, n = (int(x) for x in shard.split("/"))
    if (repo, base) in SHARD0_ONLY:
        return i == 0
    return sorted(rq.REPOS).index(repo) % n == i


def approved_prs():
    """(repo, number, changes) of open, non-draft PRs with an approving review, per base, and of those whose change
    request GitHub still holds (changes True: a worker's later approval may supersede it); a few search calls in all."""
    seen, handoff = [], handed_off()
    for base, review in ((b, v) for v in ("approved", "changes_requested") for b in BASES):
        for page in range(1, 11):
            try:
                res = rq.gh(f"search/issues?q=org:{rq.ORG}+is:pr+is:open+draft:false+review:{review}+base:{base}"
                            f"&sort=created&order=asc&per_page=100&page={page}")
            except RuntimeError:
                break
            for i in res.get("items", []):
                r = i["repository_url"].rsplit("/", 1)[-1]
                if r in rq.REPOS and r not in rq.NEVER and (r, i["number"]) not in NEVER_LAND:
                    # A PR another shard's token was refused on goes to shard 0, whatever its repo (29 Dec 2026:
                    # mergingmary's token was refused on some openregister and dossiq PRs with no pattern found).
                    gone = f"{rq.ORG}/{r}#{i['number']}" in handoff
                    if (os.environ.get("MERGE_SHARD", "0/").startswith("0/") and gone) or (not gone and in_shard(r, base)):
                        seen.append((r, i["number"], review == "changes_requested"))
            if len(res.get("items", [])) < 100:
                break
            time.sleep(2)
    return seen


def supersede(r, n, valid, ref):
    """Dismiss the change requests of worker accounts that a later approval by another worker answered (Ruben, 1 Jan
    2027: "worker reviewers may bypass each other but not humans"); GitHub keeps a change request until its own
    reviewer reviews again, and many requesters were accounts out of tokens. True when nothing blocks any more; False
    when a human's change request stands, or a worker's is newer than the approval: the PR waits."""
    workers = {p[1].lower() for p in (l.split() for l in rq.lines("worker-logins.tsv")) if len(p) >= 2}
    latest = {}
    try:
        revs = rq.gh(f"repos/{rq.ORG}/{r}/pulls/{n}/reviews?per_page=100", paginate=True)
    except RuntimeError:
        return False
    for rv in revs:
        if rv.get("state") in ("APPROVED", "CHANGES_REQUESTED", "DISMISSED"):
            latest[(rv.get("user") or {}).get("login", "").lower()] = rv
    stale = {login: rv for login, rv in latest.items() if rv["state"] == "CHANGES_REQUESTED"}
    approved_at = valid[-1]["at"] if valid else None
    if any(login not in workers for login in stale) or approved_at is None \
            or any(rq.ts(rv["submitted_at"]) >= approved_at for rv in stale.values()):
        return False
    for login, rv in stale.items():
        if DRY:
            print(f"{ref}: would dismiss the change request of {login} (review {rv['id']})")
            continue
        try:
            rq.gh(f"repos/{rq.ORG}/{r}/pulls/{n}/reviews/{rv['id']}/dismissals", "-X", "PUT",
                  data={"event": "DISMISS", "message": f"Superseded: {valid[-1]['worker']} approved the fixed head "
                        "later. Worker reviews may supersede each other, a human's never (Ruben, 1 Jan 2027)."})
        except RuntimeError as e:
            print(f"{ref}: dismissal of {login}'s change request refused ({str(e)[:120]})")
            return False
        print(f"{ref}: dismissed the change request of {login}")
    return not DRY


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--max", type=int, default=1000)
    ap.add_argument("--minutes", type=float, default=25, help="stop starting new PRs after this long")
    ap.add_argument("--floor", type=int, default=1500, help="stop when fewer API calls than this are left this hour")
    a = ap.parse_args()
    deadline = time.time() + a.minutes * 60
    trusted = rq.authors()
    freeze = frozen()
    if freeze:
        print("frozen: " + ", ".join(f"{r} until {u:%Y-%m-%d %H:%M}Z" for r, u in freeze.items()))
    counts = {"merged": 0, "auto": 0, "kicked": 0, "skipped": 0}
    prs = approved_prs()
    # Start each run elsewhere in the list: the oldest approved PRs are often conflicts, which every run would retry first.
    if prs:
        k = int(time.time() // 900) * 37 % len(prs)
        prs = prs[k:] + prs[:k]
    # Six PRs at a time; merges into one repository stay one at a time, because a merge moves the base under the next
    # (28 Dec 2026: one at a time reached about 120 of 790 approved PRs per run).
    locks = defaultdict(threading.Lock)

    budget = {"left": 5000, "seen": 0}
    budget_lock = threading.Lock()

    def low_budget():
        # Read the remaining API budget every 25 PRs; a run that spent it all left the next runs with nothing for the
        # rest of the hour (28 Dec 2026: one parallel run used 5,000 calls in 20 minutes).
        with budget_lock:
            budget["seen"] += 1
            if budget["seen"] % 25 == 1:
                try:
                    budget["left"] = rq.gh("rate_limit")["resources"]["core"]["remaining"]
                except (RuntimeError, KeyError, TypeError):
                    pass
            return budget["left"] < a.floor

    def handle(r, n, changes=False):
        if time.time() > deadline or low_budget():
            return "late"
        ref = f"{rq.ORG}/{r}#{n}"
        if r in freeze:
            return "skipped"
        try:
            pr = rq.gh(f"repos/{rq.ORG}/{r}/pulls/{n}")
        except RuntimeError:
            return "skipped"
        b, h = pr["base"]["ref"], pr["head"]["ref"]
        live = "development" if r == "nextcloud-vue" else "main"
        if pr["state"] != "open" or pr["draft"] or pr["user"]["login"] not in trusted \
                or any(l["name"] in ("hold", "status:needs-ruben") for l in pr["labels"]) \
                or not rq.accepted(r, b, h):
            return "skipped"
        # A conflict is skipped before the review lookup, which costs several calls (the review queue hands it to a worker).
        mg = pr.get("mergeable_state")
        if mg == "dirty":
            return "skipped"
        state, why, valid = rq.verdict(rq.ORG, r, pr)
        if state not in ("approved", "exempt"):
            return "skipped"
        if changes and (state != "approved" or not supersede(r, n, valid, ref)):
            return "skipped"
        if DRY:
            direct = mg in ('clean', 'unstable', 'has_hooks') or rq.STREAMS.match(b)
            print(f"{ref}: {'merge' if direct else 'auto-merge'} ({mg}; {why})")
            return "skipped"
        # A workstream branch has no ruleset, so GitHub refuses auto-merge there and allows a direct merge of any PR that
        # does not conflict.
        if mg in ("clean", "unstable", "has_hooks") or rq.STREAMS.match(b):
            try:
                with locks[r]:
                    res = rq.gh(f"repos/{rq.ORG}/{r}/pulls/{n}/merge", "-X", "PUT",
                                data={"merge_method": "merge", "sha": pr["head"]["sha"]})
                print(f"{ref}: merged {res.get('sha', '')[:8]}")
                return "merged"
            except RuntimeError as e:
                print(f"{ref}: merge refused ({str(e)[:120]})")
                # mergingmary's token is refused where it lacks access, and on any PR that touches .github/workflows (no
                # `workflow` scope, 31 Dec 2026: Dependabot action bumps sat approved); shard 0 merges those.
                if ("not accessible by personal access token" in str(e) or "without `workflow`" in str(e)) \
                        and os.environ.get("MERGE_HANDOFF"):
                    with open(os.environ["MERGE_HANDOFF"], "a") as f:
                        f.write(ref + "\n")
        if rq.STREAMS.match(b):
            return "skipped"
        result = "skipped"
        if not pr.get("auto_merge"):
            print(f"{ref}: {helper('auto', ref)[0]}")
            result = "auto"
        if "re-ran 0" not in helper("kick", ref)[0]:
            counts["kicked"] += 1
        return result

    with ThreadPoolExecutor(max_workers=6) as pool:
        for res in pool.map(lambda x: handle(*x), prs[: a.max]):
            if res == "late":
                continue
            counts[res] += 1
    if time.time() > deadline or budget["left"] < a.floor:
        print(f"time or API budget used ({budget['left']} calls left), the next run continues")
    print("auto-merge-worker: " + json.dumps(counts))


if __name__ == "__main__":
    main()
