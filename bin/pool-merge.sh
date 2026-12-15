#!/bin/bash
# Merges the PRs the pool asked to merge (MERGE PLEASE / VERIFIED lines since 13 Dec) past the main ruleset, as
# Ruben (org admin), with a merge commit. Ruben approved this on 13 Dec 2026 (laptop) and 15 Dec 2026 (pool merge
# routines). Only Ruben's own PRs, open, non-draft, mergeable, no new red (bin/no-new-red.sh); never the
# never-land list, zaakafhandelapp or Softwarecatalogus. Usage: bin/pool-merge.sh [max]
st=${STATE_DIR:-$(cd "$(dirname "$0")/.." && pwd)}; cd $st || exit 1
git fetch -q origin sig-pipeline/state && git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1
max=${1:-40}; n=0; log=$(mktemp); export NNR="$st/bin/no-new-red.sh"
if [ "${2:-}" = "--cloud" ]; then
  src() { gh pr list -R ConductionNL/openregister --state open --author rubenvdlinde -L 400 --json number,headRefName,createdAt --jq 'sort_by(.createdAt)|.[]|select(.headRefName|startswith("cloud/"))|"openregister#\(.number)"'; }
else
  # Only refs that are still open, Ruben's and not draft: one search call instead of one view per queued ref.
  src() { comm -12 <(grep -E "^- 2026-12-1[3-9]T.*(MERGE PLEASE|VERIFIED)" COORDINATOR-QUEUE.md | grep -oE "\b[a-z-]+#[0-9]+" | sort -u) \
    <(gh search prs --owner ConductionNL --author rubenvdlinde --state open --draft=false -L 1000 --json number,repository --jq '.[]|"\(.repository.name)#\(.number)"' | sort -u); }
fi
check() { ref=$1; log=$2; max=$3
  repo=${ref%#*}; num=${ref#*#}
  case "$repo" in zaakafhandelapp|softwarecatalogus|Softwarecatalogus) return;; esac
  [ "$repo" = openregister ] && case " 9880 10464 10466 10280 10281 11622 " in *" $num "*) return;; esac
  j=$(gh pr view $num -R ConductionNL/$repo --json state,isDraft,mergeable,author 2>/dev/null) || return
  [ "$(jq -r '.state' <<<"$j")" = OPEN ] || return
  [ "$(jq -r '.isDraft' <<<"$j")" = false ] || return
  mg=$(jq -r '.mergeable' <<<"$j")
  for k in 1 2 3; do [ "$mg" = UNKNOWN ] || break; sleep 4; mg=$(gh pr view $num -R ConductionNL/$repo --json mergeable --jq .mergeable 2>/dev/null); done
  [ "$mg" = MERGEABLE ] || { echo "skip $ref not mergeable ($mg)" >> $log; return; }
  [ "$(jq -r '.author.login' <<<"$j")" = rubenvdlinde ] || { echo "skip $ref other author" >> $log; return; }
  why=$($NNR ConductionNL/$repo $num) || { echo "skip $ref failing checks: $why" >> $log; return; }
  [ "$(grep -c ^MERGED $log)" -ge $max ] && return
  # Merges into one repo run one at a time: a parallel merge moves the base and GitHub refuses the next one.
  if flock /tmp/pool-merge-$repo.lock bash -c "gh pr merge $num -R ConductionNL/$repo --admin --merge >/dev/null 2>&1 || { sleep 5; gh pr merge $num -R ConductionNL/$repo --admin --merge >/dev/null 2>&1; }"; then
    sha=$(gh pr view $num -R ConductionNL/$repo --json mergeCommit --jq '.mergeCommit.oid[0:8]'); echo "MERGED $ref $sha" >> $log
  else echo "skip $ref merge refused" >> $log; fi
}
export -f check
src | xargs -P 8 -I{} bash -c 'check "$@"' _ {} $log $max
m=$(grep -c ^MERGED $log); s=$(grep -c ^skip $log)
if [ "$m" -gt 0 ]; then
  echo "- $(date -u +%Y-%m-%dT%H:%M:%SZ) coordinator (pool merge) MERGED $(grep ^MERGED $log | awk '{printf "%s@%s ", $2, $3}')" >> COORDINATOR-QUEUE.md
  git add COORDINATOR-QUEUE.md && git commit -qm "chore(state): pool merge round

Assisted-by: ClaudeCode:claude-opus-5-5"
  for i in $(seq 1 60); do git fetch -q origin sig-pipeline/state; git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1 || { sed -i '/^<<<<<<< /d;/^=======$/d;/^>>>>>>> /d' COORDINATOR-QUEUE.md; git add -A; git commit -qm "Merge sig-pipeline/state"; }; git push -q origin HEAD:sig-pipeline/state 2>/dev/null && break; done
fi
echo "merged $m, skipped $s"; grep ^skip $log | cut -d' ' -f3- | sort | uniq -c | sort -rn | head -5
rm -f $log
