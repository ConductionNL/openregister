#!/bin/bash
# Merges the pool's ready PRs, as Ruben, with a merge commit, never past the ruleset (since 25 Dec 2026). Ruben approved this on
# 13 Dec 2026 (laptop) and 15 Dec 2026 (pool merge routines), REST only (cloud sessions have no GraphQL).
# Since 24 Dec 2026 there is no queue: a PR is ready when the branch model allows it and nobody holds it.
#   - base main (nextcloud-vue: development) from feature/*, hotfix/*, dependabot/* or release/v*, or any head into
#     feature/{test-coverage,performance,refactoring};
#   - author in accounts/fleet-authors.txt, open, non-draft, mergeable, no `hold` label, bin/no-new-red.sh passing;
#   - approved for its current head by a worker other than its author, with no later change request
#     (`bin/review-queue.py gate`, since 24 Dec 2026; the workflow sync and a revert of a red merge are exempt);
#   - never the never-land list, zaakafhandelapp, Softwarecatalogus or ConductionNL/.github.
# Usage: bin/pool-merge.sh [max] [repo ...]. DRY=1 prints what it would merge and skip, merges nothing, writes nothing
# and runs bin/no-new-red.sh only with NNR_READONLY=1 (no update-branch), so a dry run changes nothing anywhere.
st=${STATE_DIR:-$(cd "$(dirname "$0")/.." && pwd)}; cd $st || exit 1
export DRY=${DRY:-}
[ -n "$DRY" ] || { git fetch -q origin sig-pipeline/state && git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1; }
# Authors the pool trusts, one login per line (accounts/fleet-authors.txt); a jq array for the filters below.
AUTH=$(grep -vE '^\s*(#|$)' "$st/accounts/fleet-authors.txt" 2>/dev/null | jq -R . | jq -sc . ); [ -n "$AUTH" ] && [ "$AUTH" != "[]" ] || AUTH='["rubenvdlinde"]'
export AUTH
max=${1:-40}; shift 2>/dev/null; n=0; log=$(mktemp); export NNR="$st/bin/no-new-red.sh" RQ="$st/bin/review-queue.py" MH="$st/bin/merge-help.py" STATE_DIR="$st"
repos=${*:-openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq hydra design-system workspace-demo nextcloud-vue}
# One PR list per repo; the labels come with it, so a `hold` costs no extra call. Prints "<ok|hold> <repo>#<n>".
src() { for r in $repos; do
  live=main; [ "$r" = nextcloud-vue ] && live=development  # nextcloud-vue releases every -dev build from development
  gh api --paginate "repos/ConductionNL/$r/pulls?state=open&per_page=100" --jq "
    .[] | select(.draft==false and (.user.login as \$u | $AUTH | index(\$u) != null))
        | select((.base.ref==\"$live\" and (.head.ref|test(\"^(feature|hotfix|dependabot)/|^release/v\")))
                 or (.base.ref|test(\"^feature/(test-coverage|performance|refactoring)\$\")))
        | \"\(if any(.labels[]; .name==\"hold\") then \"hold\" else \"ok\" end) $r#\(.number)\"" 2>/dev/null; done; }
check() { ref=$1; log=$2; max=$3
  repo=${ref%#*}; num=${ref#*#}
  # Only Ruben merges in ConductionNL/.github, by hand.
  case "$repo" in zaakafhandelapp|softwarecatalogus|Softwarecatalogus|.github) return;; esac
  [ "$repo" = openregister ] && case " 9880 10464 10466 10280 10281 11622 " in *" $num "*) return;; esac
  j=$(gh api repos/ConductionNL/$repo/pulls/$num 2>/dev/null) || return
  [ "$(jq -r '.state' <<<"$j")" = open ] || return
  [ "$(jq -r '.draft' <<<"$j")" = false ] || return
  # A hold set after the list was read still counts.
  jq -e 'any(.labels[]; .name=="hold")' <<<"$j" >/dev/null && { echo "skip $ref hold label" >> $log; return; }
  mg=$(jq -r '.mergeable_state' <<<"$j")
  for k in 1 2 3; do [ "$mg" = unknown ] || break; sleep 4; mg=$(gh api repos/ConductionNL/$repo/pulls/$num --jq .mergeable_state 2>/dev/null); done
  # A conflicting PR goes to the review queue as a `conflict` row: a reviewer merges the base in and resolves it
  # (accounts/WORKER.md, "Review"; Ruben, 25 Dec 2026).
  [ "$mg" = dirty ] && { echo "skip $ref not mergeable (CONFLICTING)" >> $log
    jq -r '["RQ","ConductionNL/'"$repo"'#\(.number)",.head.sha,"-",.created_at[:10],"\(.base.ref)<-\(.head.ref)",.title[:80],"conflict"]|@tsv' <<<"$j" >> $log; return; }
  [ "$mg" = unknown ] && { echo "skip $ref not mergeable (UNKNOWN)" >> $log; return; }
  jq -e --argjson a "$AUTH" '.user.login as $u | $a | index($u) != null' <<<"$j" >/dev/null || { echo "skip $ref other author" >> $log; return; }
  # Nobody merges their own PR (Ruben, 24 Dec 2026): another worker's approval of the current head, and no later
  # change request on it. Checked before no-new-red.sh, so an unreviewed PR never gets its branch updated.
  rv=$(python3 "$RQ" gate "ConductionNL/$repo#$num" 2>&1); rc=$?; rv=$(tail -1 <<<"$rv")
  if [ $rc != 0 ]; then echo "skip $ref $rv" >> $log
    # The review queue (accounts/review-queue.tsv): unreviewed PRs that are green read-only. A final verdict is cached
    # per head for three hours, so a round re-checks only PRs that moved.
    case "$rv" in needs-review:*)
      head=$(jq -r .head.sha <<<"$j"); c=${TMPDIR:-/tmp}/review-green/${repo}_${num}_$head; mkdir -p ${c%/*}
      if [ -n "$(find $c -mmin -180 2>/dev/null)" ]; then g=$(cat $c); else
        case $(jq -r .base.ref <<<"$j") in feature/test-coverage|feature/performance|feature/refactoring) g=0;;
          *) NNR_READONLY=1 $NNR ConductionNL/$repo $num >/dev/null; g=$?;; esac
        [ $g = 2 ] || echo $g > $c; fi
      [ $g = 0 ] && jq -r --arg a "$(sed -E 's/.*author ([^,]+),.*/\1/' <<<"$rv")" '["RQ","ConductionNL/'"$repo"'#\(.number)",.head.sha,$a,.created_at[:10],"\(.base.ref)<-\(.head.ref)",.title[:80]]|@tsv' <<<"$j" >> $log;;
    esac; return; fi
  if [ -n "$DRY" ]; then
    why=$(NNR_READONLY=1 $NNR ConductionNL/$repo $num) || { echo "skip $ref failing checks: $why" >> $log; return; }
    echo "WOULD-MERGE $ref (mergeable_state $mg; $rv; checks: ${why:-green})" >> $log; return; fi
  why=$($NNR ConductionNL/$repo $num) || { echo "skip $ref failing checks: $why" >> $log
    # A new red goes back to its author's account to fix; cancelled checks run again instead of being bypassed; a
    # reviewed PR still waiting for its checks gets GitHub's auto-merge (AUTO_MERGE=1, the laptop round), so GitHub
    # merges it by the ruleset once they pass (Ruben, 25 Dec 2026).
    case "$why" in
      "new red:"*) python3 "$RQ" red "ConductionNL/$repo#$num" --why "${why#new red: }" >/dev/null 2>&1;;
      "checks cancelled"*) python3 "$MH" kick "ConductionNL/$repo#$num" >/dev/null 2>&1;;
    esac
    [ -n "${AUTO_MERGE:-}" ] && case "$why" in "checks still running"*|"behind"*|"checks cancelled"*) python3 "$MH" auto "ConductionNL/$repo#$num" >/dev/null 2>&1;; esac
    return; }
  # Never past the ruleset (Ruben, 25 Dec 2026: the setup must not produce PRs that need a bypass). Checked after the
  # review gate and the checks, because GitHub also reports `blocked` for a PR that simply has no approval yet. What is
  # still blocked here (a required check red, cancelled or never run) gets its checks re-run and, on the laptop
  # (AUTO_MERGE=1), GitHub's auto-merge; a required check red on main too waits for main to turn green.
  mg=$(gh api repos/ConductionNL/$repo/pulls/$num --jq .mergeable_state 2>/dev/null)
  if [ "$mg" = blocked ]; then
    echo "skip $ref blocked by the ruleset: checks re-run, auto-merge on" >> $log
    python3 "$MH" kick "ConductionNL/$repo#$num" >/dev/null 2>&1
    [ -n "${AUTO_MERGE:-}" ] && python3 "$MH" auto "ConductionNL/$repo#$num" >/dev/null 2>&1
    return
  fi
  [ "$(grep -c ^MERGED $log)" -ge $max ] && return
  # Merges into one repo run one at a time: a parallel merge moves the base and GitHub refuses the next one.
  err=$(mktemp)
  if sha=$(flock /tmp/pool-merge-$repo.lock bash -c "gh api -X PUT repos/ConductionNL/$repo/pulls/$num/merge -f merge_method=merge --jq .sha 2>$err || { sleep 5; gh api -X PUT repos/ConductionNL/$repo/pulls/$num/merge -f merge_method=merge --jq .sha 2>$err; }"); then
    echo "MERGED $ref ${sha:0:8}" >> $log
  else echo "skip $ref merge refused ($mg): $(tr '\n' ' ' < $err | cut -c1-200)" >> $log; fi
  rm -f $err
}
export -f check
cands=$(src | sort -u -k2,2)
awk '$1=="hold"{print "skip "$2" hold label"}' <<<"$cands" >> $log
awk '$1=="ok"{print $2}' <<<"$cands" | xargs -r -P 8 -I{} bash -c 'check "$@"' _ {} $log $max
m=$(grep -c ^MERGED $log); s=$(grep -c ^skip $log)
if [ -n "$DRY" ]; then
  echo "DRY RUN on: $repos"; grep -E '^(WOULD-MERGE|skip)' $log | sort; echo "would merge $(grep -c ^WOULD-MERGE $log), skipped $s"; rm -f $log; exit 0
fi
# The hold list the red-PR stories work from: every PR held for new red or a conflict, with the reason.
{ echo "# PRs the pool merge held at $(date -u +%Y-%m-%dT%H:%M:%SZ): <repo>#<n> <reason>. Rewritten every run; red-PR stories fix these."
  grep -E "^skip .* (failing checks: new red|not mergeable \(CONFLICTING\)|merge refused)" $log | sed -E 's/^skip //; s/failing checks: //' | sort; } > accounts/merge-holds.txt
# The review queue workers take from (bin/review-queue.py list), oldest first.
{ echo "# Unreviewed PRs whose checks are green, and (kind conflict) PRs that conflict with their base, at $(date -u +%Y-%m-%dT%H:%M:%SZ): ref, head, author worker, created, base<-head, title, kind. Rewritten every merge round."
  grep ^RQ $log | cut -f2- | sort -t$'\t' -k4,4 -k1,1; } > accounts/review-queue.tsv
# The merge log: one line per round (accounts/coord/merges.log, union-merged).
echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) pool-merge merged $m skipped $s$( [ "$m" -gt 0 ] && echo ": $(grep ^MERGED $log | awk '{printf "%s@%s ", $2, $3}')")" >> accounts/coord/merges.log
git add accounts/coord/merges.log accounts/merge-holds.txt accounts/review-queue.tsv
if ! git diff --cached --quiet; then
  git commit -qm "chore(state): pool merge round (merged $m)"
  for i in $(seq 1 60); do git fetch -q origin sig-pipeline/state; git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1 || { sed -i '/^<<<<<<< /d;/^=======$/d;/^>>>>>>> /d' accounts/coord/merges.log; git checkout -q --ours accounts/merge-holds.txt accounts/review-queue.tsv 2>/dev/null; git add -A; git commit -qm "Merge sig-pipeline/state"; }; git push -q origin HEAD:sig-pipeline/state 2>/dev/null && break; done
fi
echo "merged $m, skipped $s"; grep ^skip $log | cut -d' ' -f3- | sort | uniq -c | sort -rn | head -5
[ -n "${POOL_MERGE_LOG:-}" ] && cp $log "$POOL_MERGE_LOG"; rm -f $log
