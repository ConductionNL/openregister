#!/usr/bin/env python3
"""Give every `status:blocked` story native blocked_by links for the blockers it names in text (.github#1291).

  bin/stories-link-deps.py --dry-run          # report only: the links it would add, and the stories it cannot read
  bin/stories-link-deps.py                    # add the links, one comment per story listing them
  bin/stories-link-deps.py move-split <owner/repo#X> <owner/repo#X1> [...] [--dry-run]
                                              # a split: every story blocked by X is blocked by the successors instead

The coordinator's unblock step releases a story the moment its native blockers close, but most blocked stories name
their blockers only as text: a `## Depends on` section, or a comment saying "Waits on X", "Blocked on X" or
"Depends on X". This reads those, turns each named issue into a blocked_by link (a named pull request becomes a link
to the issue it closes), and lists the stories that name nothing, so a product owner can add the link or a question.
Running it twice adds nothing twice: a link that exists is skipped, and a story without new links gets no comment.
REST only, like bin/stories-pick.py.
"""
import json
import os
import re
import subprocess
import sys
import time

if os.environ.get("PAT"):
    os.environ["GH_TOKEN"] = os.environ["PAT"]
ORG = "ConductionNL"

# owner/repo#n, repo#n, #n, or a github.com issue or pull URL.
REF = re.compile(
    r"(?:https://github\.com/([\w.-]+)/([\w.-]+)/(?:issues|pull)/(\d+))"
    r"|(?<![\w/#])(?:([\w.-]+)/)?([\w.-]+)?#(\d+)\b"
)
# A sentence that names a blocker.
PHRASE = re.compile(r"\b(?:waits?(?:ing)? (?:on|for)|blocked (?:on|by)|depends? on)\b((?:[^\n.;]|\.(?=\S))*)", re.I)
# A sentence that drops one: its refs are never re-added.
REMOVED = re.compile(r"\b(?:dependency|blocker)\b[^\n]*?\b(?:removed|dropped|no longer)\b|\bno longer (?:waits|blocked|depends)\b", re.I)
CLOSES = re.compile(
    r"\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?|deliver(?:s|ed)?)\s*:?\s+"
    r"(?:https://github\.com/([\w.-]+)/([\w.-]+)/issues/(\d+)|(?:([\w.-]+)/)?([\w.-]+)?#(\d+))",
    re.I,
)
MARK = "Linked its blockers"


def strip_code(text):
    """The text without fenced code blocks and inline code, whose refs are examples, not blockers."""
    text = re.sub(r"```.*?```", " ", text or "", flags=re.S)
    return re.sub(r"`[^`\n]*`", " ", text)


def refs(text, own):
    """(owner/repo, number) pairs named in text; `own` is the story's owner/repo for a bare #n."""
    out = []
    for m in REF.finditer(text):
        if m.group(3):
            key = (f"{m.group(1)}/{m.group(2)}", int(m.group(3)))
        else:
            owner, repo, num = m.group(4), m.group(5), int(m.group(6))
            if repo and owner:
                key = (f"{owner}/{repo}", num)
            elif repo:
                key = (f"{ORG}/{repo}", num)
            else:
                key = (own, num)
        if key not in out:
            out.append(key)
    return out


def removed(texts, own):
    """Refs that a body or comment says were dropped as dependencies."""
    out = set()
    for text in texts:
        for line in strip_code(text).splitlines():
            # A line can drop one blocker and keep another ("#7 removed; still waits on #8"):
            # only the clause that removes names the refs that go.
            for clause in line.split(";"):
                if REMOVED.search(clause):
                    out.update(refs(clause, own))
    return out


def outside_notes(tail, own):
    """The part of a blocker sentence that names blockers: a parenthesis after a blocker that is no issue
    ("waits for Ruben (see #44)") is a pointer, not a blocker, so its refs are left out."""
    head = tail.split("(", 1)[0]
    if "(" in tail and not refs(head, own):
        return head
    return tail


def named_blockers(body, comments, own):
    """The blockers a story names: its `## Depends on` section and every waits/blocked/depends sentence."""
    found = []
    body = strip_code(body)
    m = re.search(r"^##+\s*Depends on\s*$(.*?)(?=^##+\s|\Z)", body, re.M | re.S | re.I)
    if m:
        found += refs(m.group(1), own)
    for text in [body] + [strip_code(c) for c in comments]:
        for p in PHRASE.finditer(text):
            found += refs(outside_notes(p.group(1), own), own)
    gone = removed([body] + list(comments), own)
    out = []
    for key in found:
        if key not in out and key not in gone:
            out.append(key)
    return out


def closed_by_pr(body, own):
    """The issues a pull request body closes."""
    out = []
    for m in CLOSES.finditer(strip_code(body)):
        if m.group(3):
            key = (f"{m.group(1)}/{m.group(2)}", int(m.group(3)))
        elif m.group(5) and m.group(4):
            key = (f"{m.group(4)}/{m.group(5)}", int(m.group(6)))
        elif m.group(5):
            key = (f"{ORG}/{m.group(5)}", int(m.group(6)))
        else:
            key = (own, int(m.group(6)))
        if key not in out:
            out.append(key)
    return out


def gh(*args, data=None):
    cmd = ["gh", "api", *args] + (["--input", "-"] if data is not None else [])
    r = subprocess.run(cmd, input=json.dumps(data) if data is not None else None, capture_output=True, text=True)
    if r.returncode != 0:
        raise RuntimeError(r.stderr.strip()[:200])
    return json.loads(r.stdout) if r.stdout.strip() else {}


def search(q):
    items, page = [], 1
    while page <= 10:
        res = gh(f"search/issues?q={q.replace(' ', '+')}&per_page=100&page={page}&sort=created&order=asc")
        items += res.get("items", [])
        if len(res.get("items", [])) < 100:
            break
        page += 1
        time.sleep(2.5)
    return items


def pages(path):
    out, page = [], 1
    while True:
        sep = "&" if "?" in path else "?"
        res = gh(f"{path}{sep}per_page=100&page={page}")
        if not isinstance(res, list):
            return out
        out += res
        if len(res) < 100:
            return out
        page += 1


_issues = {}


def issue(repo, num):
    key = (repo, num)
    if key not in _issues:
        try:
            _issues[key] = gh(f"repos/{repo}/issues/{num}")
        except RuntimeError:
            _issues[key] = None
    return _issues[key]


def name(repo, num):
    return f"{repo}#{num}"


def blocker_issues(repo, num, report):
    """Resolve one named ref to the issues it stands for: itself, or the issues a named PR closes."""
    it = issue(repo, num)
    if it is None:
        report.append(f"{name(repo, num)}: cannot be read")
        return []
    if it.get("pull_request"):
        closes = [(r, n) for r, n in closed_by_pr(it.get("body") or "", repo) if issue(r, n) is not None]
        if not closes:
            report.append(f"{name(repo, num)}: a pull request that closes no issue")
        return [(r, n) for r, n in closes]
    return [(repo, num)]


def existing_links(repo, num):
    return {(i["repository_url"].split("/repos/", 1)[1], i["number"]) for i in pages(f"repos/{repo}/issues/{num}/dependencies/blocked_by")}


def link_story(story, dry, report):
    """Add the missing blocked_by links of one story; returns the names it added (or would add)."""
    repo = story["repository_url"].split("/repos/", 1)[1]
    num = story["number"]
    comments = [c.get("body") or "" for c in pages(f"repos/{repo}/issues/{num}/comments")]
    named = named_blockers(story.get("body") or "", comments, repo)
    if not named:
        return None
    have = existing_links(repo, num)
    added, unread = [], []
    for r, n in named:
        for br, bn in blocker_issues(r, n, unread):
            if (br, bn) == (repo, num) or (br, bn) in have:
                continue
            have.add((br, bn))
            if not dry:
                try:
                    gh(f"repos/{repo}/issues/{num}/dependencies/blocked_by", "-X", "POST", data={"issue_id": issue(br, bn)["id"]})
                except RuntimeError as e:
                    report.append(f"{name(repo, num)}: link to {name(br, bn)} refused ({e})")
                    continue
            added.append(name(br, bn))
    report += [f"{name(repo, num)} names {line}" for line in unread if f"{name(repo, num)} names {line}" not in report]
    if added and not dry:
        gh(f"repos/{repo}/issues/{num}/comments", "-X", "POST",
           data={"body": f"{MARK} as native links, so it is released when they close: {', '.join(added)}."})
    return added


def backfill(dry):
    report, nothing, linked = [], [], 0
    stories = search(f"org:{ORG} is:issue is:open label:story label:status:blocked")
    for s in stories:
        repo = s["repository_url"].split("/repos/", 1)[1]
        try:
            added = link_story(s, dry, report)
        except RuntimeError as e:
            report.append(f"{name(repo, s['number'])}: could not be read or linked ({e})")
            continue
        if added is None and not existing_links(repo, s["number"]):
            nothing.append(f"{name(repo, s['number'])} {s['title']}")
        elif added:
            linked += 1
            print(f"{name(repo, s['number'])}: {'would link' if dry else 'linked'} {', '.join(added)}")
    print(f"\n{len(stories)} blocked stories; {linked} {'would get' if dry else 'got'} new links.")
    if report:
        print("\nRefs it could not turn into a link:")
        for line in report:
            print(f"- {line}")
    print(f"\nNothing to read ({len(nothing)}): add the blocker as a link, or a status:needs-ruben question.")
    for line in nothing:
        print(f"- {line}")


def parse_ref(text):
    m = re.fullmatch(r"([\w.-]+)/([\w.-]+)#(\d+)", text)
    if not m:
        sys.exit(f"not an owner/repo#n reference: {text}")
    return f"{m.group(1)}/{m.group(2)}", int(m.group(3))


def move_split(old, successors, dry):
    """Every story blocked by `old` becomes blocked by the successors instead, with one comment naming the move."""
    orepo, onum = parse_ref(old)
    succ = [parse_ref(s) for s in successors]
    old_id = issue(orepo, onum)["id"]
    for dep in pages(f"repos/{orepo}/issues/{onum}/dependencies/blocking"):
        repo = dep["repository_url"].split("/repos/", 1)[1]
        num = dep["number"]
        have = existing_links(repo, num)
        new = [(r, n) for r, n in succ if (r, n) not in have]
        if (orepo, onum) not in have:
            # Already moved: the link to the old blocker is gone, so there is nothing to delete or say.
            continue
        print(f"{name(repo, num)}: {old} -> {', '.join(name(r, n) for r, n in succ)}")
        if dry:
            continue
        for r, n in new:
            gh(f"repos/{repo}/issues/{num}/dependencies/blocked_by", "-X", "POST", data={"issue_id": issue(r, n)["id"]})
        gh(f"repos/{repo}/issues/{num}/dependencies/blocked_by/{old_id}", "-X", "DELETE")
        gh(f"repos/{repo}/issues/{num}/comments", "-X", "POST",
           data={"body": f"{old} was split, so this now waits on its successors: {', '.join(name(r, n) for r, n in succ)}."})


def main(argv):
    dry = "--dry-run" in argv
    args = [a for a in argv if a != "--dry-run"]
    if args and args[0] == "move-split":
        if len(args) < 3:
            sys.exit(__doc__)
        move_split(args[1], args[2:], dry)
        return
    if args:
        sys.exit(__doc__)
    backfill(dry)


if __name__ == "__main__":
    main(sys.argv[1:])
