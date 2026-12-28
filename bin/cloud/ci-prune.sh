#!/bin/bash
# ci-prune.sh (REST only, for the cloud coordinator): cancel queued pull_request runs that no longer matter: runs of PRs
# that are closed or draft, and older queued runs of the same branch and workflow. Runs on main are never cancelled,
# and neither are runs of an approved PR (Ruben, 25 Dec 2026: a cancelled required check made approved PRs need a bypass).
n=0; m=0
# Release runs first (Ruben, 28 Dec 2026, .github#1311): until 29 Dec 2026 08:00 UTC, in these six repos, queued runs of
# PRs into a feature/* stream branch are cancelled too; workers re-run them with their next push.
PRIO_REPOS=" openregister integriq dossiq humaniq planninq pipelinq "
[ "$(date -u +%Y%m%d%H)" \< 2026122908 ] || PRIO_REPOS=""
for r in openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq; do
  open=$(gh api --paginate "repos/ConductionNL/$r/pulls?state=open&per_page=100" --jq '.[]|select(.draft==false)|.head.ref' 2>/dev/null)
  stream=""
  case "$PRIO_REPOS" in *" $r "*) stream=$(gh api --paginate "repos/ConductionNL/$r/pulls?state=open&per_page=100" --jq '.[]|select(.base.ref|startswith("feature/"))|.head.ref' 2>/dev/null);; esac
  approved=$(gh api "search/issues?q=repo:ConductionNL/$r+is:pr+is:open+review:approved&per_page=100" --jq '.items[].number' 2>/dev/null | while read n; do gh api repos/ConductionNL/$r/pulls/$n --jq .head.ref 2>/dev/null; done)
  gh api "repos/ConductionNL/$r/actions/runs?status=queued&event=pull_request&per_page=100" --jq '.workflow_runs[]|"\(.id)\t\(.head_branch)\t\(.workflow_id)\t\(.created_at)"' 2>/dev/null | sort -t$'\t' -k2,2 -k3,3 -k4,4r > /tmp/q.$r
  m=$((m+$(wc -l < /tmp/q.$r)))
  awk -F'\t' -v open="$open" -v approved="$approved" -v stream="$stream" 'BEGIN{split(open,a,"\n"); for(i in a) o[a[i]]=1; split(approved,b,"\n"); for(i in b) ap[b[i]]=1; split(stream,c,"\n"); for(i in c) if(c[i]!="") st[c[i]]=1} ap[$2]{next} { k=$2"|"$3; if(!o[$2] || st[$2] || seen[k]++) print $1 }' /tmp/q.$r | while read id; do gh api -X POST repos/ConductionNL/$r/actions/runs/$id/cancel >/dev/null 2>&1 && echo x; done | wc -l > /tmp/c.$r
  n=$((n+$(cat /tmp/c.$r)))
done
echo "pruned $n of $m queued"
