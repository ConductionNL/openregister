#!/bin/bash
# st-push.sh: push the committed state-branch work in this clone, merging what others pushed meanwhile.
# Every fetch and push has a time limit, so a stalled network call costs a minute, not a run (26 Dec 2026: workers
# lost 12 to 25 minutes to a hung fetch of the state branch in a shallow clone). Append conflicts keep both sides.
# Exit 0 pushed, 1 gave up after 60 tries, 2 a conflict outside the append-only .log and .tsv files.
cd "$(dirname "$0")/.." || exit 1
if [ -f .git/shallow ]; then
  # A shallow clone cannot always find the merge base; unshallow once (the branch's commits are small).
  timeout 300 git fetch -q --no-tags --unshallow origin sig-pipeline/state 2>/dev/null
fi
for i in $(seq 1 60); do
  if ! timeout 90 git fetch -q --no-tags origin sig-pipeline/state; then sleep 3; continue; fi
  if ! git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1; then
    for f in $(git diff --name-only --diff-filter=U); do
      case "$f" in
        *.log|*.tsv) sed -i '/^<<<<<<< /d;/^=======$/d;/^>>>>>>> /d' "$f"; git add "$f";;
        *) git merge --abort; echo "st-push: $f conflicts, resolve it by hand" >&2; exit 2;;
      esac
    done
    git commit -qm "Merge sig-pipeline/state" || { git merge --abort 2>/dev/null; sleep 2; continue; }
  fi
  timeout 60 git push -q origin HEAD:sig-pipeline/state 2>/dev/null && exit 0
  sleep $((RANDOM % 4 + 1))
done
echo "st-push: gave up after 60 tries" >&2
exit 1
