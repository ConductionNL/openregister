#!/usr/bin/env python3
"""Migrate the pool's lanes and open OpenSpec changes to epics and stories.

Every open lane of accounts/archive/LANES-frozen-2026-12-24.tsv and every open OpenSpec change
(openspec/changes/<name>/ outside archive/, with an unchecked task in
tasks.md) of every fleet app becomes a GitHub issue: an epic, or a story
that is a sub-issue of its epic. bin/stories_map.py says where each lane
goes.

Idempotent and resumable: every created issue is recorded in
accounts/coord/stories-ledger.tsv, and every issue body carries a
`<!-- story-source: <key> -->` marker, so a crash between the create and
the ledger write is repaired from the repo on the next run.

  bin/stories-migrate.py plan --apps-dir ~/stories/apps --out /tmp/plan   # dry run
  bin/stories-migrate.py run  --apps-dir ~/stories/apps [--repos a,b] [--pace 6]
  bin/stories-migrate.py plan-json --apps-dir ~/stories/apps --repo dossiq

REST only (no GraphQL). Paces content-creating calls (default one per 6 s,
under GitHub's 500 per hour secondary limit together with the pool) and
waits when the core budget falls under --reserve (default 1500).
"""
import argparse
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.request
from datetime import datetime, timezone

HERE = os.path.dirname(os.path.abspath(__file__))
STATE = os.path.dirname(HERE)
sys.path.insert(0, HERE)
import stories_map as M  # noqa: E402

ORG = "ConductionNL"
LEDGER = os.path.join(STATE, "accounts/coord/stories-ledger.tsv")
PRIVATE_REPOS = {"hydra"}
MAX_BODY = 60000

LABELS = {
    "epic": ("3e1f7a", "A capability: holds stories as sub-issues"),
    "story": ("1d76db", "A user story with acceptance criteria and a task list"),
    "model:opus": ("5319e7", "Only Opus workers take this story"),
    "model:any": ("c5def5", "Any worker may take this story"),
    "status:draft": ("ededed", "Not ready: needs refinement (story text, criteria, points, or a split)"),
    "status:ready": ("0e8a16", "Ready: meets INVEST and is at most 8 points"),
    "status:claimed": ("fbca04", "A worker claimed it (see the claim comment)"),
    "status:blocked": ("b60205", "Waiting on something outside this story"),
    "status:needs-ruben": ("d93f0b", "A QUESTION comment waits for Ruben"),
}
KIND_COLOR = "bfd4f2"
POINTS_COLOR = "f9d0c4"
PRIO_COLOR = "fef2c0"


def label_meta(name):
    if name in LABELS:
        return LABELS[name]
    if name.startswith("kind:"):
        return (KIND_COLOR, "Kind of work: " + name[5:])
    if name.startswith("points:"):
        return (POINTS_COLOR, "Story points (Fibonacci): " + name[7:])
    if name.startswith("priority:"):
        return (PRIO_COLOR, "Pool priority, lower is picked first: " + name[9:])
    return ("ededed", "")


# ------------------------------------------------------------------ scrub
PRIVATE_LINE = re.compile(
    r"(e-?boekhouden|jira|tempo|wbso|tender|passwork|"
    r"invoice amount|hourly rate|\bEUR\b|€|@[a-z0-9.-]+\.(nl|com|eu)\b|env_0[0-9A-Za-z]+|"
    r"open klant|open zaak|openklant|openzaak|benchmark|req/s|common ground checker|commongroundchecker|"
    r"trig_0[0-9A-Za-z]+|" r"s" r"igrid|claude\.ai/code" + ("|" + M.EXTRA_DENY if M.EXTRA_DENY else "") + ")",
    re.I,
)


def scrub_public(text):
    """Drop lines that may carry private content; rename the scan words."""
    out = []
    dropped = 0
    for line in text.splitlines():
        if PRIVATE_LINE.search(line):
            dropped += 1
            continue
        line = re.sub(r"\bSIG\b", "maintainability", line)
        line = re.sub(r"sig-pipeline/state", "the coordination branch", line)
        line = re.sub(r"\bsig-lanes\b", "lanes", line)
        line = re.sub(r"tools/sig/", "tools/maintainability/", line)
        out.append(line)
    if dropped:
        out.append(f"\n_({dropped} line(s) with private context left out of this public copy.)_")
    return "\n".join(out)


def public_hits(text):
    hits = []
    for line in text.splitlines():
        if PRIVATE_LINE.search(line) or re.search(r"\bSIG\b|sig-pipeline", line):
            hits.append(line[:160])
    return hits


# ------------------------------------------------------------------ inputs
def read(path, limit=None):
    try:
        with open(path, encoding="utf-8", errors="replace") as fh:
            s = fh.read()
    except OSError:
        return ""
    return s if limit is None else s[:limit]


def tail(s, n):
    if len(s) <= n:
        return s
    cut = s[-n:]
    i = cut.find("\n## ")
    return ("..." + cut[i:]) if 0 <= i < n // 2 else "..." + cut


def open_lanes():
    rows = []
    for line in read(os.path.join(STATE, "accounts/archive/LANES-frozen-2026-12-24.tsv")).splitlines():
        if not line.strip() or line.startswith("#"):
            continue
        f = line.split("\t")
        if len(f) < 3:
            continue
        if os.path.exists(os.path.join(STATE, "accounts/done", f[0])):
            continue
        rows.append(dict(lane=f[0], prio=int(f[1]) if f[1].strip().isdigit() else 20, prompt=f[2],
                         args=f[3] if len(f) > 3 else "", model=(f[4].strip() if len(f) > 4 else "any") or "any"))
    return rows


def load_open_prs(cache):
    prs = {}
    if os.path.exists(cache):
        for line in read(cache).splitlines():
            f = line.split("\t")
            if len(f) >= 7:
                prs[(f[0], int(f[1]))] = dict(repo=f[0], n=int(f[1]), head=f[2], base=f[3], draft=f[4], user=f[5], title=f[6])
    return prs


REF = re.compile(r"\b(openregister|opencatalogi|integriq|filinq|thematiq|launchpad|stackiq|larpinq|dossiq|pipelinq|shillinq|"
                 r"learniq|portaliq|decidiq|buildiq|keepiq|hermiq|humaniq|versioniq|planninq|nextcloud-vue|\.github|hydra|"
                 r"design-system|workspace-demo)#(\d+)")


def pr_refs(text, prs, private_ok):
    seen = []
    for repo, n in REF.findall(text or ""):
        k = (repo, int(n))
        if k in prs and k not in seen:
            if not private_ok and repo == "hydra":
                continue
            seen.append(k)
    return seen


def perf_items():
    """Open `- [ ]` lines of PERF-HANDOFF.md: (lineno, size, text)."""
    items = []
    for i, line in enumerate(read(os.path.join(STATE, "PERF-HANDOFF.md")).splitlines(), 1):
        m = re.match(r"\s*- \[ \] (\[[SML]\])?\s*(.*)", line)
        if m:
            items.append((i, (m.group(1) or "[M]")[1], m.group(2)))
    return items


PERF_REPO = [  # (substring, repo, title, epic)
    ("dossiq case page fires", "dossiq", "The dossiq case page opens without a request storm", "app:dossiq"),
    ("RE-MEASURED perf-dossiq", "dossiq", "Dossiq My work, Dashboard and queues load within the budget", "app:dossiq"),
    ("only en (176 KB) and nl", "nextcloud-vue", "Each reader downloads only their own language", "perf"),
    ("re-measure Portals after it merg", "portaliq", "Portaliq Portals page loads within the budget", "app:portaliq"),
    ("dashboard-leaf-scripts", "openregister", "OpenRegister dashboard tiles load their scripts lazily", "app:openregister"),
    ("ObjectGrantResolver::reso", "openregister", "Cross-register search resolves grants quickly", "app:openregister"),
    ("pipelinq My work / Operational / Sales", "pipelinq", "Pipelinq dashboards load within the budget", "app:pipelinq"),
    ("learniq still RED on the speed rule", "learniq", "Learniq pages meet the speed rule", "app:learniq"),
    ("global compilation", "nextcloud-vue", "The every-page global script ships without Vue", "perf"),
    ("@nextcloud/dialogs ships twice", "nextcloud-vue", "@nextcloud/dialogs ships once per app", "perf"),
]


def changes_of(apps_dir, repo):
    base = os.path.join(apps_dir, repo, "openspec", "changes")
    out = []
    if not os.path.isdir(base):
        return out
    for name in sorted(os.listdir(base)):
        d = os.path.join(base, name)
        if name == "archive" or not os.path.isdir(d):
            continue
        tasks = read(os.path.join(d, "tasks.md"))
        if not re.search(r"^\s*- \[ \]", tasks, re.M):
            continue
        out.append(parse_change(repo, name, d, tasks))
    return out


def parse_change(repo, name, d, tasks_md):
    prop = read(os.path.join(d, "proposal.md"))
    title = ""
    m = re.search(r"^# (.+)$", prop, re.M)
    if m:
        title = re.sub(r"^(Proposal|Change|OpenSpec change)\s*[:\-]\s*", "", m.group(1).strip(), flags=re.I)
        title = title.replace("`", "")
    if not title or title == name:
        title = name.replace("-", " ").capitalize()
    why = ""
    m = re.search(r"^##\s+(Why|Summary|Motivation|Problem)\b[^\n]*\n(.*?)(?=^## |\Z)", prop, re.M | re.S)
    body = m.group(2) if m else re.sub(r"^# .*$", "", prop, count=1, flags=re.M)
    paras = [p.strip() for p in re.split(r"\n\s*\n", body) if p.strip() and not p.strip().startswith(("|", "```", "#"))]
    why = paras[0] if paras else ""
    why = re.sub(r"\s+", " ", why)[:900]
    # scenarios
    scen = []
    specs_dir = os.path.join(d, "specs")
    caps = []
    if os.path.isdir(specs_dir):
        for root, _dirs, files in os.walk(specs_dir):
            for f in sorted(files):
                if f.endswith(".md"):
                    cap = os.path.relpath(root, specs_dir)
                    caps.append(cap)
                    text = read(os.path.join(root, f))
                    for sm in re.finditer(r"^#{3,5}\s+Scenario:\s*(.+?)\n(.*?)(?=^#{2,5}\s|\Z)", text, re.M | re.S):
                        steps = []
                        for ln in sm.group(2).splitlines():
                            ln = ln.strip()
                            if ln.startswith(("-", "*")):
                                ln = re.sub(r"^[-*]\s*", "", ln)
                                ln = re.sub(r"\*\*(GIVEN|WHEN|THEN|AND|BUT)\*\*", lambda x: x.group(1).capitalize(), ln)
                                steps.append(ln)
                        scen.append((cap, sm.group(1).strip(), steps))
    # tasks
    tasks = []
    for ln in tasks_md.splitlines():
        h = re.match(r"^##+\s+(.+)", ln)
        if h:
            tasks.append(("h", h.group(1).strip()[:120]))
            continue
        t = re.match(r"^\s*- \[( |x|X)\]\s*(.+)", ln)
        if t:
            tasks.append(("x" if t.group(1).lower() == "x" else " ", t.group(2).strip()[:220]))
    open_n = sum(1 for k, _ in tasks if k == " ")
    plan = {}
    try:
        plan = json.loads(read(os.path.join(d, "plan.json")) or "{}")
    except ValueError:
        plan = {}
    return dict(repo=repo, name=name, title=title[:110], why=why, scen=scen, caps=sorted(set(caps)), tasks=tasks,
                open=open_n, plan=plan)


def points_for(open_tasks):
    for limit, pts in ((2, 2), (4, 3), (8, 5), (15, 8)):
        if open_tasks <= limit:
            return pts
    return 13


# ------------------------------------------------------------------ bodies
def fmt_scen(scen, limit=24000):
    out, size, cap_prev = [], 0, None
    for i, (cap, name, steps) in enumerate(scen):
        block = []
        if cap != cap_prev:
            block.append(f"\n### {cap}\n")
            cap_prev = cap
        block.append(f"- [ ] **Scenario: {name}**")
        for s in steps:
            block.append(f"  - {s}")
        b = "\n".join(block)
        if size + len(b) > limit:
            out.append(f"\n_... and {len(scen) - i} more scenarios in the spec delta._")
            break
        out.append(b)
        size += len(b)
    return "\n".join(out)


def fmt_tasks(tasks, limit=16000):
    out, size = [], 0
    for i, (k, t) in enumerate(tasks):
        line = f"\n**{t}**" if k == "h" else f"- [{k}] {t}"
        if size + len(line) > limit:
            rest = sum(1 for kk, _ in tasks[i:] if kk != "h")
            out.append(f"\n_... and {rest} more tasks in tasks.md._")
            break
        out.append(line)
        size += len(line)
    return "\n".join(out)


def dod(base, has_change):
    lines = [
        "- [ ] " + ("OpenSpec change updated (proposal, spec delta, tasks.md, plan.json)" if has_change else
                    "Specs updated, or an OpenSpec change opened if this story changes behaviour"),
        "- [ ] Tests for every acceptance criterion pass (diff check and touched tests locally)",
        "- [ ] CI green" + (" (this workstream branch runs no CI until the daily promotion: the full suite once locally)" if base.startswith("feature/") else ""),
        f"- [ ] Merged into `{base}`",
        "- [ ] Docs updated where relevant",
    ]
    if has_change:
        lines.append("- [ ] OpenSpec change archived after the merge (opsx-archive)")
    return "\n".join(lines)


def marker(key):
    return f"\n\n<!-- story-source: {key} -->"


def details(summary, text):
    text = text.strip()
    if not text:
        return ""
    return f"\n<details><summary>{summary}</summary>\n\n````text\n{text}\n````\n\n</details>\n"


# ------------------------------------------------------------------ plan
def build_plan(args):
    prs = load_open_prs(args.prs)
    lanes = {r["lane"]: r for r in open_lanes()}
    items = []  # dicts: key, type, repo, parent, title, labels, body, change(optional)
    used_epics = set()

    def epic_key_repo(ek):
        if ek.startswith("app:"):
            return ek, ek[4:]
        return "theme:" + ek, M.THEME_EPICS[ek]["repo"]

    def add_story(key, repo, epic, title, labels, body, change=None):
        ek, _ = epic_key_repo(epic)
        used_epics.add(epic)
        items.append(dict(key=key, type="story", repo=repo, parent=ek, title=title, labels=labels, body=body, change=change))

    # carried-over lane context, keyed by target
    absorbed = {}
    unmapped = []
    skipped = []
    for lane, row in lanes.items():
        if lane.startswith("app-") and lane[4:] in M.FLEET:
            absorbed.setdefault("app-epic:" + lane[4:], []).append(lane)
            continue
        spec = M.S.get(lane)
        if spec is None:
            unmapped.append(lane)
            continue
        if "absorb" in spec:
            absorbed.setdefault(spec["absorb"], []).append(lane)

    def lane_context(lane, public):
        row = lanes[lane]
        prompt = read(os.path.join(STATE, row["prompt"]), 30000)
        notes = tail(read(os.path.join(STATE, "accounts/app-state", lane + ".md")), 9000)
        last = read(os.path.join(STATE, "accounts/lastrun", lane), 3000)
        waiting = read(os.path.join(STATE, "accounts/waiting", lane), 2000)
        refs = pr_refs(prompt + notes + last, prs, not public)
        if public:
            prompt, notes, last, waiting = (scrub_public(x) if x else x for x in (prompt, notes, last, waiting))
        parts = [f"\n## Carried over from lane `{lane}`\n",
                 f"Lane row: priority {row['prio']}, model {row['model']}, args `{(scrub_public(row['args']) if public else row['args'])[:300]}`."]
        if refs:
            parts.append("\nOpen PRs this lane mentions:\n" + "\n".join(
                f"- {ORG}/{r}#{n} ({prs[(r, n)]['head']} -> {prs[(r, n)]['base']}{', draft' if prs[(r, n)]['draft'] == 'true' else ''})" for r, n in refs))
        if waiting.strip():
            parts.append(f"\nWaiting note: {waiting.strip()[:500]}")
        if last.strip():
            parts.append(details("Last run of the lane", last))
        parts.append(details(f"Lane prompt ({row['prompt']})", prompt))
        if notes.strip():
            parts.append(details("Lane notes (most recent part)", notes))
        return "\n".join(parts)

    # ---- lane stories
    for lane, row in lanes.items():
        spec = M.S.get(lane)
        if not spec or "absorb" in spec:
            continue
        repo = spec["repo"]
        public = repo not in PRIVATE_REPOS
        if lane in M.PRIVATE_LANES and public:
            raise SystemExit(f"private lane {lane} mapped to public repo {repo}")
        base = spec.get("base", "main")
        model = spec.get("model_override") or ("opus" if row["model"] == "opus" else "any")
        prio = row["prio"]
        pts = spec["points"]
        status = "status:ready" if pts <= 8 else "status:draft"
        labels = ["story", f"kind:{spec['kind']}", f"points:{pts}", f"priority:{prio}", f"model:{model}", status]
        scen = "\n".join(f"- [ ] **Scenario: {n}**\n  - Given {g}\n  - When {w}\n  - Then {t}" for n, g, w, t in spec["scen"])
        tasks = "\n".join(f"- [ ] {t}" for t in spec["tasks"])
        wr = spec.get("work_repo")
        where = f"\nWork happens in `{ORG}/{wr}`; this private story tracks it.\n" if wr else ""
        body = (f"As {spec['as_']}, I want {spec['want']}, so that {spec['so']}.\n{where}"
                f"\n## Acceptance criteria\n\n{scen}\n\n## Definition of done\n\n{dod(base, False)}\n\n## Tasks\n\n{tasks}\n"
                f"\n## Spec\n\nNo OpenSpec change yet. A worker that changes behaviour opens `openspec/changes/<name>/` in "
                f"`{wr or repo}` with these criteria as scenarios and writes `tracking_issue` in its plan.json.\n"
                f"\n## Branch\n\nBase `{base}`; branch `feature/<this issue number>/{lane}`.\n")
        body += lane_context(lane, public)
        body = cap_body(body) + marker("lane:" + lane)
        add_story("lane:" + lane, repo, spec["epic"], spec["title"], labels, body)

    # ---- OpenSpec changes
    for repo in args.change_repos:
        for ch in changes_of(args.apps_dir, repo):
            key = f"change:{repo}/{ch['name']}"
            pts = points_for(ch["open"])
            has_scen = bool(ch["scen"])
            status = "status:ready" if (pts <= 8 and has_scen) else "status:draft"
            prio = M.BUILD_PRIORITY.get(repo, M.DEFAULT_BUILD_PRIORITY)
            kind = "fix" if ch["name"].startswith(("fix-", "hotfix-")) else "feature"
            extra = absorbed.get(key, [])
            if any(lanes[l]["prio"] < prio for l in extra):
                prio = min(lanes[l]["prio"] for l in extra)
            labels = ["story", "openspec", f"kind:{kind}", f"points:{pts}", f"priority:{prio}", "model:opus", status]
            role = M.APP_ROLE.get(repo, "a user of " + repo)
            want = f"\"{ch['title']}\" delivered"
            so = f"{M.APP_TITLE.get(repo, repo)} behaves as the change's spec delta describes (see Why)"
            notes = []
            if pts > 8:
                notes.append(f"**Split needed:** {ch['open']} open tasks, so {pts} points. Refinement splits this story into stories of at most 8 points before it is ready.")
            if not has_scen:
                notes.append("**Acceptance criteria needed:** the change has no scenarios yet. Refinement writes them into the spec delta first.")
            old = ch["plan"].get("tracking_issue") if isinstance(ch["plan"], dict) else None
            if old:
                notes.append(f"Earlier tracking issue: {ORG}/{repo}#{old}.")
            heads = [p for p in prs.values() if p["repo"] == repo and ch["name"] in p["head"]]
            body = (f"As {role}, I want {want}, so that {so}.\n\n"
                    "_Story text drafted from the proposal by the migration of 24 Dec 2026; the refinement pass sharpens it._\n")
            if notes:
                body += "\n" + "\n\n".join(notes) + "\n"
            body += f"\n## Why\n\n{ch['why']}\n" if ch["why"] else ""
            body += f"\n## Acceptance criteria\n\nThe scenarios of the change's spec delta, one to one.\n{fmt_scen(ch['scen'])}\n" if has_scen else "\n## Acceptance criteria\n\n_None yet (see above)._\n"
            body += f"\n## Definition of done\n\n{dod('main', True)}\n"
            body += f"\n## Tasks\n\nMirrors `tasks.md`; tick both as tasks finish.\n\n{fmt_tasks(ch['tasks'])}\n"
            body += (f"\n## Spec\n\n[`openspec/changes/{ch['name']}/`](https://github.com/{ORG}/{repo}/tree/main/openspec/changes/{ch['name']})"
                     + (f" (capabilities: {', '.join('`' + c + '`' for c in ch['caps'])})" if ch["caps"] else "") + "\n")
            body += f"\n## Branch\n\nBase `main`; branch `feature/<this issue number>/{ch['name']}` (also in the change's plan.json).\n"
            if heads:
                body += "\nOpen PRs for this change:\n" + "\n".join(f"- {ORG}/{repo}#{p['n']} ({p['head']} -> {p['base']})" for p in heads[:10]) + "\n"
            for l in extra:
                body += lane_context(l, repo not in PRIVATE_REPOS)
            body = cap_body(body) + marker(key)
            add_story(key, repo, f"app:{repo}", ch["title"], labels, body, change=ch)
            absorbed.pop(key, None)

    # ---- perf items
    for line_no, size, text in perf_items():
        hit = next((p for p in PERF_REPO if p[0] in text), None)
        if not hit:
            unmapped.append(f"PERF-HANDOFF.md:{line_no}")
            continue
        sub, repo, title, epic = hit
        pts = {"S": 2, "M": 3, "L": 5}[size]
        own = [l for l, r in lanes.items() if l.startswith("perf-own-") and "KEY=" in r["args"]
               and r["args"].split("KEY=", 1)[1].split(" NOTE=")[0].strip() in text]
        if "only en (176 KB)" in sub:
            own.append("perf-l10n-nextcloud-native-1222")
        prio = min([lanes[l]["prio"] for l in own if l in lanes] + [8])
        needs = "dialogs ships twice" in sub
        model = "opus" if any(lanes.get(l, {}).get("model") == "opus" for l in own) else "any"
        base = "development" if repo == "nextcloud-vue" else "feature/performance"
        key = f"perf:{repo}:{sub[:40]}"
        if "only en (176 KB)" in sub:
            continue  # carried by the perf-l10n-nextcloud-native lane story
        labels = ["story", "kind:perf", f"points:{pts}", f"priority:{prio}", f"model:{model}",
                  "status:needs-ruben" if needs else "status:ready"]
        public = True
        body = (f"As a user of {M.APP_TITLE.get(repo, repo)}, I want {title[0].lower() + title[1:]}, so that I do not wait for the page.\n"
                + ("\n**Needs a fleet decision from Ruben** (drop the webpack aliases of @nextcloud/dialogs in 17 apps). Ask with a `QUESTION:` comment.\n" if needs else "")
                + "\n## Acceptance criteria\n\n- [ ] **Scenario: Within the speed budget**\n  - Given the reference stack (nginx, php-fpm 8.4, MariaDB, Redis, Nextcloud 35)\n"
                f"  - When the page of this item is measured warm, median of 5\n  - Then it is within the budget of PERF-HANDOFF.md and the item line is ticked with the evidence\n"
                f"\n## Definition of done\n\n{dod(base, False)}\n\n## Tasks\n\n- [ ] Read what earlier runs found (below); measuring again is not progress\n- [ ] Build the lever\n- [ ] Measure and tick the PERF-HANDOFF.md line with evidence\n"
                f"\n## Spec\n\nNo OpenSpec change unless behaviour changes.\n\n## Branch\n\nBase `{base}`; branch `feature/<this issue number>/perf-{repo}`.\n"
                f"\n## Carried over from PERF-HANDOFF.md (line {line_no}, size {size})\n" + details("The item line", scrub_public(text[:12000])))
        for l in own:
            if l in lanes:
                body += lane_context(l, public)
        body = cap_body(body) + marker(key)
        add_story(key, repo, epic, title, labels, body)

    # ---- per-app generic stories: red main, coverage, maintainability
    health = {}
    for line in read(args.health).splitlines():
        f = line.split()
        if len(f) >= 2:
            health[f[0]] = f[1:]
    cov_split = {l.split("-")[1] for l in lanes if l.startswith("cov-")}
    for repo in M.FLEET:
        app = M.APP_TITLE[repo]
        h = health.get(repo, [])
        if h and h[0] == "failure":
            key = f"main-red:{repo}"
            body = (f"As a maintainer of {app}, I want main green again, so that every PR is tested against a working base and a release can ship.\n"
                    f"\n## Acceptance criteria\n\n- [ ] **Scenario: Main is green**\n  - Given the latest completed CI push run on main (run {h[1]}, head {h[2]}, failed)\n"
                    "  - When the fix is merged and the next push run finishes\n  - Then every job passes, none skipped, excluded or with a lowered floor\n"
                    f"\n## Definition of done\n\n{dod('main', False)}\n\n## Tasks\n\n- [ ] Read every failing job of run {h[1]}\n- [ ] Fix the causes in code or tests\n- [ ] One PR from `feature/<this issue number>/fix-main-green-{repo}` into main\n"
                    "\n## Spec\n\nNo behaviour change expected.\n\n## Branch\n\nBase `main`.\n")
            add_story(key, repo, f"app:{repo}", f"{app} main is green again", ["story", "kind:fix", "points:3", "priority:1", "model:any", "status:ready"],
                      cap_body(body) + marker(key))
        if repo not in cov_split:
            key = f"coverage:{repo}"
            body = (f"As a product owner of {app}, I want every spec scenario covered by a test that asserts its Then, so that a change that breaks specified behaviour fails CI.\n"
                    "\n## Acceptance criteria\n\n- [ ] **Scenario: Covered scenarios are proven**\n  - Given a scenario under openspec/specs/\n  - When the coverage report runs\n"
                    "  - Then it is covered by a Playwright, Newman or PHPUnit test linked with @spec, seen failing when the code was broken\n"
                    "- [ ] **Scenario: Untested classes get a test**\n  - Given a lib class with logic and no test\n  - When this story is worked\n  - Then it has a unit test\n"
                    f"\n## Definition of done\n\n{dod('feature/test-coverage', False)}\n\n## Tasks\n\n- [ ] Read this app's numbers in accounts/remaining-work/cov.md\n- [ ] Take whole specs, many scenarios per run\n- [ ] PR into feature/test-coverage per batch\n"
                    "\n## Spec\n\n`openspec/specs/` of the app.\n\n## Branch\n\nBase `feature/test-coverage`.\n")
            add_story(key, repo, f"app:{repo}", f"Every {app} scenario has a passing test",
                      ["story", "kind:coverage", "points:8", "priority:50", "model:any", "status:ready"], cap_body(body) + marker(key))
        if repo != "openregister":
            key = f"maintainability:{repo}"
            body = (f"As a maintainer of {app}, I want the units that gate 122 and the floor report name refactored, so that the code stays easy to change.\n"
                    "\n## Acceptance criteria\n\n- [ ] **Scenario: Flagged units are within the thresholds**\n  - Given a unit flagged by gate 122 or the floor report\n  - When it is refactored\n"
                    "  - Then the gate no longer flags it, its tests pass unchanged, and no floor or threshold was lowered\n"
                    f"\n## Definition of done\n\n{dod('feature/refactoring', False)}\n\n## Tasks\n\n- [ ] List the flagged units\n- [ ] Refactor one unit per commit\n- [ ] PR into feature/refactoring per batch\n"
                    "\n## Spec\n\nNo behaviour change.\n\n## Branch\n\nBase `feature/refactoring`.\n")
            add_story(key, repo, f"app:{repo}", f"{app} units stay within the maintainability thresholds",
                      ["story", "kind:maintainability", "points:8", "priority:40", "model:any", "status:ready"], cap_body(body) + marker(key))

    # ---- epics
    epics = []
    for ek in sorted(used_epics):
        if ek.startswith("app:"):
            repo = ek[4:]
            app = M.APP_TITLE.get(repo, repo)
            e = M.APP_EPIC
            notes = scrub_public(tail(read(os.path.join(STATE, "accounts/app-state", repo + ".md")), 7000))
            lane_bits = ""
            for l in absorbed.get("app-epic:" + repo, []):
                lane_bits += f"\n- `{l}` ({lanes[l]['prompt']}): its goals are this epic's stories."
            for l in absorbed.get("perf-repo:" + repo, []):
                lane_bits += f"\n- `{l}`: each open PERF-HANDOFF.md item of {repo} is a story."
            body = (f"## Goal\n\n{e['goal'].format(App=app)}\n\n## Business value\n\n{e['value'].format(App=app)}\n\n## Scope\n\n{e['scope']}\n"
                    f"\n## Out of scope\n\n{e['out']}\n\n## Success measures\n\n{e['measures']}\n\n## Stories\n\nThe sub-issues below. Workers pick `status:ready` stories by `priority:N`.\n"
                    + (f"\n## Lanes this epic replaces\n{lane_bits}\n" if lane_bits else "")
                    + details("Where the app stands (latest part of the old lane notes)", notes))
            epics.append(dict(key=ek, type="epic", repo=repo, parent=None, title=f"{app}: continuous quality and delivery",
                              labels=["epic", "kind:feature"], body=cap_body(body) + marker(ek)))
        else:
            e = M.THEME_EPICS[ek]
            body = (f"## Goal\n\n{e['goal']}\n\n## Business value\n\n{e['value']}\n\n## Scope\n\n{e['scope']}\n\n## Out of scope\n\n{e['out']}\n"
                    f"\n## Success measures\n\n{e['measures']}\n\n## Stories\n\nThe sub-issues below (they may live in the repo where the work happens).\n")
            epics.append(dict(key="theme:" + ek, type="epic", repo=e["repo"], parent=None, title=e["title"],
                              labels=["epic", f"kind:{e['kind']}"], body=cap_body(body) + marker("theme:" + ek)))
    leftovers = {k: v for k, v in absorbed.items() if not k.startswith(("app-epic:", "perf-repo:")) and k.split(":")[0] == "change"}
    return epics + items, unmapped, leftovers, skipped


def cap_body(body):
    if len(body) <= MAX_BODY:
        return body
    return body[:MAX_BODY - 200] + "\n\n_(Body cut at the GitHub size limit; the rest is in the source files named above.)_\n"


# ------------------------------------------------------------------ GitHub
class GH:
    def __init__(self, pace, reserve):
        self.token = subprocess.check_output(["gh", "auth", "token"], text=True).strip()
        self.pace = pace
        self.reserve = reserve
        self.last_write = 0.0
        self.calls = 0

    def req(self, method, path, data=None, write=False):
        if write:
            wait = self.pace - (time.time() - self.last_write)
            if wait > 0:
                time.sleep(wait)
        self.calls += 1
        if self.calls % 40 == 0:
            self.guard()
        url = "https://api.github.com/" + path.lstrip("/")
        for attempt in range(8):
            body = json.dumps(data).encode() if data is not None else None
            r = urllib.request.Request(url, data=body, method=method, headers={
                "Authorization": "Bearer " + self.token, "Accept": "application/vnd.github+json",
                "X-GitHub-Api-Version": "2022-11-28", "Content-Type": "application/json"})
            try:
                with urllib.request.urlopen(r, timeout=60) as resp:
                    if write:
                        self.last_write = time.time()
                    txt = resp.read().decode()
                    return json.loads(txt) if txt else {}
            except urllib.error.HTTPError as e:
                msg = e.read().decode(errors="replace")
                if e.code in (403, 429) and ("rate limit" in msg.lower() or "abuse" in msg.lower()):
                    ra = int(e.headers.get("Retry-After") or 0) or 90 * (attempt + 1)
                    log(f"rate limited on {method} {path}: sleeping {ra}s")
                    time.sleep(ra)
                    continue
                if e.code >= 500:
                    time.sleep(10 * (attempt + 1))
                    continue
                raise RuntimeError(f"{method} {path}: HTTP {e.code} {msg[:300]}")
            except urllib.error.URLError:
                time.sleep(10 * (attempt + 1))
        raise RuntimeError(f"{method} {path}: gave up")

    def guard(self):
        rl = self.req_raw("rate_limit")
        core = rl["resources"]["core"]
        if core["remaining"] < self.reserve:
            sleep = max(60, core["reset"] - int(time.time()) + 30)
            log(f"core budget {core['remaining']} < reserve {self.reserve}: sleeping {sleep}s")
            time.sleep(sleep)

    def req_raw(self, path):
        r = urllib.request.Request("https://api.github.com/" + path, headers={"Authorization": "Bearer " + self.token})
        with urllib.request.urlopen(r, timeout=60) as resp:
            return json.loads(resp.read().decode())

    def paginate(self, path):
        out, page = [], 1
        while True:
            sep = "&" if "?" in path else "?"
            batch = self.req("GET", f"{path}{sep}per_page=100&page={page}")
            out.extend(batch)
            if len(batch) < 100:
                return out
            page += 1


def log(msg):
    print(f"{datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')} {msg}", flush=True)


def load_ledger():
    led = {}
    for line in read(LEDGER).splitlines():
        if line.startswith("#") or not line.strip():
            continue
        f = line.split("\t")
        led[f[0]] = dict(key=f[0], repo=f[1], number=int(f[2]), id=int(f[3]), type=f[4], parent=f[5], linked=f[6], created=f[7])
    return led


def save_ledger(led):
    os.makedirs(os.path.dirname(LEDGER), exist_ok=True)
    tmp = LEDGER + ".tmp"
    with open(tmp, "w") as fh:
        fh.write("# key\trepo\tnumber\tid\ttype\tparent_key\tlinked\tcreated_utc   (bin/stories-migrate.py; source -> ConductionNL/<repo>#<number>)\n")
        for k in sorted(led, key=lambda x: (led[x]["repo"], led[x]["number"])):
            r = led[k]
            fh.write("\t".join(str(r[c]) for c in ("key", "repo", "number", "id", "type", "parent", "linked", "created")) + "\n")
    os.replace(tmp, LEDGER)


def fleet_authors():
    """Allowed authors, one GitHub login per line (accounts/fleet-authors.txt)."""
    names = [l.strip() for l in read(os.path.join(STATE, "accounts/fleet-authors.txt")).splitlines()
             if l.strip() and not l.startswith("#")]
    return names or ["rubenvdlinde"]


def recover(gh, led, repos):
    for repo in repos:
        for lab, author in [(lab, a) for lab in ("epic", "story") for a in fleet_authors()]:
            try:
                issues = gh.paginate(f"repos/{ORG}/{repo}/issues?labels={lab}&state=all&creator={author}")
            except RuntimeError as e:
                log(f"recover {repo}: {e}")
                continue
            for it in issues:
                m = re.search(r"<!-- story-source: (.+?) -->", it.get("body") or "")
                if m and m.group(1) not in led:
                    led[m.group(1)] = dict(key=m.group(1), repo=repo, number=it["number"], id=it["id"], type=lab, parent="",
                                           linked="?", created=it["created_at"])
                    log(f"recovered {m.group(1)} -> {repo}#{it['number']}")


def ensure_labels(gh, repo, names, done):
    if repo in done:
        return
    have = {l["name"] for l in gh.paginate(f"repos/{ORG}/{repo}/labels")}
    for n in sorted(set(names) | {k for k in LABELS}):
        if n in have:
            continue
        color, desc = label_meta(n)
        try:
            gh.req("POST", f"repos/{ORG}/{repo}/labels", dict(name=n, color=color, description=desc[:100]), write=True)
        except RuntimeError as e:
            if "already_exists" not in str(e):
                raise
    done.add(repo)


def run(args):
    items, unmapped, _left, _sk = build_plan(args)
    want = set(args.repos.split(",")) if args.repos else None
    gh = GH(args.pace, args.reserve)
    led = load_ledger()
    repos = sorted({i["repo"] for i in items if not want or i["repo"] in want})
    recover(gh, led, repos)
    save_ledger(led)
    labels_by_repo = {}
    for i in items:
        labels_by_repo.setdefault(i["repo"], set()).update(i["labels"])
    labelled = set()
    for i in items:  # epics come first in the list
        if want and i["repo"] not in want:
            continue
        if i["key"] in led:
            continue
        if i["type"] == "story" and i["parent"] not in led:
            log(f"skip {i['key']}: parent {i['parent']} not created yet")
            continue
        ensure_labels(gh, i["repo"], labels_by_repo[i["repo"]], labelled)
        res = gh.req("POST", f"repos/{ORG}/{i['repo']}/issues", dict(title=i["title"], body=i["body"], labels=i["labels"]), write=True)
        led[i["key"]] = dict(key=i["key"], repo=i["repo"], number=res["number"], id=res["id"], type=i["type"], parent=i["parent"] or "",
                             linked="0" if i["type"] == "story" else "-", created=res["created_at"])
        save_ledger(led)
        log(f"created {i['type']} {i['key']} -> {i['repo']}#{res['number']}")
        if i["type"] == "story":
            link(gh, led, i["key"])
    for k, r in list(led.items()):
        if r["type"] == "story" and r["linked"] in ("0", "?") and (not want or r["repo"] in want):
            if not r["parent"]:
                src = next((i for i in items if i["key"] == k), None)
                if src:
                    r["parent"] = src["parent"]
            link(gh, led, k)
    log(f"done: {gh.calls} calls")


def link(gh, led, key):
    r = led[key]
    p = led.get(r["parent"])
    if not p:
        return
    try:
        gh.req("POST", f"repos/{ORG}/{p['repo']}/issues/{p['number']}/sub_issues", dict(sub_issue_id=r["id"]), write=True)
        r["linked"] = "1"
    except RuntimeError as e:
        if "already" in str(e).lower() or "duplicate" in str(e).lower():
            r["linked"] = "1"
        else:
            r["linked"] = "err"
            log(f"link {key} -> {p['repo']}#{p['number']} failed: {e}")
    save_ledger(led)


def plan(args):
    items, unmapped, leftovers, _ = build_plan(args)
    os.makedirs(args.out, exist_ok=True)
    counts = {}
    hits_total = 0
    for i in items:
        c = counts.setdefault(i["repo"], {"epic": 0, "story": 0, "draft": 0, "openspec": 0})
        c[i["type"]] += 1
        if "status:draft" in i["labels"]:
            c["draft"] += 1
        if i["key"].startswith("change:"):
            c["openspec"] += 1
        fn = re.sub(r"[^A-Za-z0-9._-]+", "_", i["key"])[:150] + ".md"
        with open(os.path.join(args.out, fn), "w") as fh:
            fh.write(f"REPO {i['repo']}\nTITLE {i['title']}\nLABELS {', '.join(i['labels'])}\nPARENT {i['parent']}\n\n{i['body']}")
        if i["repo"] not in PRIVATE_REPOS:
            h = public_hits(i["body"])
            if h:
                hits_total += len(h)
                with open(os.path.join(args.out, "_public-hits.txt"), "a") as fh:
                    fh.write(f"== {i['key']}\n" + "\n".join(h) + "\n")
    print(f"{'repo':<16}{'epics':>6}{'stories':>8}{'openspec':>9}{'draft':>6}")
    for r in sorted(counts):
        c = counts[r]
        print(f"{r:<16}{c['epic']:>6}{c['story']:>8}{c['openspec']:>9}{c['draft']:>6}")
    print(f"{'TOTAL':<16}{sum(c['epic'] for c in counts.values()):>6}{sum(c['story'] for c in counts.values()):>8}"
          f"{sum(c['openspec'] for c in counts.values()):>9}{sum(c['draft'] for c in counts.values()):>6}")
    print("unmapped:", unmapped or "none")
    print("absorbed into a change that is not open:", leftovers or "none")
    print("public-content hits (after scrub):", hits_total, "->", os.path.join(args.out, "_public-hits.txt") if hits_total else "")


def plan_json(args):
    led = load_ledger()
    n = 0
    for ch in changes_of(args.apps_dir, args.repo):
        r = led.get(f"change:{args.repo}/{ch['name']}")
        if not r:
            continue
        path = os.path.join(args.apps_dir, args.repo, "openspec", "changes", ch["name"], "plan.json")
        try:
            data = json.loads(read(path) or "{}")
        except ValueError:
            data = {}
        if not isinstance(data, dict):
            data = {}
        if data.get("tracking_issue") == r["number"]:
            continue
        if data.get("tracking_issue"):
            data["previous_tracking_issue"] = data["tracking_issue"]
        data.setdefault("change", ch["name"])
        data.setdefault("project", args.repo)
        data["repo"] = f"{ORG}/{args.repo}"
        data["base_branch"] = "main"
        data["tracking_issue"] = r["number"]
        data["feature_branch"] = f"feature/{r['number']}/{ch['name']}"
        data.setdefault("created", datetime.now(timezone.utc).strftime("%Y-%m-%d"))
        if "tasks" not in data:
            data["tasks"] = [dict(id=i + 1, title=t, status="done" if k == "x" else "pending")
                             for i, (k, t) in enumerate([x for x in ch["tasks"] if x[0] != "h"])]
        with open(path, "w") as fh:
            json.dump(data, fh, indent=2, ensure_ascii=False)
            fh.write("\n")
        n += 1
    print(f"{args.repo}: {n} plan.json written")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("cmd", choices=["plan", "run", "plan-json"])
    ap.add_argument("--apps-dir", default=os.path.expanduser("~/stories/apps"))
    ap.add_argument("--prs", default=os.path.expanduser("~/.cache/stories-migrate/stories-open-prs.tsv"))
    ap.add_argument("--health", default=os.path.expanduser("~/.cache/stories-migrate/stories-main-health.txt"))
    ap.add_argument("--change-repos", default=",".join(M.FLEET))
    ap.add_argument("--out", default="/tmp/stories-plan")
    ap.add_argument("--repos", default="")
    ap.add_argument("--repo", default="")
    ap.add_argument("--pace", type=float, default=6.0)
    ap.add_argument("--reserve", type=int, default=1500)
    args = ap.parse_args()
    args.change_repos = [r for r in args.change_repos.split(",") if r]
    {"plan": plan, "run": run, "plan-json": plan_json}[args.cmd](args)


if __name__ == "__main__":
    main()
