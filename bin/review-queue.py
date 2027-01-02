#!/usr/bin/env python3
"""Peer review between pool workers (accounts/WORKER.md, "Review"; Ruben, 24 Dec 2026).

  bin/review-queue.py list   --worker <name> [--limit 3] [--repos r1 r2 ...] [--live]
  bin/review-queue.py claim  <owner/repo#n> --worker <name> --login <your login>   # assign yourself, no comment
  bin/review-queue.py unclaim <owner/repo#n> --worker <name> --login <your login>
  bin/review-queue.py post   <owner/repo#n> --worker <name> --head <sha> --verdict APPROVE|CHANGES|FIXED --body-file <f> [--comments-file <json>]
  bin/review-queue.py accept <owner/repo#n> --worker <name> [--body-file <f>]   # the author takes the reviewer's fix
  bin/review-queue.py merge  <owner/repo#n>        # exit 0 merged; 5 left for the merge round; 1 not approved
  bin/review-queue.py refresh [--limit 60]         # rewrite accounts/review-queue.tsv from the search (a round calls it)
  bin/review-queue.py mine   --login <login>       # PRs assigned to you: handed back or changes requested
  bin/review-queue.py promo-check <owner/repo#n>   # a promotion's commits all came in through merged PRs (exit 0)
  bin/review-queue.py red    <owner/repo#n> --why <checks>  # hand a PR with a new red back to its author's account
  bin/review-queue.py gate   <owner/repo#n>        # exit 0: approved for the current head (or exempt); 1: not; 2: unreadable
  bin/review-queue.py author <owner/repo#n>        # the author worker

REST only (cloud workers have no GraphQL). A review is either a real GitHub review (reviewer and author are different
GitHub users) or, while both act as the same user, a PR comment of this shape:

    REVIEW: APPROVE            (or REVIEW: CHANGES)
    Reviewer: <worker>
    Head: <40-hex head sha>
    <findings>

A review covers the head it names. It stays valid while every commit added after it only brings the base in (a clean
update-branch merge); any other push makes it stale. `list` never calls update-branch: it runs bin/no-new-red.sh with
NNR_READONLY=1.
"""
import argparse
import hashlib
import itertools
import json
import time
import os
import re
import subprocess
import sys
from datetime import datetime, timedelta, timezone

# The account's own GitHub token (environment variable PAT, Ruben 25 Dec 2026) for every gh call this script makes.
if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import claimlock  # noqa: E402

ORG = "ConductionNL"
sys.stdout.reconfigure(line_buffering=True)  # rows found reach the caller even when its tool call times out
HERE = os.path.dirname(os.path.abspath(__file__))
ST = os.environ.get("STATE_DIR") or os.path.dirname(HERE)
REPOS = ("openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq "
         "portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq hydra design-system workspace-demo "
         "nextcloud-vue tables mijn-portals").split()  # mijn-portals: private, Ruben 2 Jan 2027
NEVER = {"zaakafhandelapp", "softwarecatalogus", "Softwarecatalogus", ".github"}
# The Nextcloud Tables prototype (ConductionNL/tables) lands its work on proto/integration, from fix/, feature/ and proto/
# branches; it had 15 review-fix PRs waiting with no reviewer because the queue only knew main and the streams (Ruben,
# 2 Jan 2027: "the nextcloud tables session is urgently waiting on reviews").
PROTO_BASES = ("proto/integration",)
PROTO_HEAD = re.compile(r"^(fix|feature|proto)/")


def accepted(r, b, h):
    """Is a PR from head h into base b in repo r one the pool reviews and merges?"""
    live = "development" if r == "nextcloud-vue" else "main"
    if r == "tables":
        return b in PROTO_BASES and bool(PROTO_HEAD.match(h))
    return (b == live and INTO_MAIN.match(h) is not None) or STREAMS.match(b) is not None
STREAMS = re.compile(r"^feature/(test-coverage|performance|refactoring)$")
INTO_MAIN = re.compile(r"^(feature|hotfix|dependabot)/|^release/v")
HEAD_LINE = re.compile(r"^Head:\s*([0-9a-f]{7,40})\b", re.M | re.I)
REVIEWER_LINE = re.compile(r"^Reviewer:\s*(\S+)", re.M | re.I)
WORKER_LINE = re.compile(r"^Worker:\s*`?([A-Za-z0-9_.-]+)`?", re.M | re.I)
VERDICT = re.compile(r"^\s*REVIEW:\s*(APPROVE|CHANGES|FIXED)\b")
ACCEPT = re.compile(r"^\s*ACCEPT\b")
# Readable forms (Ruben, 25 Dec 2026): the first line says the verdict, the last line who reviewed which commit.
OPENING = {"Approved.": "APPROVE", "Changes requested.": "CHANGES", "Fixed and handed back.": "FIXED"}
SIGNED = re.compile(r"^(Reviewed|Accepted) by (\S+) at ([0-9a-f]{7,40})\.?\s*$", re.M)
FOOTER = re.compile(r"Generated (with|by) .*Claude Code", re.I)
STORY_CLAIM = re.compile(r"^claim (\S+) (\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ) ([0-9a-f]{8})", re.M)
CLOSES = re.compile(r"\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?)\s+(?:([\w.-]+)/([\w.-]+))?#(\d+)", re.I)
BRANCH_WORKER = re.compile(r"[-/](ag|jc|rc|cb|cx|cc|dd|rn|bb|gm)-?([1-9]|1[0-6])(?:-|$)")  # feature/cov-scenarios-cb6-1224; bb and workers 9-16 since 29 Dec 2026
CLAIM_HOURS = 1
SHARED = "rubenvdlinde"  # the login every worker without its own GitHub user still acts as
# The review-pr skill ends every verdict body with this line (hydra review-pr Step 25). While
# accounts/review-skill-enforce.txt says "on", `post` refuses an APPROVE body without it.
SKILL_MARKER = re.compile(r"^review-pr \S+: strictness (Quick|Standard|Thorough|Strict), \d+ findings inline, "
                          r"gates (ran|ci|skipped)\s*$", re.M)


def gh(*args, data=None, paginate=False):
    cmd = ["gh", "api", *args] + (["--paginate"] if paginate else [])
    if data is not None:
        cmd += ["--input", "-"]
    out = subprocess.run(cmd, input=json.dumps(data) if data is not None else None, capture_output=True, text=True)
    if out.returncode != 0:
        raise RuntimeError(out.stderr.strip()[:400])
    txt = out.stdout.strip()
    if not txt:
        return {}
    if paginate:  # --paginate concatenates one JSON array per page
        res, dec, i = [], json.JSONDecoder(), 0
        while i < len(txt):
            page, i = dec.raw_decode(txt, i)
            res += page
            while i < len(txt) and txt[i].isspace():
                i += 1
        return res
    return json.loads(txt)


def lines(name):
    try:
        return [l.split("#")[0].strip() for l in open(os.path.join(ST, "accounts", name)) if l.split("#")[0].strip()]
    except OSError:
        return []


def authors():
    return set(lines("fleet-authors.txt")) or {SHARED}


def login_short():
    """GitHub login -> worker short (accounts/worker-logins.tsv: '<short> <login>')."""
    m = {}
    for l in lines("worker-logins.tsv"):
        p = l.split()
        if len(p) >= 2:
            m[p[1].lower()] = p[0]
    return m


def ts(s):
    return datetime.fromisoformat(s.replace("Z", "+00:00"))


def read_verdict(body):
    """(verdict, worker, sha) from a review or comment body, readable or legacy form; None when it is not one."""
    body = body or ""
    first = body.strip().splitlines()[0].strip() if body.strip() else ""
    sig = SIGNED.search(body)
    if sig and sig.group(1) == "Accepted":
        return "ACCEPT", sig.group(2), sig.group(3)
    if first in OPENING and sig:
        return OPENING[first], sig.group(2), sig.group(3)
    v, h, w, aw = VERDICT.search(body), HEAD_LINE.search(body), REVIEWER_LINE.search(body), WORKER_LINE.search(body)
    if ACCEPT.search(body) and h and aw:
        return "ACCEPT", aw.group(1), h.group(1)
    if v and h and w:
        return v.group(1), w.group(1), h.group(1)
    return None


def plain(text):
    """Text without a "Generated with Claude Code" line and the rule above it."""
    out = [l for l in (text or "").splitlines() if not FOOTER.search(l)]
    while out and out[-1].strip() in ("", "---", "___", "***"):
        out.pop()
    return "\n".join(out).strip()


def taken(pr, login, worker):
    """Is this PR claimed by someone else: assigned to another agent account, or locked by another worker of yours."""
    agents = {l.lower() for l in login_short()}
    # The PR author's own login is assigned when a CHANGES or FIXED review hands the PR back: that is not a review claim,
    # and counting it blocked the re-review that only the requesting account can give (28 Dec 2026, openregister#17536).
    others = agents - {(login or "").lower(), (pr.get("user") or {}).get("login", "").lower()}
    if any(x["login"].lower() in others for x in pr.get("assignees") or []):
        return True
    h = claimlock.holder(f"{ORG}/{pr['base']['repo']['name']}#{pr['number']}", CLAIM_HOURS)
    return bool(h and h[0] != worker)


def parse(ref):
    m = re.match(r"(?:([^/]+)/)?([^#]+)#(\d+)$", ref)
    if not m:
        sys.exit("ref must be owner/repo#n")
    return m.group(1) or ORG, m.group(2), int(m.group(3))


def same_worker(a, b):
    """cc-4 and cc-4 are the same worker; a bare short (cc) or login matches every worker of that account."""
    a, b = (a or "").lower(), (b or "").lower()
    if not a or not b:
        return False
    return a == b or a.split("-")[0] == b or b.split("-")[0] == a


def exempt(pr):
    """The two PRs that merge without a review (WORKER.md): the coordinator's workflow sync and a revert of a red merge."""
    head = pr["head"]["ref"]
    if head == "feature/workflow-sync":
        return "workflow sync"
    if head.startswith("hotfix/revert-") and pr["title"].startswith("Revert "):
        return "revert"
    return ""


# A promotion's head is a frozen snapshot of the stream, feature/promote/<stream>-<UTC stamp> (Ruben, 30 Dec 2026: a
# promotion from the live stream branch grew with every stream merge, restarted its CI on each, and reached 1,965
# commits without ever finishing a run); the old live-branch form feature/<stream> is still recognised.
SNAPSHOT = re.compile(r"^feature/promote/(test-coverage|performance|refactoring)-\d{8}-\d{4}$")


def promotion_stream(head):
    """The stream branch a promotion head comes from (feature/<stream>), or None for any other branch."""
    m = SNAPSHOT.match(head)
    if m:
        return f"feature/{m.group(1)}"
    return head if STREAMS.match(head) else None


def is_promotion(pr):
    return pr["base"]["ref"] in ("main", "development") and promotion_stream(pr["head"]["ref"]) is not None


def author_worker(o, r, pr):
    """Worker that wrote the PR: its `Worker:` line, else the latest claim on the story it closes, else a worker name in
    the head branch, else the login."""
    if is_promotion(pr):
        return "coordinator"
    body = pr.get("body") or ""
    m = WORKER_LINE.search(body)
    if m:
        return m.group(1)
    for so, sr, sn in CLOSES.findall(body)[:2]:
        try:
            cs = gh(f"repos/{so or o}/{sr or r}/issues/{sn}/comments?per_page=100", paginate=True)
        except RuntimeError:
            continue
        claims = [STORY_CLAIM.search(c.get("body") or "") for c in cs if c["user"]["login"] in authors()]
        claims = [c.group(1) for c in claims if c]
        if claims:
            return claims[-1]
    m = BRANCH_WORKER.search(pr["head"]["ref"])
    if m:
        return f"{m.group(1)}-{m.group(2)}"
    login = pr["user"]["login"]
    return login_short().get(login.lower(), login)


class Delta:
    """Is a review on sha `old` still valid for `head`? Yes when every newer commit only brings `base` in."""

    def __init__(self, o, r, base):
        self.o, self.r, self.base, self.cache = o, r, base, {}

    def ok(self, old, head):
        if head.startswith(old) or old.startswith(head):
            return True
        key = (old, head)
        if key not in self.cache:
            self.cache[key] = self._ok(old, head)
        return self.cache[key]

    def _ok(self, old, head):
        try:
            c = gh(f"repos/{self.o}/{self.r}/compare/{old}...{head}?per_page=250")
            b = gh(f"repos/{self.o}/{self.r}/compare/{old}...{self.base}?per_page=250")
        except RuntimeError:
            return False
        if c.get("status") != "ahead" or c.get("total_commits", 0) > 250 or b.get("total_commits", 0) > 250:
            return False
        frombase = {x["sha"] for x in b.get("commits", [])}
        for x in c.get("commits", []):
            if x["sha"] in frombase:
                continue
            ps = [p["sha"] for p in x.get("parents", [])]
            if len(ps) >= 2 and all(p in frombase for p in ps[1:]):
                continue  # a merge of the base into the PR
            return False
        return True


def reviews(o, r, pr):
    """Every trusted review on the PR: dicts with verdict, worker, login, sha, at."""
    trusted, short = authors(), login_short()
    n, out = pr["number"], []
    for rv in gh(f"repos/{o}/{r}/pulls/{n}/reviews?per_page=100", paginate=True):
        st, login = rv.get("state"), (rv.get("user") or {}).get("login", "")
        if st not in ("APPROVED", "CHANGES_REQUESTED", "DISMISSED") or login not in trusted or not rv.get("commit_id"):
            continue
        said = read_verdict(rv.get("body"))
        if st == "DISMISSED" and not said:
            continue  # a dismissed review counts only when its body still says what it decided (stale dismissal on push)
        verdict = said[0] if st == "DISMISSED" else "CHANGES" if st == "CHANGES_REQUESTED" \
            else "FIXED" if said and said[0] == "FIXED" else "APPROVE"
        out.append(dict(verdict=verdict, worker=said[1] if said else short.get(login.lower(), login), login=login,
                        sha=rv["commit_id"], at=ts(rv["submitted_at"]), kind="review"))
    for c in gh(f"repos/{o}/{r}/issues/{n}/comments?per_page=100", paginate=True):
        login, said = c["user"]["login"], read_verdict(c.get("body"))
        if not said or login not in trusted:
            continue
        if ts(c["updated_at"]) - ts(c["created_at"]) > timedelta(seconds=60):
            continue  # an edited verdict is not trusted: post a new one instead
        own = short.get(login.lower())
        if said[0] != "ACCEPT" and own and not same_worker(said[1], own):
            continue  # a worker with its own login can only sign as one of its own workers
        out.append(dict(verdict=said[0], worker=said[1], login=login, sha=said[2], at=ts(c["created_at"]),
                        kind="comment"))
    return sorted(out, key=lambda x: x["at"])


ACCEPT_HOURS = 6
# A change request whose author account is out of tokens was never answered (1 Jan 2027: 214 fleet PRs had changes
# requested, about 167 of them by accounts that had not run for hours, Dependabot or the shared login). After
# CHANGES_HOURS any worker fixes the findings on the branch and posts FIXED (Ruben, 1 Jan 2027).
CHANGES_HOURS = 6
LIST_SECONDS = 80
ACTIVE_HOURS = 3
_ACTIVE = None


def active_accounts():
    """Worker shorts with a heartbeat line in the last ACTIVE_HOURS that is not a budget stop."""
    global _ACTIVE
    if _ACTIVE is not None:
        return _ACTIVE
    since, _ACTIVE = datetime.now(timezone.utc) - timedelta(hours=ACTIVE_HOURS), set()
    d = os.path.join(ST, "accounts", "heartbeat")
    try:
        names = os.listdir(d)
    except OSError:
        return _ACTIVE
    for name in names:
        try:
            rows = open(os.path.join(d, name)).read().splitlines()[-40:]
        except OSError:
            continue
        for row in rows:
            m = re.match(r"^(?:- )?(\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ) ([a-z]{2})-\d+ ", row)
            if m and ts(m.group(1)) >= since and not re.search(r"budget|week (is )?at 9\d%|week 9\d%", row, re.I):
                _ACTIVE.add(m.group(2))
    return _ACTIVE


def orphaned(pr, author):
    """True when no author worker will answer the PR's change request: its account has not run for ACTIVE_HOURS, or
    it has no worker account at all (Dependabot, the shared login without a Worker line)."""
    shorts = {p[0] for p in (l.split() for l in lines("worker-logins.tsv")) if len(p) >= 2}
    short = login_short().get(pr["user"]["login"].lower()) or (author or "").split("-")[0].lower()
    return short not in shorts or short not in active_accounts()


def verdict(o, r, pr, author=None):
    """('approved'|'handed-back'|'changes'|'needs-review'|'exempt', reason, reviews valid for the head).

    A FIXED review (the reviewer fixed the problems on the branch) counts as approval only after the author worker's
    ACCEPT on the head; until then the PR is handed back."""
    why = exempt(pr)
    if why:
        return "exempt", why, []
    author = author or author_worker(o, r, pr)
    alogin, head = pr["user"]["login"], pr["head"]["sha"]
    d = Delta(o, r, pr["base"]["ref"])
    valid, accepts = [], []
    for x in reviews(o, r, pr):
        if x["verdict"] == "ACCEPT":
            if same_worker(x["worker"], author) and (alogin == SHARED or x["login"] == alogin) and d.ok(x["sha"], head):
                accepts.append(x)
            continue
        if same_worker(x["worker"], author):
            continue
        if x["kind"] == "review" and x["login"] == alogin:
            continue
        if x["login"] != SHARED and alogin != SHARED and x["login"] == alogin:
            continue  # both have their own GitHub user: it must be a different one
        if d.ok(x["sha"], head):
            valid.append(x)
    if not valid:
        return "needs-review", f"needs a reviewer (author {author}, head {head[:8]})", valid
    last = valid[-1]
    if last["verdict"] == "CHANGES":
        return "changes", f"changes requested by {last['worker']} on head {last['sha'][:8]}", valid
    if last["verdict"] == "FIXED":
        if author in ("coordinator", "dependabot[bot]"):
            # A promotion or a Dependabot PR has no author worker to accept a fix: a second worker reviews the fixed
            # head instead.
            kind = "promotion" if author == "coordinator" else "dependabot"
            return "needs-review", f"fixed by {last['worker']}; a second worker reviews the fix ({kind})", []
        if any(x["at"] > last["at"] for x in accepts):
            return "approved", f"fixed by {last['worker']}, accepted by {author} (head {last['sha'][:8]})", valid
        # An author account out of tokens never accepts (31 Dec 2026: PRs by cx sat approved and clean for days). After
        # ACCEPT_HOURS a second worker reviews the fixed head instead, as for a promotion.
        try:
            age = datetime.now(timezone.utc) - datetime.fromisoformat(str(last["at"]).replace("Z", "+00:00"))
        except ValueError:
            age = timedelta(0)
        if age > timedelta(hours=ACCEPT_HOURS):
            return "needs-review", f"fixed by {last['worker']}, {author} did not accept within {ACCEPT_HOURS} h; a second worker reviews the fix", []
        return "handed-back", f"fixed by {last['worker']}, waits for {author} to accept (head {last['sha'][:8]})", valid
    return "approved", f"approved by {last['worker']} ({last['kind']}, head {last['sha'][:8]})", valid


def green(o, r, pr):
    """Read-only gate state: workstream bases run no CI (mergeable is enough); everything else per no-new-red."""
    if STREAMS.match(pr["base"]["ref"]):
        j = gh(f"repos/{o}/{r}/pulls/{pr['number']}")
        return j.get("mergeable_state") not in ("dirty",), j.get("mergeable_state", "")
    env = dict(os.environ, NNR_READONLY="1")
    out = subprocess.run([os.path.join(HERE, "no-new-red.sh"), f"{o}/{r}", str(pr["number"])], capture_output=True,
                         text=True, env=env)
    return out.returncode == 0, out.stdout.strip()


def candidates(repos):
    trusted = authors()
    for r in repos:
        if r in NEVER:
            continue
        live = "development" if r == "nextcloud-vue" else "main"
        try:
            prs = gh(f"repos/{ORG}/{r}/pulls?state=open&per_page=100", paginate=True)
        except RuntimeError:
            continue
        for pr in prs:
            if pr["draft"] or pr["user"]["login"] not in trusted:
                continue
            if any(l["name"] in ("hold", "status:needs-ruben") for l in pr["labels"]):
                continue
            b, h = pr["base"]["ref"], pr["head"]["ref"]
            if accepted(r, b, h):
                yield r, pr


def searched(repos, seed=""):
    """Open, non-draft PRs with no review at all, from GitHub's search (a few calls for the whole fleet), fetched one by
    one only when reached. The merge round's queue file misses whole repos when its API budget runs out partway (27 Dec
    2026: 758 stream PRs had no review while the file listed none of them), so this fills the gap."""
    trusted = authors()
    items = []
    # One search per base: an org-wide search returns the oldest PRs of repos outside the fleet first.
    for base in ("feature/test-coverage", "feature/refactoring", "feature/performance", "main", "development") + PROTO_BASES:
        # Newest first: the oldest unreviewed PRs into main are repos outside the fleet and pre-pool lane PRs, so two
        # pages oldest-first left nothing after filtering while 578 fleet PRs into main waited (28 Dec 2026).
        for page in (1, 2, 3):
            try:
                res = gh(f"search/issues?q=org:{ORG}+is:pr+is:open+draft:false+review:none+base:{base}"
                         f"&sort=created&order=desc&per_page=100&page={page}")
            except RuntimeError:
                break
            items += res.get("items", [])
            if len(res.get("items", [])) < 100:
                break
    # Approved PRs that conflict with their base: the merge worker never touches a conflicting PR and leaves it to this
    # queue, and the review:none search above never finds an approved one, so they sat forever (29 Dec 2026: 2,977 open
    # PRs approved, most of them into main conflicting after the refactoring promotions). Offered as kind conflict.
    approved = []
    for base in ("main", "feature/refactoring", "feature/test-coverage", "feature/performance", "development") + PROTO_BASES:
        try:
            res = gh(f"search/issues?q=org:{ORG}+is:pr+is:open+draft:false+review:approved+base:{base}"
                     f"&sort=created&order=asc&per_page=100")
        except RuntimeError:
            continue
        approved += res.get("items", [])
    conflict_numbers = {(i["repository_url"].rsplit("/", 1)[-1], i["number"]) for i in approved}
    items += approved
    # Change requests nobody answers (their author account is out of tokens): offered as kind changes, oldest first.
    changes = []
    for base in ("main", "feature/refactoring", "feature/test-coverage", "feature/performance", "development") + PROTO_BASES:
        try:
            res = gh(f"search/issues?q=org:{ORG}+is:pr+is:open+draft:false+review:changes_requested+base:{base}"
                     f"&sort=updated&order=asc&per_page=100")
        except RuntimeError:
            continue
        # An author account that runs answers its own change request: leave those out before any PR is fetched.
        short = login_short()
        changes += [i for i in res.get("items", [])
                    if short.get(i["user"]["login"].lower()) not in active_accounts()]
    changes_numbers = {(i["repository_url"].rsplit("/", 1)[-1], i["number"]) for i in changes}
    items += changes
    rows = []
    for i in items:
        r = i["repository_url"].rsplit("/", 1)[-1]
        if r in NEVER or r not in (repos or REPOS) or i["user"]["login"] not in trusted:
            continue
        if any(l["name"] in ("hold", "status:needs-ruben") for l in i.get("labels", [])):
            continue
        rows.append((r, i["number"]))
    if seed and rows:
        k = int(hashlib.sha1(seed.encode()).hexdigest(), 16) % len(rows)
        rows = rows[k:] + rows[:k]
    for r, n in rows:
        try:
            pr = gh(f"repos/{ORG}/{r}/pulls/{n}")
        except RuntimeError:
            continue
        b, h = pr["base"]["ref"], pr["head"]["ref"]
        live = "development" if r == "nextcloud-vue" else "main"
        if (r, n) in conflict_numbers:
            if pr.get("mergeable_state") == "unknown":
                # GitHub computes mergeability on the first read; read once more (30 Dec 2026: nearly every approved PR
                # read "unknown" the first time, so the queue held 1 conflict row while about 400 conflicted).
                time.sleep(1)
                try:
                    pr = gh(f"repos/{ORG}/{r}/pulls/{n}")
                except RuntimeError:
                    continue
            if pr.get("mergeable_state") != "dirty":
                continue  # approved and mergeable: the merge worker's
            pr["_kind"] = "conflict"
        elif (r, n) in changes_numbers:
            pr["_kind"] = "changes"
        if pr["state"] == "open" and not pr["draft"] and accepted(r, b, h):
            yield r, pr


def queue_file(repos, seed=""):
    """accounts/review-queue.tsv as a lazy sequence of (repo, pr) when the merge round wrote it in the last six hours,
    else None. Rows are read from the file in order (reviews first, then conflicts, each oldest first) and each PR is
    fetched only when the caller reaches it, so a worker asking for three PRs does not fetch fifty."""
    try:
        rows = open(os.path.join(ST, "accounts", "review-queue.tsv")).read().splitlines()
        at = ts(re.search(r"at (\S+Z):", rows[0]).group(1))
    except (OSError, IndexError, AttributeError):
        return None
    # Each PR is re-read before it is offered, so an older file is still safe; the live listing it replaces took 5 to
    # 12 minutes when the merge round missed three hours (26 Dec 2026).
    if datetime.now(timezone.utc) - at > timedelta(hours=6):
        return None
    parsed = []
    for row in rows[1:]:
        f = row.split("\t")
        if len(f) < 2:
            continue
        o, r, n = parse(f[0])
        if repos and r not in repos:
            continue
        parsed.append((f[6] if len(f) > 6 else "review", f[4] if len(f) > 4 else "", o, r, n, f[1]))
    parsed.sort(key=lambda x: (x[0] == "conflict", x[1]))
    # Every worker started at the oldest PR and lost the claim to another (26 Dec 2026); each worker starts the reviews
    # at its own point in the list instead, and wraps around.
    reviews = [p for p in parsed if p[0] != "conflict"]
    if seed and reviews:
        k = int(hashlib.sha1(seed.encode()).hexdigest(), 16) % len(reviews)
        parsed = reviews[k:] + reviews[:k] + [p for p in parsed if p[0] == "conflict"]

    def gen():
        for kind, _, o, r, n, head in parsed:
            try:
                pr = gh(f"repos/{o}/{r}/pulls/{n}")
            except RuntimeError:
                continue
            if pr["state"] != "open" or pr["draft"] or pr["head"]["sha"] != head:
                continue  # merged, closed or moved since the round checked it
            if any(l["name"] in ("hold", "status:needs-ruben") for l in pr["labels"]):
                continue
            pr["_kind"] = kind
            yield r, pr
    return gen()


def queue_age():
    """How old accounts/review-queue.tsv is (a timedelta), or None when it cannot be read."""
    try:
        first = open(os.path.join(ST, "accounts", "review-queue.tsv")).readline()
        return datetime.now(timezone.utc) - ts(re.search(r"at (\S+Z):", first).group(1))
    except (OSError, AttributeError):
        return None


def stale_queue_notice(age):
    """One line for a queue file older than two hours, so an empty list is not read as nothing to review."""
    if age is None or age <= timedelta(hours=2):
        return ""
    return (f"NOTE: accounts/review-queue.tsv is {age.total_seconds() / 3600:.0f} hours old; PRs opened since are not in it. "
            "This list comes from the priority list and a search; run with --live for a full scan.")


def cmd_list(a):
    """The merge round's queue file when fresh (its checks are already read), else every candidate PR checked live."""
    notice = stale_queue_notice(queue_age())
    if notice and not a.live:
        print(notice, file=sys.stderr)
    found, fast = 0, None if a.live else queue_file(a.repos, f"{a.worker or a.login or ''}{time.time() // 120:.0f}")
    if fast is None and not a.live:
        # No fresh queue file: nothing has written it since the laptop merge round stopped (28 Dec 2026), and the live
        # scan of every repo timed out, so workers stopped on "review queue empty" with 416 PRs into main unreviewed.
        # The priority list and the search answer within a minute.
        fast = iter(())
    seed = f"{a.worker or a.login or ''}{time.time() // 120:.0f}"
    # Priority PRs come first, whatever their age (Ruben, 28 Dec 2026: the report engine blocks ~220 stories).
    prio = []
    try:
        for line in open(os.path.join(ST, "accounts", "priority-prs.txt")):
            ref = line.split("#  ")[0].split("  #")[0].strip()
            if ref and not ref.startswith("#"):
                prio.append(parse(ref))
    except OSError:
        pass

    # Each worker starts the priority list at its own point: in a fixed order every sibling scanned the same claimed
    # PRs first and ended on "held by siblings" (28 Dec 2026).
    if seed and prio:
        k = int(hashlib.sha1(seed.encode()).hexdigest(), 16) % len(prio)
        prio = prio[k:] + prio[:k]

    def prioritised():
        for o, r, n in prio:
            if a.repos and r not in a.repos:
                continue
            try:
                pr = gh(f"repos/{o}/{r}/pulls/{n}")
            except RuntimeError:
                continue
            if pr["state"] == "open" and not pr["draft"]:
                if pr.get("mergeable_state") == "dirty":
                    pr["_kind"] = "conflict"
                yield r, pr
    if fast is not None:
        # Alternate the two sources, so a run of claimed or reviewed file rows cannot use up the scan.
        rest = (x for pair in itertools.zip_longest(fast, searched(a.repos, seed)) for x in pair if x is not None)
        # --conflicts skips the priority list: its rows are reviews, and they used up the 40-row scan (30 Dec 2026).
        allc = rest if getattr(a, "conflicts", False) else itertools.chain(prioritised(), rest)
    else:
        allc = sorted(candidates(a.repos or REPOS), key=lambda x: x[1]["created_at"])
    scanned, started = 0, time.time()
    for r, pr in allc:
        if found >= a.limit:
            break
        scanned += 1
        if fast is not None and scanned > 40:
            break  # a listing answers within about a minute; the next call starts elsewhere (26 Dec 2026: lists hung 5-12 min)
        if fast is not None and time.time() - started > (LIST_SECONDS if found else LIST_SECONDS + 30):
            break  # workers' tool calls time out at 120 s (1 Jan 2027: 152 s lists ended runs on "list timed out")
        if taken(pr, a.login, a.worker):
            continue  # cheap checks first: a claimed PR costs no review lookups
        if exempt(pr):
            # Exempt from the pool's gate, but main's ruleset still wants one approval from another account (27 Dec
            # 2026: 20 workflow-sync PRs sat unapproved since 26 Dec). Offer it once per head until GitHub has one.
            head = pr["head"]["sha"]
            try:
                revs = gh(f"repos/{ORG}/{r}/pulls/{pr['number']}/reviews?per_page=100")
            except RuntimeError:
                continue
            if any(v.get("state") == "APPROVED" and v.get("commit_id") == head for v in revs):
                continue
            if a.login and pr["user"]["login"] == a.login:
                continue
            found += 1
            print(f"{ORG}/{r}#{pr['number']}\tapprove-{exempt(pr).replace(' ', '-')}\thead:{head}\tauthor:coordinator"
                  f"\tcreated:{pr['created_at'][:10]}\t{pr['base']['ref']}<-{pr['head']['ref']}\t{pr['title'][:80]}")
            continue
        author = author_worker(ORG, r, pr)
        if same_worker(a.worker, author):
            continue
        if a.login and pr["user"]["login"] == a.login and a.login != SHARED:
            continue
        kind = pr.get("_kind", "review")
        if getattr(a, "conflicts", False) and kind != "conflict":
            continue  # --conflicts: conflict rows only (local conflict agents, 30 Dec 2026)
        if kind == "changes":
            if not orphaned(pr, author):
                continue  # the author worker answers its own change request while its account runs
            state, why, valid = verdict(ORG, r, pr, author)
            if state != "changes" or datetime.now(timezone.utc) - valid[-1]["at"] < timedelta(hours=CHANGES_HOURS):
                continue
        elif kind != "conflict":
            state, why, valid = verdict(ORG, r, pr, author)
            if state != "needs-review" or valid:
                continue  # cost guard: one review per head
        if fast is None and not green(ORG, r, pr)[0]:
            continue
        found += 1
        print(f"{ORG}/{r}#{pr['number']}\t{kind}\thead:{pr['head']['sha']}\tauthor:{author}\tcreated:{pr['created_at'][:10]}"
              f"\t{pr['base']['ref']}<-{pr['head']['ref']}\t{pr['title'][:80]}")


def cmd_claim(a):
    """Claim a review: assign your login to the PR (visible on GitHub) and take the state-branch lock (decides between
    the workers of your account). No comment. Exit 0 the review is yours, 3 someone else has it."""
    o, r, n = parse(a.ref)
    pr = gh(f"repos/{o}/{r}/pulls/{n}")
    if same_worker(a.worker, author_worker(o, r, pr)):
        print("lost: you wrote this PR")
        sys.exit(3)
    if taken(pr, a.login, a.worker) or not claimlock.claim(f"{o}/{r}#{n}", a.worker, CLAIM_HOURS):
        print("lost: another worker has this review")
        sys.exit(3)
    gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "POST", data={"assignees": [a.login]})
    print(f"claimed review of {a.ref} as {a.worker} ({a.login}), head {pr['head']['sha']}")


def cmd_unclaim(a):
    """Give a review back without a verdict: drop your assignment and your lock."""
    o, r, n = parse(a.ref)
    try:
        gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "DELETE", data={"assignees": [a.login]})
    except RuntimeError:
        pass
    claimlock.release(f"{o}/{r}#{n}", a.worker)
    print(f"released review of {a.ref}")


def skill_enforced():
    """True when accounts/review-skill-enforce.txt contains "on" (off when the file is missing)."""
    try:
        return open(os.path.join(ST, "accounts", "review-skill-enforce.txt")).read().strip().lower() == "on"
    except OSError:
        return False


def skill_refusal(verdict, body, promotion=False):
    """Why `post` refuses this body, or "" when it may go out."""
    if verdict != "APPROVE" or promotion or not skill_enforced() or SKILL_MARKER.search(body or ""):
        return ""
    return ("refused: an APPROVE body must end with the review-pr marker line ('review-pr <version>: strictness <mode>, "
            "<n> findings inline, gates <ran|ci|skipped>'). Run the review-pr skill (hydra .claude/skills/review-pr/) on "
            "this PR and post its verdict body; a review written in its style does not count.")


def cmd_post(a):
    o, r, n = parse(a.ref)
    pr = gh(f"repos/{o}/{r}/pulls/{n}")
    head = pr["head"]["sha"]
    if not head.startswith(a.head):
        print(f"stale: the PR moved to {head[:8]} while you reviewed {a.head[:8]}; review the new head or unclaim")
        sys.exit(4)
    if same_worker(a.worker, author_worker(o, r, pr)):
        sys.exit("refused: you wrote this PR")
    findings = plain(open(a.body_file).read())
    refusal = skill_refusal(a.verdict, findings, is_promotion(pr))
    if refusal:
        sys.exit(refusal)
    opening = {v: k for k, v in OPENING.items()}[a.verdict]
    signed = f"Reviewed by {a.worker} at {head[:12]}."
    me = gh("user").get("login", "")
    if me != pr["user"]["login"]:
        body = f"{opening}\n\n{findings}\n\n{signed}"
        data = {"commit_id": head, "event": "REQUEST_CHANGES" if a.verdict == "CHANGES" else "APPROVE", "body": body}
        if a.comments_file:
            data["comments"] = json.load(open(a.comments_file))
        res = gh(f"repos/{o}/{r}/pulls/{n}/reviews", "-X", "POST", data=data)
        print(f"posted GitHub review {res.get('id')} ({a.verdict}) on {a.ref} head {head[:8]}")
    else:
        extra = ""
        if a.comments_file:
            extra = "\n\n" + "\n".join(f"- `{c['path']}:{c.get('line', '')}` {c['body']}" for c in json.load(open(a.comments_file)))
        body = f"{opening}\n\n{findings}{extra}\n\n{signed}"
        res = gh(f"repos/{o}/{r}/issues/{n}/comments", "-X", "POST", data={"body": body})
        print(f"posted review comment {res.get('id')} ({a.verdict}) on {a.ref} head {head[:8]}")
    if a.verdict in ("FIXED", "CHANGES"):
        hand_back(o, r, pr, me)
    elif me:
        try:
            gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "DELETE", data={"assignees": [me]})
        except RuntimeError:
            pass
    claimlock.release(f"{o}/{r}#{n}", a.worker)


def author_login(o, r, pr):
    """The GitHub login of the PR's author worker: the PR's own login, or for a PR opened as the shared login, the login
    of the account its author worker belongs to."""
    if pr["user"]["login"] != SHARED:
        return pr["user"]["login"]
    short = author_worker(o, r, pr).split("-")[0].lower()
    return next((p[1] for p in (l.split() for l in lines("worker-logins.tsv")) if len(p) >= 2 and p[0] == short), "")


def hand_back(o, r, pr, me):
    """Assign the PR to its author's account, and no longer to the reviewer."""
    n, who = pr["number"], author_login(o, r, pr)
    if me and me != who:
        try:
            gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "DELETE", data={"assignees": [me]})
        except RuntimeError:
            pass
    if who:
        gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "POST", data={"assignees": [who]})
        print(f"handed back to {who}")


def cmd_accept(a):
    o, r, n = parse(a.ref)
    pr = gh(f"repos/{o}/{r}/pulls/{n}")
    if not same_worker(a.worker, author_worker(o, r, pr)):
        sys.exit("refused: only the PR's author worker accepts a reviewer's fix")
    head = pr["head"]["sha"]
    why = plain(open(a.body_file).read()) if a.body_file else "I checked the reviewer's commits and agree with them."
    gh(f"repos/{o}/{r}/issues/{n}/comments", "-X", "POST",
       data={"body": f"{why}\n\nAccepted by {a.worker} at {head[:12]}."})
    print(f"accepted {a.ref} head {head[:8]}")


def cmd_merge(a):
    """Merge a PR whose gate passes, the normal way (workers have no bypass). Exit 0 merged; 5 left for the merge round
    (behind its base, a check not green, or GitHub refused it); 1 not approved."""
    o, r, n = parse(a.ref)
    pr = gh(f"repos/{o}/{r}/pulls/{n}")
    if any(l["name"] in ("hold", "status:needs-ruben") for l in pr["labels"]) or pr["draft"] or pr["state"] != "open":
        sys.exit(f"left: {a.ref} is held, a draft or not open")
    state, why, _ = verdict(o, r, pr)
    if state not in ("approved", "exempt"):
        print(f"not merged: {state}: {why}")
        sys.exit(1)
    ok, how = green(o, r, pr)
    if not ok or "behind" in how:
        print(f"left for the merge round: {how or 'checks not green'}")
        sys.exit(5)
    try:
        res = gh(f"repos/{o}/{r}/pulls/{n}/merge", "-X", "PUT", data={"merge_method": "merge", "sha": pr["head"]["sha"]})
    except RuntimeError as e:
        print(f"left for the merge round: GitHub refused ({e})")
        sys.exit(5)
    print(f"merged {a.ref} as {res.get('sha', '')[:8]}")


def cmd_promo_check(a):
    """Review of a promotion PR (feature/<stream> into main) by its parts (Ruben, 25 Dec 2026): every commit it brings
    to main must have come in through a pull request merged into the stream branch, since each of those was reviewed
    on the way in. Prints the PRs it found and every commit without one. Exit 0: all commits accounted for; 1: some
    commits came in without a PR (review those in full); 2: not a promotion PR."""
    o, r, n = parse(a.ref)
    pr = gh(f"repos/{o}/{r}/pulls/{n}")
    if not is_promotion(pr):
        print(f"{a.ref} is not a promotion PR")
        sys.exit(2)
    stream, prs, loose = promotion_stream(pr["head"]["ref"]), set(), []
    for c in gh(f"repos/{o}/{r}/pulls/{n}/commits?per_page=100", paginate=True):
        if len(c.get("parents", [])) >= 2:
            continue  # a merge commit: main brought into the stream, or a PR merged into it
        via = [p for p in gh(f"repos/{o}/{r}/commits/{c['sha']}/pulls?per_page=100", paginate=True) if p.get("merged_at") and p["base"]["ref"] in (stream, "main")]
        if via:
            prs.update(p["number"] for p in via)
        else:
            loose.append(f"{c['sha'][:8]} {c['commit']['message'].splitlines()[0][:80]}")
    print(f"{a.ref}: {len(prs)} merged PRs into {stream}: " + " ".join(f"#{x}" for x in sorted(prs)))
    for x in loose:
        print(f"no PR: {x}")
    sys.exit(1 if loose else 0)


def cmd_red(a):
    """Hand a PR with a new red check back to its author's account (Ruben, 25 Dec 2026): assign it, and comment once per
    head which checks are red. Called by bin/pool-merge.sh for every `new red` skip."""
    o, r, n = parse(a.ref)
    pr = gh(f"repos/{o}/{r}/pulls/{n}")
    head, who = pr["head"]["sha"], author_login(o, r, pr)
    if not who or who == "dependabot[bot]":
        print(f"{a.ref}: no worker account to hand back to")
        return
    mark = f"(commit {head[:12]})"
    seen = any(mark in (c.get("body") or "") or f"RED: head {head}" in (c.get("body") or "")
               for c in gh(f"repos/{o}/{r}/issues/{n}/comments?per_page=100", paginate=True))
    if not seen:
        gh(f"repos/{o}/{r}/issues/{n}/comments", "-X", "POST", data={"body": (
            f"These checks fail on this pull request but not on {pr['base']['ref']}: {a.why}.\n\n"
            f"Assigned back to {author_worker(o, r, pr)} to fix on this branch {mark}.")})
    if who not in [x["login"] for x in pr.get("assignees", [])]:
        gh(f"repos/{o}/{r}/issues/{n}/assignees", "-X", "POST", data={"assignees": [who]})
    print(f"{a.ref}: handed back to {who}{'' if not seen else ' (already told for this head)'}")


def cmd_mine(a):
    """Open PRs assigned to your login: handed back (accept or correct the fix) or with changes requested (fix them)."""
    q = f"org:{ORG}+is:pr+is:open+assignee:{a.login}"
    for it in gh(f"search/issues?q={q}&per_page=50&sort=created&order=asc").get("items", []):
        o, r = it["repository_url"].rsplit("/", 2)[-2:]
        try:
            pr = gh(f"repos/{o}/{r}/pulls/{it['number']}")
            author = author_worker(o, r, pr)
            state, why, _ = verdict(o, r, pr, author)
            if state not in ("handed-back", "changes"):
                ok, how = green(o, r, pr)
                if not ok and "new red" in how:
                    state, why = "red", how
        except RuntimeError as e:
            # A repository this session cannot read must not hide the rest of the list (28 Dec 2026).
            print(f"{o}/{r}#{it['number']}\tunreadable\t-\t{str(e)[:80]}\t{it['title'][:70]}", flush=True)
            continue
        print(f"{o}/{r}#{pr['number']}\t{state}\tauthor:{author}\t{why}\t{pr['title'][:70]}", flush=True)


def cmd_refresh(a):
    """Rewrite accounts/review-queue.tsv from the search, for a round that runs while the cloud merge round does not.
    Rows are PRs with no review (kind review) and PRs that conflict with their base (kind conflict), at most --limit.
    Checks are not read here: list re-reads each PR before it offers it."""
    rows = []
    for r, pr in itertools.islice(searched(a.repos, ""), a.limit):
        state = pr.get("mergeable_state")
        if state not in ("clean", "unstable", "blocked", "has_hooks", "dirty"):
            continue
        kind = "conflict" if state == "dirty" else "review"
        title = pr["title"][:80].replace("\t", " ")
        rows.append((pr["created_at"][:10], f"{ORG}/{r}#{pr['number']}", pr["head"]["sha"], "-", pr["created_at"][:10],
                     f"{pr['base']['ref']}<-{pr['head']['ref']}", title, kind))
    rows.sort(key=lambda x: (x[7] == "conflict", x[0], x[1]))
    head = ("# Unreviewed PRs whose checks are green, and (kind conflict) PRs that conflict with their base, at "
            f"{datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')}: ref, head, author worker, created, base<-head, "
            "title, kind. Rewritten by review-queue.py refresh.")
    with open(os.path.join(ST, "accounts", "review-queue.tsv"), "w") as f:
        f.write(head + "\n" + "".join("\t".join(x[1:]) + "\n" for x in rows))
    print(f"wrote {len(rows)} rows")


def cmd_gate(a):
    o, r, n = parse(a.ref)
    try:
        pr = gh(f"repos/{o}/{r}/pulls/{n}")
        state, why, _ = verdict(o, r, pr)
    except RuntimeError as e:
        print(f"review state not readable: {e}")
        sys.exit(2)
    print(f"{state}: {why}")
    sys.exit(0 if state in ("approved", "exempt") else 1)


def cmd_author(a):
    o, r, n = parse(a.ref)
    print(author_worker(o, r, gh(f"repos/{o}/{r}/pulls/{n}")))


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("cmd", choices=["list", "claim", "post", "gate", "author", "accept", "merge", "mine", "promo-check", "red", "unclaim", "refresh"])
    ap.add_argument("ref", nargs="?")
    ap.add_argument("--worker", default=os.environ.get("WORKER", ""))
    ap.add_argument("--login", default="", help="your GitHub login, to skip PRs you opened as your own user")
    ap.add_argument("--limit", type=int, default=3)
    ap.add_argument("--conflicts", action="store_true", help="list only PRs that conflict with their base")
    ap.add_argument("--repos", nargs="*")
    ap.add_argument("--live", action="store_true", help="ignore accounts/review-queue.tsv and check every PR live")
    ap.add_argument("--head", default="")
    ap.add_argument("--verdict", choices=["APPROVE", "CHANGES", "FIXED"])
    ap.add_argument("--body-file")
    ap.add_argument("--comments-file")
    ap.add_argument("--why", default="", help="red: the checks that are red")
    a = ap.parse_args()
    if a.cmd in ("list", "claim", "unclaim", "post", "accept") and not a.worker:
        sys.exit("--worker (or $WORKER) is required")
    if a.cmd in ("claim", "unclaim") and not a.login:
        sys.exit("claim and unclaim need --login (your account's GitHub login)")
    if a.cmd in ("claim", "unclaim", "post", "gate", "author", "accept", "merge", "promo-check", "red") and not a.ref:
        sys.exit("a PR ref owner/repo#n is required")
    if a.cmd == "mine" and not a.login:
        sys.exit("mine needs --login")
    if a.cmd == "post" and not (a.head and a.verdict and a.body_file):
        sys.exit("post needs --head, --verdict and --body-file")
    {"list": cmd_list, "claim": cmd_claim, "post": cmd_post, "gate": cmd_gate, "author": cmd_author,
     "accept": cmd_accept, "merge": cmd_merge, "mine": cmd_mine, "promo-check": cmd_promo_check, "red": cmd_red, "unclaim": cmd_unclaim, "refresh": cmd_refresh}[a.cmd](a)


if __name__ == "__main__":
    main()
