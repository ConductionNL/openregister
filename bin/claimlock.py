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
import time
import random
from datetime import datetime, timedelta, timezone

REPO = "repos/ConductionNL/openregister/contents"
# Locks live on a branch of their own (29 Dec 2026): sig-pipeline/state takes a commit every 3 to 4 seconds, so every
# lock push there raced the heartbeats; this branch carries only lock commits and a tiny tree.
BRANCH = "sig-pipeline/locks"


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


_CACHE = {}


def _cached(file):
    """A lock file's text from one fetch of the locks branch per process (empty when there is none)."""
    if "tip" not in _CACHE:
        _git("fetch", "-q", "--depth", "1", "--no-tags", "origin", f"{BRANCH}:refs/claimlock/locks")
        _CACHE["tip"] = True
    r = _git("show", f"refs/claimlock/locks:accounts/claims/{file}")
    return r.stdout if r.returncode == 0 else ""


def holder(ref, hours, live=False):
    """(worker, at) of a live lock on ref, or None. By default read from one fetch of the locks branch per process:
    cheap enough for filtering a listing (one API call per row would cost hundreds an hour); live=True asks GitHub."""
    if live:
        r = _read(ref)
        if not r or r[0] is None:
            return None
        worker, at = r[0], r[1]
    else:
        text = _cached(ref.replace("/", "_").replace("#", "_"))
        try:
            worker, at = text.split()[:2]
            at = datetime.fromisoformat(at.replace("Z", "+00:00"))
        except ValueError:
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
        if status == 403:
            # Cloud sessions' proxy refuses contents-API writes (29 Dec 2026): take the lock with a git push instead.
            return _git_claim(ref, worker, hours)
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
        if status == 403:
            return _git_release(ref, worker)
    return False


def _git(*args, env=None, inp=None):
    try:
        return subprocess.run(["git", "-C", ST, *args], capture_output=True, text=True, timeout=60, input=inp,
                              env={**os.environ, **(env or {})})
    except subprocess.TimeoutExpired:
        return subprocess.CompletedProcess(args, 124, "", "timed out")


def _git_write(name, content, message, hours=None):
    """One lock-file change committed straight on top of the branch tip and pushed, without merging this clone.

    Cloud sessions cannot write through the contents API (their proxy refuses it, hydra#986), and a fetch-merge-push
    through st-push.sh stalled claims for minutes on a branch that takes a commit every 3 to 4 seconds (29 Dec 2026).
    Building the commit on a fresh --depth 1 fetch with plumbing needs no merge base and no worktree, so each try takes
    seconds. content None deletes the file. Returns (True, None) when pushed, (False, (worker, at)) when someone else
    holds a live lock at the tip, (False, None) when every try lost."""
    index = os.path.join(ST, ".git", "claimlock-index")
    for _ in range(12):
        if _git("fetch", "-q", "--depth", "1", "--no-tags", "origin", BRANCH).returncode != 0:
            continue
        tip = _git("rev-parse", "FETCH_HEAD").stdout.strip()
        cur = _git("show", f"{tip}:{name}")
        if content is not None and cur.returncode == 0 and cur.stdout.split():
            other = cur.stdout.split()
            if len(other) >= 2 and other[0] != content.split()[0]:
                try:
                    live = datetime.now(timezone.utc) - datetime.fromisoformat(other[1].replace("Z", "+00:00")) < timedelta(hours=hours or 0)
                except ValueError:
                    live = False
                if live:
                    return False, (other[0], other[1])
        if content is None and cur.returncode != 0:
            return True, None
        env = {"GIT_INDEX_FILE": index}
        _git("read-tree", tip, env=env)
        if content is None:
            _git("update-index", "--force-remove", name, env=env)
        else:
            blob = _git("hash-object", "-w", "--stdin", inp=content).stdout.strip()
            _git("update-index", "--add", "--cacheinfo", f"100644,{blob},{name}", env=env)
        tree = _git("write-tree", env=env).stdout.strip()
        commit = _git("commit-tree", tree, "-p", tip, "-m", message).stdout.strip()
        if commit and _git("push", "-q", "origin", f"{commit}:refs/heads/{BRANCH}").returncode == 0:
            return True, None
        time.sleep(random.uniform(0.5, 2))
    return False, None


def _git_claim(ref, worker, hours):
    """Fallback lock for sessions whose proxy refuses contents-API writes; an expired lock is taken over."""
    name = "accounts/claims/" + ref.replace("/", "_").replace("#", "_")
    now = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    return _git_write(name, f"{worker} {now}\n", f"claim {ref} {worker}", hours)[0]


def _git_release(ref, worker):
    """Fallback release for sessions whose proxy refuses contents-API writes."""
    name = "accounts/claims/" + ref.replace("/", "_").replace("#", "_")
    r = _read(ref)
    if not r or r[0] != worker:
        return None
    return _git_write(name, None, f"release {ref} {worker}")[0]
