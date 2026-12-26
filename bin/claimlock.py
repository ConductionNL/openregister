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


def _sync():
    _git("fetch", "-q", "--depth", "50", "--no-tags", "origin", "sig-pipeline/state")
    if _git("merge", "-q", "--no-edit", "FETCH_HEAD").returncode != 0:
        # A conflict can only be another worker's claim file: theirs landed first.
        _git("checkout", "--theirs", "accounts/claims")
        _git("add", "-A", "accounts/claims")
        _git("commit", "-qm", "Merge sig-pipeline/state")


def holder(ref, hours):
    """(worker, at) of a live lock on ref, or None."""
    try:
        worker, at = open(_path(ref)).read().split()[:2]
        at = datetime.fromisoformat(at.replace("Z", "+00:00"))
    except (OSError, ValueError):
        return None
    return (worker, at) if datetime.now(timezone.utc) - at < timedelta(hours=hours) else None


def claim(ref, worker, hours):
    """True when this worker holds the lock on ref after its push landed."""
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
            return True
        _sync()
        h = holder(ref, hours)
        if h and h[0] != worker:
            return False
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
