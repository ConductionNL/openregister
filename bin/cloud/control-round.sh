#!/bin/bash
# control-round.sh: the hourly control round, run by the "Control round" job of ConductionNL/hydra's merge-worker
# workflow (Ruben, 27 Dec 2026: a GitHub Action rather than the laptop or a cloud Claude session). It replaces the laptop's
# coord-round.sh: promotions, the pool merge (which also writes the review queue file, the hold list and the red notices
# to authors), stream merges, the morning promotion sync, CI pruning and the red-main stories. Run from a clone of the
# state branch; the token (PAT, mergingmary-conduction's until controllingconny-conduction takes over) is in GH_TOKEN.
st=$(cd "$(dirname "$0")/../.." && pwd); cd "$st" || exit 1
echo "round $(date -u +%FT%TZ) (control round)"
left=$(gh api rate_limit --jq .resources.core.remaining 2>/dev/null || echo 0)
echo "promote: $(NO_BYPASS=1 timeout 900 bin/cloud/feature-promote.sh merge 2>&1 | tail -2 | tr '\n' ' ')"
# The pool merge walks every open PR (3,000 to 4,000 calls); the merge worker shares this token, so it runs only while
# enough of the hour's budget is left for both.
if [ "${left:-0}" -ge 2500 ]; then
  echo "merge: $(STATE_DIR=$st AUTO_MERGE=1 timeout 1500 bin/pool-merge.sh 80 2>&1 | tail -3 | tr '\n' ';' | cut -c1-400)"
else
  echo "merge: skipped, only $left API calls left"
fi
echo "stream: $(STATE_DIR=$st timeout 900 bin/cloud/stream-merge.sh 2>&1 | tail -1)"
[ "$(date -u +%H)" = 06 ] && echo "promote-sync: $(timeout 900 bin/cloud/feature-promote.sh sync 2>&1 | tail -2 | tr '\n' ' ')"
echo "ci: $(timeout 600 bin/cloud/ci-prune.sh 2>&1 | tail -1)"
echo "red main: $(timeout 600 python3 bin/main-required-red.py 2>&1 | tail -1)"
git add -A accounts/coord 2>/dev/null
git commit -qm "coord: control round" 2>/dev/null && bin/st-push.sh
exit 0
