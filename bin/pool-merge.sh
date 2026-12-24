#!/bin/bash
# Merges the PRs the pool asked to merge (MERGE PLEASE / VERIFIED lines since 13 Dec) past the main ruleset, as
# Ruben (org admin), with a merge commit. Ruben approved this on 13 Dec 2026 (laptop) and 15 Dec 2026 (pool merge
# routines), REST only (cloud sessions have no GraphQL). Only Ruben's own PRs, open, non-draft, mergeable, no new red (bin/no-new-red.sh); never the
# never-land list, zaakafhandelapp or Softwarecatalogus. Usage: bin/pool-merge.sh [max]
st=${STATE_DIR:-$(cd "$(dirname "$0")/.." && pwd)}; cd $st || exit 1
git fetch -q origin sig-pipeline/state && git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1
# Authors the pool trusts, one login per line (accounts/fleet-authors.txt); a jq array for the filters below.
AUTH=$(grep -vE '^\s*(#|$)' "${STATE_DIR:-$(cd "$(dirname "$0")/.." && pwd)}/accounts/fleet-authors.txt" 2>/dev/null | jq -R . | jq -sc . ); [ -n "$AUTH" ] && [ "$AUTH" != "[]" ] || AUTH='["rubenvdlinde"]'
max=${1:-40}; n=0; log=$(mktemp); export NNR="$st/bin/no-new-red.sh"
# A bare '#n' that directly continues a list started by 'repo#m' on the same line ('pipelinq#5239 aafa48cc, #5240 e21f4c79',
# 'hermiq#2392-#2395 #2397') belongs to that repo. Any other word in between ends the list, so a bare ref in prose is never guessed.
queued() { grep -E "^- 2026-12-1[3-9]T.*(MERGE PLEASE|VERIFIED)" COORDINATOR-QUEUE.md | awk '{ r = ""; s = $0; while (match(s, /([a-z-]+)?#[0-9]+/)) { gap = substr(s, 1, RSTART - 1); t = substr(s, RSTART, RLENGTH); s = substr(s, RSTART + RLENGTH); if (t ~ /^#/) { if (r != "" && gap ~ /^([ ,\/-]|[0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f][0-9a-f]+|and)*$/) print r t; else r = "" } else { r = t; sub(/#.*/, "", r); print t } } }' | sort -u; }
# Only refs that are still open, Ruben's and not draft, from one search call. The search API allows 30 calls a
# minute for the whole account (every worker shares it); when it refuses, check every queued ref one by one.
# Never merged by the round: refs in coord/hold.txt (superseded, parked, held) and refs a lane WITHDREW in the queue,
# unless a later READY line for the same ref takes the withdrawal back (coordinator 20 Dec 2026: dossiq#10034 and
# hermiq#2490 starved because one old WITHDRAWN line held them forever). Queue order is time order; the last word wins.
held() { { grep -oE "^[a-z-]+#[0-9]+" coord/hold.txt; grep -oE "(WITHDRAWN|READY) ([A-Za-z]+/)?[a-z-]+#[0-9]+" COORDINATOR-QUEUE.md | awk '{ r = $2; sub(/^[A-Za-z]+\//, "", r); s[r] = $1 } END { for (r in s) if (s[r] == "WITHDRAWN") print r }'; } | sort -u; }
# Every non-draft PR of Ruben's from feature/* or hotfix/* to main is ready under the branch model (Ruben, 16 Dec
# 2026: lanes often report a PR only in their own logs), plus what the queue names.
ready() { for r in openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq hydra design-system workspace-demo; do
  gh api --paginate "repos/ConductionNL/$r/pulls?state=open&base=main&per_page=100" --jq ".[]|select(.draft==false and (.user.login as \$u | $AUTH | index(\$u) != null) and (.head.ref|test(\"^(feature|hotfix)/\")))|\"$r#\\(.number)\"" 2>/dev/null; done
  # nextcloud-vue keeps development as its live branch (every -dev npm release comes from it; dd-5 20 Dec 2026).
  gh api --paginate "repos/ConductionNL/nextcloud-vue/pulls?state=open&base=development&per_page=100" --jq ".[]|select(.draft==false and (.user.login as \$u | $AUTH | index(\$u) != null) and (.head.ref|test(\"^(feature|hotfix)/\")))|\"nextcloud-vue#\\(.number)\"" 2>/dev/null; }
src() { open=$(for a in $(jq -r '.[]' <<<"$AUTH"); do gh api --paginate -X GET search/issues -f q="is:pr is:open draft:false author:$a org:ConductionNL" -f per_page=100 --jq '.items[]|"\(.repository_url|split("/")|last)#\(.number)"' 2>/dev/null; done | sort -u); if [ -n "$open" ]; then { comm -12 <(queued) <(echo "$open"); ready; } | sort -u | comm -23 - <(held); else { queued; ready; } | sort -u | comm -23 - <(held); fi; }
check() { ref=$1; log=$2; max=$3
  repo=${ref%#*}; num=${ref#*#}
  # Only Ruben merges in ConductionNL/.github, by hand.
  case "$repo" in zaakafhandelapp|softwarecatalogus|Softwarecatalogus|.github) return;; esac
  [ "$repo" = openregister ] && case " 9880 10464 10466 10280 10281 11622 " in *" $num "*) return;; esac
  j=$(gh api repos/ConductionNL/$repo/pulls/$num 2>/dev/null) || return
  [ "$(jq -r '.state' <<<"$j")" = open ] || return
  [ "$(jq -r '.draft' <<<"$j")" = false ] || return
  mg=$(jq -r '.mergeable_state' <<<"$j")
  for k in 1 2 3; do [ "$mg" = unknown ] || break; sleep 4; mg=$(gh api repos/ConductionNL/$repo/pulls/$num --jq .mergeable_state 2>/dev/null); done
  [ "$mg" = dirty ] && { echo "skip $ref not mergeable (CONFLICTING)" >> $log; return; }
  [ "$mg" = unknown ] && { echo "skip $ref not mergeable (UNKNOWN)" >> $log; return; }
  jq -e --argjson a "$AUTH" '.user.login as $u | $a | index($u) != null' <<<"$j" >/dev/null || { echo "skip $ref other author" >> $log; return; }
  why=$($NNR ConductionNL/$repo $num) || { echo "skip $ref failing checks: $why" >> $log; return; }
  [ "$(grep -c ^MERGED $log)" -ge $max ] && return
  # Merges into one repo run one at a time: a parallel merge moves the base and GitHub refuses the next one.
  err=$(mktemp)
  if sha=$(flock /tmp/pool-merge-$repo.lock bash -c "gh api -X PUT repos/ConductionNL/$repo/pulls/$num/merge -f merge_method=merge --jq .sha 2>$err || { sleep 5; gh api -X PUT repos/ConductionNL/$repo/pulls/$num/merge -f merge_method=merge --jq .sha 2>$err; }"); then
    echo "MERGED $ref ${sha:0:8}" >> $log
  else echo "skip $ref merge refused ($mg): $(tr '\n' ' ' < $err | cut -c1-200)" >> $log; fi
  rm -f $err
}
export -f check
src | xargs -P 8 -I{} bash -c 'check "$@"' _ {} $log $max
m=$(grep -c ^MERGED $log); s=$(grep -c ^skip $log)
# The hold list the red-pr lanes work from: every PR held for new red or a conflict, with the reason.
{ echo "# PRs the pool merge held at $(date -u +%Y-%m-%dT%H:%M:%SZ): <repo>#<n> <reason>. Rewritten every run; red-pr lanes fix these."
  grep -E "^skip .* (failing checks: new red|not mergeable \(CONFLICTING\)|merge refused)" $log | sed -E 's/^skip //; s/failing checks: //' | sort; } > accounts/merge-holds.txt
[ "$m" -gt 0 ] && echo "- $(date -u +%Y-%m-%dT%H:%M:%SZ) coordinator (pool merge) MERGED $(grep ^MERGED $log | awk '{printf "%s@%s ", $2, $3}')" >> COORDINATOR-QUEUE.md
git add COORDINATOR-QUEUE.md accounts/merge-holds.txt
if ! git diff --cached --quiet; then
  git commit -qm "chore(state): pool merge round (merged $m)"
  for i in $(seq 1 60); do git fetch -q origin sig-pipeline/state; git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1 || { sed -i '/^<<<<<<< /d;/^=======$/d;/^>>>>>>> /d' COORDINATOR-QUEUE.md; git checkout -q --ours accounts/merge-holds.txt 2>/dev/null; git add -A; git commit -qm "Merge sig-pipeline/state"; }; git push -q origin HEAD:sig-pipeline/state 2>/dev/null && break; done
fi
echo "merged $m, skipped $s"; grep ^skip $log | cut -d' ' -f3- | sort | uniq -c | sort -rn | head -5
[ -n "${POOL_MERGE_LOG:-}" ] && cp $log "$POOL_MERGE_LOG"; rm -f $log
