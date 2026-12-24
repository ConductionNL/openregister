#!/bin/bash
# stream-merge.sh (REST only, for the cloud coordinator): merge Ruben's ready PRs into the workstream branches
# feature/{test-coverage,performance,refactoring}. Those bases run no CI; the daily promotion PR to main runs it.
# A PR labelled `hold` is never merged.
repos="openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq"
# Authors the pool trusts, one login per line (accounts/fleet-authors.txt); a jq array for the filters below.
AUTH=$(grep -vE '^\s*(#|$)' "${STATE_DIR:-$(cd "$(dirname "$0")/../.." && pwd)}/accounts/fleet-authors.txt" 2>/dev/null | jq -R . | jq -sc . ); [ -n "$AUTH" ] && [ "$AUTH" != "[]" ] || AUTH='["rubenvdlinde"]'
merged=0; skipped=0
for r in $repos; do
  for n in $(gh api --paginate "repos/ConductionNL/$r/pulls?state=open&per_page=100" --jq '.[]|select(.draft==false and (any(.labels[]; .name=="hold")|not) and (.user.login as $u | '"$AUTH"' | index($u) != null) and (.base.ref|test("^feature/(test-coverage|performance|refactoring)$")))|.number' 2>/dev/null | grep -E '^[0-9]+$' | sort -n); do
    if out=$(gh api -X PUT "repos/ConductionNL/$r/pulls/$n/merge" -f merge_method=merge 2>&1); then merged=$((merged+1)); echo "merged $r#$n"; else skipped=$((skipped+1)); echo "failed $r#$n: $(echo "$out" | tail -1 | cut -c1-150)"; fi
  done
done
echo "stream-merge: merged $merged, skipped $skipped"
