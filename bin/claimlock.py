"""Claim locks on the state branch (Ruben, 25 Dec 2026: claim by self-assigning, keep GitHub free of claim comments).

On GitHub a worker claims a story by assigning its account's login, and a review by requesting its own login as
reviewer. Several workers share one account's login, so this lock decides between them: the file
accounts/claims/<owner>_<repo>_<n> holds "<worker> <UTC>", and the first worker whose push of it lands wins.
"""
import os
import subprocess
from datetime import datetime, timedelta, timezone

ST = os.environ.get("STATE_DIR") or os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def _git(*args):
    # Fetches are shallow (--depth 50), see st-push.sh. A time limit per call: a stalled fetch or push of the state branch once held a worker for 10 to 25 minutes.
    try:
        return subprocess.run(["git", "-C", ST, *args], capture_output=True, text=True, timeout=90)
    except subprocess.TimeoutExpired:
        return subprocess.CompletedProcess(args, 124, "", "timed out")


def _path(ref):
    return os.path.join(ST, "accounts", "claims", ref.replace("/", "_").replace("#", "_"))


# Append-only files whose merge conflicts keep both sides: the heartbeat .log and queue .tsv files, and the
# coordinator's round log, which is Markdown but only ever appended to (28 Dec 2026, dd-6: a conflict in
# accounts/coord/round-log.md aborted every sync, and 14 claims in a row read as lost).
APPEND_ONLY = (".log", ".tsv", "-log.md")

# Why the last sync failed, or None when it merged. claim() and release() keep answering True or False; a caller
# reads this to tell "the sync failed" from "another worker holds it" (.github#1309).
sync_error = None


def _merged():
    """True when the fetched state is in HEAD, so a push of HEAD can land."""
    return _git("merge-base", "--is-ancestor", "FETCH_HEAD", "HEAD").returncode == 0


def _merge():
    """Merge FETCH_HEAD; None when merged, else why not. Never leaves the clone mid-merge."""
    if _git("merge", "-q", "--no-edit", "FETCH_HEAD").returncode == 0:
        return None
    conflicted = _git("diff", "--name-only", "--diff-filter=U").stdout.split()
    if not conflicted:
        # No conflict and no merge: the shallow fetch holds no merge base ("refusing to merge unrelated histories").
        _git("merge", "--abort")
        return "no merge base"
    # A claim file conflict is another worker's claim: theirs landed first. Append-only files keep both sides, as in
    # st-push.sh. Anything else aborts the merge: a clone left mid-merge fails every later push (26 Dec 2026, cx-3).
    _git("checkout", "--theirs", "accounts/claims")
    _git("add", "-A", "accounts/claims")
    for f in _git("diff", "--name-only", "--diff-filter=U").stdout.split():
        if f.endswith(APPEND_ONLY):
            p = os.path.join(ST, f)
            keep = [l for l in open(p).read().splitlines(True)
                    if not (l.startswith(("<<<<<<< ", ">>>>>>> ")) or l.rstrip("\n") == "=======")]
            open(p, "w").write("".join(keep))
            _git("add", f)
    left = _git("diff", "--name-only", "--diff-filter=U").stdout.split()
    if left or _git("commit", "-qm", "Merge sig-pipeline/state").returncode != 0:
        _git("merge", "--abort")
        return "conflict in " + (", ".join(left) or "the merge commit")
    return None


def _sync():
    """Fetch and merge the state branch; True when HEAD now contains it. Sets sync_error when it does not."""
    global sync_error
    if _git("fetch", "-q", "--depth", "50", "--no-tags", "origin", "sig-pipeline/state").returncode != 0:
        sync_error = "fetch of sig-pipeline/state failed"
        return False
    why = _merge()
    if why == "no merge base":
        # The branch moves about 1,000 commits an hour, so a clone idle for minutes is more than 50 behind and the
        # shallow fetch does not reach the merge base (28 Dec 2026, dd-6: 859 behind). Deepen, as st-push.sh does.
        _git("fetch", "-q", "--deepen", "3000", "--no-tags", "origin", "sig-pipeline/state")
        why = _merge()
    if why is None and _merged():
        sync_error = None
        return True
    sync_error = f"sync with sig-pipeline/state failed ({why or 'not merged'}); a fresh clone of the state branch fixes it"
    return False


def holder(ref, hours):
    """(worker, at) of a live lock on ref, or None."""
    try:
        worker, at = open(_path(ref)).read().split()[:2]
        at = datetime.fromisoformat(at.replace("Z", "+00:00"))
    except (OSError, ValueError):
        return None
    return (worker, at) if datetime.now(timezone.utc) - at < timedelta(hours=hours) else None


def claim(ref, worker, hours):
    """True when this worker holds the lock on ref after its push landed.

    False when another worker holds it, or when no push landed; then sync_error says whether the sync failed.
    """
    global sync_error
    _sync()
    h = holder(ref, hours)
    if h and h[0] != worker:
        return False
    p = _path(ref)
    os.makedirs(os.path.dirname(p), exist_ok=True)
    for _ in range(8):
        open(p, "w").write(f"{worker} {datetime.now(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')}\n")
        _git("add", p)
        _git("commit", "-qm", f"claim {ref} {worker}")
        if _git("push", "-q", "origin", "HEAD:sig-pipeline/state").returncode == 0:
            sync_error = None
            return True
        _sync()
        h = holder(ref, hours)
        if h and h[0] != worker:
            return False
    # Every push lost the race: take the local lock back out, or the next state push (st-push.sh) would publish a
    # lock for a claim the caller was told it lost (27 Dec 2026: dd-8 held 11 PRs it never reviewed that way).
    release(ref, worker)
    return False


def release(ref, worker):
    """Drop this worker's lock on ref (a lock held by another worker stays)."""
    _sync()
    p = _path(ref)
    try:
        if open(p).read().split()[0] != worker:
            return
    except (OSError, IndexError):
        return
    os.remove(p)
    _git("add", "-A", p)
    _git("commit", "-qm", f"release {ref} {worker}")
    for _ in range(8):
        if _git("push", "-q", "origin", "HEAD:sig-pipeline/state").returncode == 0:
            return
        _sync()
