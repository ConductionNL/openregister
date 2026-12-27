#!/bin/bash
# Test for bin/claimlock.py against a scratch bare repo (hydra#951). A clone whose pushes all fail tries to claim
# a story another worker holds but that it never fetched; the claim must answer lost and leave the clone's claim
# files as they were, so a later push from the clone cannot overwrite the lock. A second case claims a free story through a working
# clone and must win.
#   bash bin/test-claimlock.sh [workdir]
set -u
BIN=$(cd "$(dirname "$0")" && pwd)
W=${1:-$(mktemp -d)}
mkdir -p "$W" && cd "$W" || exit 2
rm -rf bare seed a b
git init -q --bare bare
git clone -q bare seed 2>/dev/null
cd seed
git config user.name t; git config user.email t@t
git checkout -q -b sig-pipeline/state
mkdir -p accounts/claims bin
cp "$BIN/claimlock.py" bin/
touch accounts/claims/.keep
git add -A && git commit -qm seed && git push -q origin sig-pipeline/state
cd ..
for c in a b; do
    git clone -q --branch sig-pipeline/state "file://$W/bare" "$c"
    git -C "$c" config user.name t; git -C "$c" config user.email t@t
done
# dd-4 claims story 1 after clone a was made; clone a can then neither fetch nor push, so it never sees the lock.
now=$(date -u +%Y-%m-%dT%H:%M:%SZ)
echo "dd-4 $now" > b/accounts/claims/ConductionNL_x_1
git -C b add -A && git -C b commit -qm "claim x#1 dd-4" && git -C b push -q origin sig-pipeline/state
git -C a remote set-url origin "file://$W/nowhere"
fail=0
out=$(cd a && STATE_DIR="$W/a" python3 -c "
import sys; sys.path.insert(0, 'bin'); import claimlock
print(claimlock.claim('ConductionNL/x#1', 'bb-8', 2))")
[ "$out" = "False" ] || { echo "FAIL: a lost claim answered $out"; fail=1; }
[ -e a/accounts/claims/ConductionNL_x_1 ] && { echo "FAIL: after a lost claim the clone still holds $(cat a/accounts/claims/ConductionNL_x_1)"; fail=1; }
[ -n "$(git -C a status --porcelain -- accounts/claims)" ] && { echo "FAIL: the lost claim left uncommitted changes"; fail=1; }
git -C a diff --quiet origin/sig-pipeline/state HEAD -- accounts/claims || { echo "FAIL: the clone's claims differ from what it last fetched"; fail=1; }
# A free story, through a clone that can push: the claim wins and lands.
out=$(cd b && STATE_DIR="$W/b" python3 -c "
import sys; sys.path.insert(0, 'bin'); import claimlock
print(claimlock.claim('ConductionNL/x#2', 'bb-8', 2))")
[ "$out" = "True" ] || { echo "FAIL: a free claim answered $out"; fail=1; }
landed=$(git -C bare show sig-pipeline/state:accounts/claims/ConductionNL_x_2 2>/dev/null | cut -d' ' -f1)
[ "$landed" = "bb-8" ] || { echo "FAIL: the free claim did not land ($landed)"; fail=1; }
[ $fail = 0 ] && echo "PASS test-claimlock"
exit $fail
