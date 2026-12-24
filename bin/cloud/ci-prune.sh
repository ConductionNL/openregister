#!/bin/bash
# ci-prune.sh (REST only, for the cloud coordinator): cancel queued pull_request runs that no longer matter: runs of PRs
# that are closed or draft, and older queued runs of the same branch and workflow. Runs on main are never cancelled.
n=0; m=0
for r in openregister opencatalogi integriq filinq thematiq launchpad stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq; do
  open=$(gh api --paginate "repos/ConductionNL/$r/pulls?state=open&per_page=100" --jq '.[]|select(.draft==false)|.head.ref' 2>/dev/null)
  gh api "repos/ConductionNL/$r/actions/runs?status=queued&event=pull_request&per_page=100" --jq '.workflow_runs[]|"\(.id)\t\(.head_branch)\t\(.workflow_id)\t\(.created_at)"' 2>/dev/null | sort -t$'\t' -k2,2 -k3,3 -k4,4r > /tmp/q.$r
  m=$((m+$(wc -l < /tmp/q.$r)))
  awk -F'\t' -v open="$open" 'BEGIN{split(open,a,"\n"); for(i in a) o[a[i]]=1} { k=$2"|"$3; if(!o[$2] || seen[k]++) print $1 }' /tmp/q.$r | while read id; do gh api -X POST repos/ConductionNL/$r/actions/runs/$id/cancel >/dev/null 2>&1 && echo x; done | wc -l > /tmp/c.$r
  n=$((n+$(cat /tmp/c.$r)))
done
echo "pruned $n of $m queued"
