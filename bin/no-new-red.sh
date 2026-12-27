#!/bin/bash
# no-new-red.sh <owner/repo> <pr>: exit 0 when every check on the PR head finished and each failing check also fails on
# main (latest completed code-quality run, plus main's own check runs) (Ruben, 14 Dec 2026: merge when nothing gets
# worse, until main is green). REST only: cloud sessions have no GraphQL. Prints the reason when it says no.
# It says nothing about review: bin/review-queue.py gate is the review half of the merge gate (24 Dec 2026).
# The Codeberg mirror, CodeQL Analyze and checks named "not yet blocking" are not counted.
R=$1; n=$2
norm() { sed 's#^.*/ ##; s# (pull_request)$##; s# (push)$##' | sort -u; }
# Latest check run per name on a commit, as "name<TAB>status<TAB>conclusion".
runs() { gh api --paginate "repos/$R/commits/$1/check-runs?per_page=100" --jq '.check_runs[]|[.id,.name,.status,(.conclusion//"")]|@tsv' 2>/dev/null \
  | sort -t$'\t' -k2,2 -k1,1nr | awk -F'\t' '!seen[$2]++{print $2"\t"$3"\t"$4}'; }
head=$(gh api repos/$R/pulls/$n --jq .head.sha) || { echo "pr not readable"; exit 2; }
# Compare with the PR's own base (nextcloud-vue PRs target development, whose reds differ from main's; ag-8, 16 Dec).
base=$(gh api repos/$R/pulls/$n --jq .base.ref); base=${base:-main}
# A PR merges only when tested against the main it lands on (Ruben, 23 Dec 2026). Only a PR that would otherwise merge
# gets the base merged in (update-branch, a merge commit, never a rebase) and waits for its new checks: updating every
# behind PR on every round re-ran CI for 100+ PRs per merge.
ok() {
  # Ruben's rule is about main. A workstream branch has no required checks and its promotion to main is tested in
  # full, so a PR into one merges behind its base (27 Dec 2026: updating every behind stream PR after each merge kept
  # ~940 approved stream PRs waiting and re-ran CI on 100+ PRs a round).
  case "$base" in feature/test-coverage|feature/performance|feature/refactoring) exit 0;; esac
  behind=$(gh api "repos/$R/compare/$base...$head" --jq .behind_by 2>/dev/null)
  [ "${behind:-0}" -gt 0 ] || exit 0
  # NNR_READONLY=1 (bin/review-queue.py, a reviewer): report a behind PR as green and never touch its branch.
  [ -n "${NNR_READONLY:-}" ] && { echo "behind $base by $behind, not updated (read-only)"; exit 0; }
  gh api -X PUT "repos/$R/pulls/$n/update-branch" >/dev/null 2>&1 && { echo "behind $base by $behind, base merged in, checks rerun"; exit 2; }
  echo "behind $base by $behind, update-branch refused (conflict?)"; exit 2
}
c=$(runs $head)
[ -z "$(echo "$c" | grep -vF '${{' | awk -F'\t' '$2!="completed"')" ] || { echo "checks still running"; exit 2; }
# A check whose latest run was cancelled (the round's queue clear, 23 Dec 2026) never tested this head: not green.
[ -z "$(echo "$c" | grep -vF '${{' | grep -vE "Codeberg|Analyze \(|not yet blocking" | awk -F'\t' '$3=="cancelled"')" ] || { echo "checks cancelled, head not tested"; exit 2; }
# Cancelled runs are not red: a superseded run is cancelled, and its jobs keep unexpanded matrix names (${{ ... }})
# that no newer run ever reports again.
fails=$(echo "$c" | awk -F'\t' '$3~/^(failure|timed_out|action_required|startup_failure)$/{print $1}' | grep -vF '${{' | grep -vE "Codeberg|Analyze \(|not yet blocking" | norm | sed '/^$/d')
[ -z "$fails" ] && ok
cache=${TMPDIR:-/tmp}/no-new-red/${R//\//_}_${base//\//_}; mkdir -p ${cache%/*}
if [ -n "$(find $cache -mmin -10 2>/dev/null)" ]; then mainfails=$(cat $cache); else
# A cancelled or skipped run lists no failed jobs, so it would make every red on main look new: take the latest run that finished.
# Every workflow on main counts, not only code-quality.yml: keepiq's 'Federation (two instances)' fails on main too
# (ag-7, 16 Dec), so its two-instances job is no new red on a PR. Latest finished run per workflow among main's last 100.
rids=$(gh api "repos/$R/actions/workflows/code-quality.yml/runs?branch=$base&status=completed&per_page=100" --jq '[.workflow_runs[]|select(.conclusion=="failure" or .conclusion=="success")][0]|select(.conclusion=="failure")|.id' 2>/dev/null)
rids="$rids $(gh api "repos/$R/actions/runs?branch=$base&status=completed&per_page=100" --jq '[.workflow_runs[]|select(.conclusion=="failure" or .conclusion=="success")]|group_by(.workflow_id)|.[]|max_by(.run_number)|select(.conclusion=="failure")|.id' 2>/dev/null)"
# Push runs only as well: skipped issue_comment runs (Backport, 83 of main's last 100 on 27 Dec 2026) pushed
# api-test-coverage out of that window, so main's own Newman red read as a new red on every PR (dd-5).
# A "success" whose path filter skipped every step tested nothing (api-test-coverage on main at b7ebc906, 27 Dec
# 2026: Newman's steps all skipped, so main's 12 unit reds read as new on every openregister PR; dd-5). Per workflow,
# walk the latest four push runs: a failure is main's red; a success counts only when it ran more than four steps.
rids="$rids $(gh api "repos/$R/actions/runs?branch=$base&status=completed&event=push&per_page=100" --jq '[.workflow_runs[]|select(.conclusion=="failure" or .conclusion=="success")]|group_by(.workflow_id)|.[]|sort_by(-.run_number)|.[0:4]|map("\(.id):\(.conclusion)")|join(" ")' 2>/dev/null | while read -r line; do
  for rc in $line; do
    [ "${rc#*:}" = failure ] && { echo "${rc%%:*}"; break; }
    ran=$(gh api "repos/$R/actions/runs/${rc%%:*}/jobs?per_page=100" --jq '[.jobs[].steps[]?|select(.conclusion=="success")]|length' 2>/dev/null)
    [ "${ran:-0}" -gt 4 ] && break
  done
done)"
rids=$(echo $rids | tr ' ' '\n' | sort -u | tr '\n' ' ')
sha=$(gh api repos/$R/commits/$base --jq .sha)
mainfails=$( { for rid in $rids; do gh api --paginate "repos/$R/actions/runs/$rid/jobs?per_page=100" --jq '.jobs[]|select(.conclusion=="failure")|.name' 2>/dev/null; done; runs $sha | awk -F'\t' '$3=="failure"{print $1}'; } | norm | sed '/^$/d')
echo "$mainfails" > $cache.$$ && mv $cache.$$ $cache; fi
new=$(comm -23 <(echo "$fails") <(echo "$mainfails") | sed '/^$/d')
# Reds the coordinator DECIDED are inherited for one PR (a workflow main never runs): bin/inherited-reds.txt,
# lines "<owner/repo>#<pr><TAB><check name>" (ag-7, 17 Dec; keepiq#2287 mobile-e2e, DECIDED 16 Dec 22:02Z).
inh=$(awk -F'\t' -v k="$R#$n" '$1==k{print $2}' "$(dirname "$0")/inherited-reds.txt" 2>/dev/null | norm | sed '/^$/d')
[ -n "$inh" ] && new=$(comm -23 <(echo "$new" | sort -u) <(echo "$inh") | sed '/^$/d')
[ -z "$new" ] && ok
echo "new red: $(echo $new | tr '\n' ';')"; exit 1
