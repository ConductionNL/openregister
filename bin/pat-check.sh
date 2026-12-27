#!/bin/bash
# pat-check.sh <short>: one line on whether this session's GitHub token is the account's own, correctly set-up PAT
# (Ruben, 25 Dec 2026: no Claude App badge, GraphQL for auto-merge). Prints, never the token itself:
#   pat-check <short> as=<login> expected=<login> source=<PAT|default> type=<fine-grained|classic|app|?> graphql=<ok|fail>
#   write=<WRITE|READ|...> verdict=<ok|MISMATCH|NO-PAT|NO-GRAPHQL|NO-WRITE>
short=${1:?usage: pat-check.sh <short>}; short=${short%%-*}  # a worker name like ag-6 counts as its account ag
# Use the account's own token when the environment has one (Ruben, 25 Dec 2026), as every pool script does.
[ -n "${PAT:-}" ] && export GH_TOKEN="$PAT"
st=$(cd "$(dirname "$0")/.." && pwd)
expected=$(awk -v s="$short" '$1==s{print $2}' "$st/accounts/worker-logins.tsv")
src=default
# PAT is used when gh is the setup's wrapper (scripts/cloud-env/setup.sh) or GH_TOKEN already holds it.
if [ -n "${PAT:-}" ] && { [ "${GH_TOKEN:-}" = "$PAT" ] || grep -q 'GH_TOKEN="\$PAT"' "$(command -v gh)" 2>/dev/null; }; then src=PAT; fi
hdr=$(gh api -i user 2>/dev/null)
as=$(sed -n '/^{/,$p' <<<"$hdr" | jq -r '.login // empty' 2>/dev/null)
# No expiry: in cloud sessions the expiration header does not belong to the PAT (27 Dec 2026: it reported today's
# date every day for PATs that expire in late 2026 or 2027), so it only raised false alarms.
scopes=$(grep -i '^x-oauth-scopes:' <<<"$hdr" | cut -d' ' -f2- | tr -d '\r')
tok=${GH_TOKEN:-}; [ "$src" = PAT ] && tok=$PAT
case "$tok" in github_pat_*) type=fine-grained;; ghp_*) type=classic;; ghs_*|ghu_*) type=app;; gho_*) type=oauth;; *) type='?';; esac
gq=$(gh api graphql -f query='{viewer{login}}' --jq .data.viewer.login 2>/dev/null)
# An error body (for example "GitHub GraphQL is not available from Claude Code sessions") is not a login.
[[ "$gq" =~ ^[A-Za-z0-9-]+$ ]] && graphql=ok || graphql=blocked
write=$(gh api repos/ConductionNL/openregister --jq '.permissions|if .admin then "ADMIN" elif .maintain then "MAINTAIN" elif .push then "WRITE" else "READ" end' 2>/dev/null)
verdict=ok
[ "$src" = PAT ] || verdict=NO-PAT
[ -n "$as" ] && [ "${as,,}" = "${expected,,}" ] || verdict=MISMATCH
[ "$verdict" = ok ] && [ "$graphql" = ok ] || { [ "$verdict" = ok ] && verdict=NO-GRAPHQL; }
[ "$verdict" = ok ] && case "$write" in WRITE|MAINTAIN|ADMIN) ;; *) verdict=NO-WRITE;; esac
unset tok
echo "pat-check $short as=${as:-none} expected=${expected:-none} pat=$([ -n "${PAT:-}" ] && echo present || echo absent) source=$src type=$type${scopes:+ scopes=${scopes// /}} graphql=$graphql write=${write:-?} verdict=$verdict"
