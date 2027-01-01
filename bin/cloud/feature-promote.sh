#!/bin/bash
# feature-promote.sh (REST only, for the cloud coordinator). Daily promotion of the workstream branches into main.
#   sync   merge main into feature/{performance,refactoring,test-coverage} and, when none is open, cut a snapshot
#          feature/promote/<stream>-<stamp> within 1,000 lines (bin/promo-cut.py) and open its PR to main
#   merge  merge a promotion PR (merge commit) when bin/no-new-red.sh passes, GitHub says it is mergeable and another
#          worker approved its current head (bin/review-queue.py gate; a promotion's author worker is "coordinator")
# A red promotion stays open. Once per head SHA its red checks go as a comment on the app's epic (accounts/coord/
# stories-ledger.tsv, key app:<repo>), and a kind:fix story "Promotion feature/<stream> into main is green" is opened
# under that epic unless an open one exists (Ruben, 24 Dec 2026: issues, not the queue). Dedupe: promote-red-told.txt.
mode=${1:-merge}; st=$(cd "$(dirname "$0")/../.." && pwd); log=$st/accounts/coord/feature-promote.log; told=$st/accounts/coord/promote-red-told.txt; ledger=$st/accounts/coord/stories-ledger.tsv; start=$(date -u +%FT%TZ)
touch "$log" "$told"
# tell_red <repo> <stream> <pr> <head8> <why>: comment the red on the app's epic; open the fix story when none is open.
tell_red() { local r=$1 s=$2 pr=$3 head=$4 why=$5 R=ConductionNL/$1 epic er en checks story cover ac tasks body new list
  epic=$(awk -F'\t' -v k="app:$r" '$1==k{print $2"#"$3; exit}' "$ledger")
  [ -n "$epic" ] || { echo "$(date -u +%FT%TZ) $r feature/$s #$pr red, no epic app:$r in the ledger" >> "$log"; return 1; }
  er=${epic%#*}; en=${epic#*#}
  checks=$(echo "${why#new red: }" | tr ';' '\n' | sed 's/^ *//; s/ *$//; /^$/d')
  story=$(gh api --paginate "repos/ConductionNL/$er/issues/$en/sub_issues?per_page=100" --jq ".[]|select(.state==\"open\" and any(.labels[]; .name==\"kind:fix\") and (.title|ascii_downcase|contains(\"promotion\")) and (.title|contains(\"feature/$s\")))|.number" 2>/dev/null | head -1)
  if [ -n "$story" ]; then cover="Already covered by the open story ConductionNL/$er#$story."
  else
    ac=$(echo "$checks" | while IFS= read -r c; do printf -- '- Given promotion PR %s#%s (feature/%s into main)\n  When its checks run against the current main\n  Then the check `%s` is green.\n' "$R" "$pr" "$s" "$c"; done)
    tasks=$(echo "$checks" | while IFS= read -r c; do printf -- '- [ ] Make `%s` green on feature/%s\n' "$c" "$s"; done)
    body=$(printf 'As the coordinator, I want the promotion of feature/%s into main in %s to be green, so that the %s workstream reaches main.\n\n## Acceptance criteria\n%s\n\n## Definition of done\n- Every check listed above is green on %s#%s (bin/no-new-red.sh exits 0).\n- The fix is merged into feature/%s; the coordinator round promotes it.\n\n## Tasks\n%s\n\n## Spec\nNone, no behaviour change (a CI fix on the workstream branch).\n\n## Branch\nBranch from feature/%s, PR back into feature/%s.\n\nOpened by bin/cloud/feature-promote.sh for head %s.' "$s" "$r" "$s" "$ac" "$R" "$pr" "$s" "$tasks" "$s" "$s" "$head")
    new=$(jq -n --arg t "Promotion feature/$s into main is green" --arg b "$body" '{title:$t, body:$b, labels:["story","priority:1","points:3","model:any","status:ready","kind:fix"]}' | gh api -X POST "repos/ConductionNL/$er/issues" --input - --jq '"\(.number) \(.id)"' 2>/dev/null)
    if [ -n "$new" ]; then
      gh api -X POST "repos/ConductionNL/$er/issues/$en/sub_issues" -F sub_issue_id=${new#* } >/dev/null 2>&1 || echo "$(date -u +%FT%TZ) $r story $er#${new% *} not linked under epic #$en" >> "$log"
      story=${new% *}; cover="No open story covered them, so this round opened ConductionNL/$er#$story."
    else cover="No open story covers them, and opening one failed; the next red round tries again."; fi
  fi
  list=$(echo "$checks" | sed 's/^/- `/; s/$/`/')
  gh api -X POST "repos/ConductionNL/$er/issues/$en/comments" -f body="Promotion $R#$pr (feature/$s into main, head $head) is red. Checks red here and not on main:
$list

$cover" >/dev/null 2>&1 || return 1
  echo "$(date -u +%FT%TZ) $r feature/$s #$pr red told on $er#$en (story #${story:-none})" >> "$log"
}
apps="openregister dossiq pipelinq shillinq integriq learniq portaliq humaniq thematiq filinq decidiq keepiq opencatalogi buildiq hermiq stackiq launchpad larpinq planninq versioniq"
for r in $apps; do for s in performance refactoring test-coverage; do
  b=feature/$s; R=ConductionNL/$r
  ahead=$(gh api "repos/$R/compare/main...$b" --jq .ahead_by 2>/dev/null) || continue
  [ "${ahead:-0}" -gt 0 ] || continue
  # A promotion is a PR from a frozen snapshot feature/promote/<stream>-<stamp> (Ruben, 30 Dec 2026); an old PR straight
  # from the live stream branch still counts, so a second promotion is never opened next to one.
  pr=$(gh api "repos/$R/pulls?state=open&base=main&per_page=100" --jq "[.[]|select(.head.ref==\"$b\" or (.head.ref|startswith(\"feature/promote/$s-\")))|.number]|first // empty" 2>/dev/null)
  if [ "$mode" = sync ]; then
    code=$(gh api -X POST repos/$R/merges -f base=$b -f head=main -f commit_message="chore: merge main into $b (daily promotion)" -i 2>/dev/null | head -1 | awk '{print $2}')
    [ "$code" = 409 ] && echo "$(date -u +%FT%TZ) $r $b CONFLICT merging main in" >> "$log"
    if [ -z "$pr" ]; then
      # Cut the snapshot at the newest stream commit within 1,000 hand-written lines of main, never above 2,000
      # (Ruben, 30-31 Dec 2026); bin/promo-cut.py prints "<sha> <lines> <taken> <total>", or SPLIT and exits 5.
      cut=$(python3 "$st/bin/promo-cut.py" $r $b 2>>"$log") || { echo "$(date -u +%FT%TZ) $r $b no snapshot: ${cut:-cut failed}" >> "$log"; continue; }
      read -r sha lines taken total <<< "$cut"; stamp=$(date -u +%Y%m%d-%H%M)
      gh api -X POST repos/$R/git/refs -f ref=refs/heads/feature/promote/$s-$stamp -f sha=$sha >/dev/null 2>&1 || continue
      pr=$(gh api -X POST repos/$R/pulls -f base=main -f head=feature/promote/$s-$stamp -f title="feat: promote $b (snapshot $stamp)" -f body="Snapshot of $b at $sha: $taken of $total first-parent commits, $lines hand-written lines (aim 1,000, never above 2,000; Ruben 31 Dec 2026). Reviewed by its parts with bin/review-queue.py promo-check; merged with a merge commit once approved and green." -F draft=false --jq .number 2>/dev/null)
      echo "$(date -u +%FT%TZ) $r $b opened snapshot PR #$pr ($taken of $total commits, $lines lines)" >> "$log"
    fi
  else
    [ -n "$pr" ] || continue
    why=$("$st/bin/no-new-red.sh" $R $pr); rc=$?
    [ $rc = 1 ] && echo "$(date -u +%FT%TZ) $r $b #$pr held: $why" >> "$log"
    if [ $rc = 1 ]; then
      head=$(gh api repos/$R/pulls/$pr --jq '.head.sha[0:8]'); key="$r#$pr@$head"
      if ! grep -qF "$key" "$told"; then
        tell_red $r $s $pr $head "$why" && echo "$key" >> "$told"
      fi
    fi
    mg=$(gh api repos/$R/pulls/$pr --jq .mergeable 2>/dev/null)
    # A promotion PR is reviewed like any other (24 Dec 2026): it merges only with another worker's approval of its head.
    if [ $rc = 0 ] && [ "$mg" = true ]; then
      rv=$(STATE_DIR=$st python3 "$st/bin/review-queue.py" gate "$R#$pr" 2>&1) || { echo "$(date -u +%FT%TZ) $r $b #$pr held: $(tail -1 <<<"$rv")" >> "$log"; rc=3; }
    fi
    if [ $rc = 0 ] && [ "$mg" = true ] && [ -n "${NO_BYPASS:-}" ] && [ "$(gh api repos/$R/pulls/$pr --jq .mergeable_state 2>/dev/null)" = blocked ]; then
      echo "$(date -u +%FT%TZ) $r $b #$pr held: needs a bypass (ruleset blocks a normal merge)" >> "$log"; rc=3
    fi
    if [ $rc = 0 ] && [ "$mg" = true ]; then
      gh api -X PUT repos/$R/pulls/$pr/merge -f merge_method=merge >/dev/null 2>&1 && echo "$(date -u +%FT%TZ) $r $b PROMOTED #$pr" >> "$log"
      # Auto-delete of merged head branches must never take a workstream branch away: recreate it from main.
      sleep 5; gh api repos/$R/git/ref/heads/$b >/dev/null 2>&1 || { gh api -X POST repos/$R/git/refs -f ref=refs/heads/$b -f sha=$(gh api repos/$R/git/ref/heads/main --jq .object.sha) >/dev/null 2>&1 && echo "$(date -u +%FT%TZ) $r $b recreated from main after promotion" >> "$log"; }
    fi
  fi
done; done
awk -v s="$start" '$1>=s' "$log" | tail -10
