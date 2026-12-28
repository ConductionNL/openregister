#!/bin/bash
# st-push.sh: push the committed state-branch work in this clone, merging what others pushed meanwhile.
# Every fetch and push has a time limit, so a stalled network call costs a minute, not a run (26 Dec 2026: workers
# lost 12 to 25 minutes to a hung fetch of the state branch in a shallow clone). Append conflicts keep both sides.
# The fetch is shallow (--depth 50): an unbounded fetch pulled openregister's whole history (2.7M objects), and the
# timeout killed git fetch but left its index-pack running at full CPU (26 Dec 2026, jc-7).
# Exit 0 pushed, 1 gave up after 60 tries, 2 a conflict outside the append-only .log, .tsv and *-log.md files
# (accounts/coord/round-log.md, .github#1309).
cd "$(dirname "$0")/.." || exit 1
for i in $(seq 1 60); do
  if ! timeout 90 git fetch -q --depth 50 --no-tags origin sig-pipeline/state; then sleep 3; continue; fi
  if ! git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1 && [ -z "$(git diff --name-only --diff-filter=U)" ]; then
    # No conflict but no merge either: the clone is more than 50 commits behind, so the shallow fetch holds no merge
    # base ("unrelated histories") and every try failed the same way (28 Dec 2026: the branch moves ~1,000 commits an
    # hour, so a clone idle for minutes is past the boundary). Deepen and merge again.
    timeout 120 git fetch -q --deepen 3000 --no-tags origin sig-pipeline/state
    git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1
  fi
  if [ -n "$(git diff --name-only --diff-filter=U)" ]; then
    for f in $(git diff --name-only --diff-filter=U); do
      case "$f" in
        *.log|*.tsv|*-log.md) sed -i '/^<<<<<<< /d;/^=======$/d;/^>>>>>>> /d' "$f"; git add "$f";;
        *) git merge --abort; echo "st-push: $f conflicts, resolve it by hand" >&2; exit 2;;
      esac
    done
    git commit -qm "Merge sig-pipeline/state" || { git merge --abort 2>/dev/null; sleep 2; continue; }
  fi
  git merge-base --is-ancestor FETCH_HEAD HEAD || { git merge --abort 2>/dev/null; sleep 2; continue; }
  timeout 60 git push -q origin HEAD:sig-pipeline/state 2>/dev/null && exit 0
  # Back off further each try: about 60 workers push this branch, and a fixed short wait lost the race 60 times.
  sleep $(( (RANDOM % 5) + (i < 10 ? i : 10) ))
done
echo "st-push: gave up after 60 tries" >&2
exit 1
