#!/bin/bash
# no-new-red.sh <owner/repo> <pr>: exit 0 when every check on the PR finished and each failing check also fails on
# main's latest completed code-quality run (Ruben, 14 Dec 2026: merge when nothing gets worse, until main is green).
# Prints the reason when it says no. The Codeberg mirror and CodeQL Analyze are not counted.
R=$1; n=$2
c=$(gh pr checks $n -R $R 2>/dev/null)
[ -z "$(echo "$c" | awk -F'\t' '$2=="pending"')" ] || { echo "checks still running"; exit 2; }
norm() { sed 's#^.*/ ##; s# (pull_request)$##; s# (push)$##' | sort -u; }
fails=$(echo "$c" | awk -F'\t' '$2=="fail"{print $1}' | grep -vE "Codeberg|Analyze \(" | norm | sed '/^$/d')
[ -z "$fails" ] && exit 0
cache=${TMPDIR:-/tmp}/no-new-red/${R//\//_}; mkdir -p ${cache%/*}
if [ -n "$(find $cache -mmin -10 2>/dev/null)" ]; then mainfails=$(cat $cache); else
rid=$(gh run list -R $R --workflow code-quality.yml --branch main --status completed -L 1 --json databaseId --jq '.[0].databaseId')
sha=$(gh api repos/$R/commits/main --jq .sha)
mainfails=$( { gh run view $rid -R $R --json jobs --jq '.jobs[]|select(.conclusion=="failure")|.name' 2>/dev/null; gh api "repos/$R/commits/$sha/check-runs?per_page=100" --jq '.check_runs[]|select(.conclusion=="failure")|.name' 2>/dev/null; } | norm | sed '/^$/d')
echo "$mainfails" > $cache.$$ && mv $cache.$$ $cache; fi
new=$(comm -23 <(echo "$fails") <(echo "$mainfails") | sed '/^$/d')
[ -z "$new" ] && exit 0
echo "new red: $(echo $new | tr '\n' ';')"; exit 1
