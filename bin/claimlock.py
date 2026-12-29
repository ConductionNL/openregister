"""Claim locks on the state branch (Ruben, 25 Dec 2026: claim by self-assigning, keep GitHub free of claim comments).

On GitHub a worker claims a story by assigning its account's login, and a review by requesting its own login as
reviewer. Several workers share one account's login, so this lock decides between them: the file
accounts/claims/<owner>_<repo>_<n> holds "<worker> <UTC>", and the first worker whose write of it lands wins.

The lock file is written through GitHub's contents API, not a git push (29 Dec 2026): the state branch takes a
commit every 3 to 4 seconds, so a fetch-merge-push cycle lost nearly every race and workers read free locks as held.
Creating a file there succeeds only if it does not exist yet, and an update or delete only against the file's current
blob, so the write itself decides who holds the lock. Uses the account's PAT (environment variable PAT) when set.
"""
import base64
import json
import os
import subprocess
from datetime import datetime, timedelta, timezone

REPO = "repos/ConductionNL/openregister/contents"
BRANCH = "sig-pipeline/state"


def _api(method, ref, fields=None):
    """(status, json) of a contents API call on ref's lock file; status 0 when gh itself failed."""
    name = "accounts/claims/" + ref.replace("/", "_").replace("#", "_")
    args = ["gh", "api", "-X", method, "-i", f"{REPO}/{name}" + (f"?ref={BRANCH}" if method == "GET" else "")]
    for k, v in (fields or {}).items():
        args += ["-f", f"{k}={v}"]
    env = dict(os.environ)
    if env.get("PAT"):
        env["GH_TOKEN"] = env["PAT"]
    try:
        out = subprocess.run(args, capture_output=True, text=True, timeout=60, env=env).stdout
    except subprocess.TimeoutExpired:
        return 0, {}
    head, _, rest = out.partition("\r\n\r\n") if "\r\n\r\n" in out else out.partition("\n\n")
    try:
        status = int(head.split()[1])
    except (IndexError, ValueError):
        return 0, {}
    try:
        return status, json.loads(rest) if rest.strip() else {}
    except ValueError:
        return status, {}


def _read(ref):
    """(worker, at, sha) of ref's lock file, or None when there is none."""
    status, j = _api("GET", ref)
    if status != 200 or "content" not in j:
        return None
    try:
        worker, at = base64.b64decode(j["content"]).decode().split()[:2]
        return worker, datetime.fromisoformat(at.replace("Z", "+00:00")), j["sha"]
    except (ValueError, IndexError):
        return None, None, j["sha"]


ST = os.environ.get("STATE_DIR") or os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def holder(ref, hours, live=False):
    """(worker, at) of a live lock on ref, or None. By default read from this clone, which can be minutes behind: cheap
    enough for filtering a listing (one API call per row would cost hundreds an hour); live=True asks GitHub."""
    if live:
        r = _read(ref)
        if not r or r[0] is None:
            return None
        worker, at = r[0], r[1]
    else:
        try:
            worker, at = open(os.path.join(ST, "accounts", "claims", ref.replace("/", "_").replace("#", "_"))).read().split()[:2]
            at = datetime.fromisoformat(at.replace("Z", "+00:00"))
        except (OSError, ValueError):
            return None
    return (worker, at) if datetime.now(timezone.utc) - at < timedelta(hours=hours) else None


def claim(ref, worker, hours):
    """True when this worker holds the lock on ref after its write landed."""
    for _ in range(6):
        r = _read(ref)
        if r and r[0] and r[0] != worker and datetime.now(timezone.utc) - r[1] < timedelta(hours=hours):
            return False
        now = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
        fields = {"message": f"claim {ref} {worker}", "branch": BRANCH,
                  "content": base64.b64encode(f"{worker} {now}\n".encode()).decode()}
        if r:
            fields["sha"] = r[2]  # replace an expired or own lock, only if nobody wrote it in between
        status, _ = _api("PUT", ref, fields)
        if status in (200, 201):
            return True
        # 409 or 422: someone wrote the file or the branch moved in between; read again and decide.
    return False


def release(ref, worker):
    """Drop this worker's lock on ref (a lock held by another worker stays). False when the delete kept failing."""
    for _ in range(6):
        r = _read(ref)
        if not r or r[0] != worker:
            return None
        status, _ = _api("DELETE", ref, {"message": f"release {ref} {worker}", "branch": BRANCH, "sha": r[2]})
        if status == 200:
            return True
    return False
