#!/bin/bash
# feature-promote.sh (REST only, for the cloud coordinator). Daily promotion of the workstream branches into main.
#   sync   merge main into feature/{performance,refactoring,test-coverage} and open their PR to main (non-draft)
#   merge  merge a promotion PR (merge commit) when bin/no-new-red.sh passes and GitHub says it is mergeable
# A red promotion stays open; its red goes once per head to the app lane through COORDINATOR-QUEUE.md.
mode=${1:-merge}; st=$(cd "$(dirname "$0")/../.." && pwd); log=$st/accounts/coord/feature-promote.log; told=$st/accounts/coord/promote-red-told.txt; lines=$st/accounts/coord/promote-red-lines.txt; start=$(date -u +%FT%TZ)
touch "$log" "$told" "$lines"
apps="openregister dossiq pipelinq shillinq integriq learniq portaliq humaniq thematiq filinq decidiq keepiq opencatalogi buildiq hermiq stackiq launchpad larpinq planninq versioniq"
for r in $apps; do for s in performance refactoring test-coverage; do
  b=feature/$s; R=ConductionNL/$r
  ahead=$(gh api "repos/$R/compare/main...$b" --jq .ahead_by 2>/dev/null) || continue
  [ "${ahead:-0}" -gt 0 ] || continue
  pr=$(gh api "repos/$R/pulls?state=open&base=main&head=ConductionNL:$b&per_page=5" --jq '.[0].number // empty' 2>/dev/null)
  if [ "$mode" = sync ]; then
    code=$(gh api -X POST repos/$R/merges -f base=$b -f head=main -f commit_message="chore: merge main into $b (daily promotion)" -i 2>/dev/null | head -1 | awk '{print $2}')
    [ "$code" = 409 ] && echo "$(date -u +%FT%TZ) $r $b CONFLICT merging main in" >> "$log"
    if [ -z "$pr" ]; then
      pr=$(gh api -X POST repos/$R/pulls -f base=main -f head=$b -f title="feat: promote $b" -f body="Daily promotion of the $s workstream branch into main (branch model, 14 Dec 2026). Merged by the coordinator with a merge commit once every check is green." -F draft=false --jq .number 2>/dev/null)
      echo "$(date -u +%FT%TZ) $r $b opened PR #$pr ($ahead commits)" >> "$log"
    fi
  else
    [ -n "$pr" ] || continue
    why=$("$st/bin/no-new-red.sh" $R $pr); rc=$?
    [ $rc = 1 ] && echo "$(date -u +%FT%TZ) $r $b #$pr held: $why" >> "$log"
    if [ $rc = 1 ]; then
      head=$(gh api repos/$R/pulls/$pr --jq '.head.sha[0:8]'); key="$r#$pr@$head"
      if ! grep -qF "$key" "$told"; then
        echo "$key" >> "$told"
        echo "- $(date -u +%FT%TZ) coordinator DECIDED app-$r: promotion $r#$pr ($b -> main, head $head) is red: $why. Goal 1 for app-$r: fix it on $b (branch from $b, PR into $b); the round promotes it once green." >> "$lines"
      fi
    fi
    mg=$(gh api repos/$R/pulls/$pr --jq .mergeable 2>/dev/null)
    if [ $rc = 0 ] && [ "$mg" = true ]; then
      gh api -X PUT repos/$R/pulls/$pr/merge -f merge_method=merge >/dev/null 2>&1 && echo "$(date -u +%FT%TZ) $r $b PROMOTED #$pr" >> "$log"
      # Auto-delete of merged head branches must never take a workstream branch away: recreate it from main.
      sleep 5; gh api repos/$R/git/ref/heads/$b >/dev/null 2>&1 || { gh api -X POST repos/$R/git/refs -f ref=refs/heads/$b -f sha=$(gh api repos/$R/git/ref/heads/main --jq .object.sha) >/dev/null 2>&1 && echo "$(date -u +%FT%TZ) $r $b recreated from main after promotion" >> "$log"; }
    fi
  fi
done; done
awk -v s="$start" '$1>=s' "$log" | tail -10
