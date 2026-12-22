# Lane nb-zuiddrecht-conflicts-1222 (coordinator, Ruben 22 Dec 2026)

Rules: accounts/WORKER.md. Git identity Ruben van der Linde <ruben@conduction.nl>. NO Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. Never touch any cluster, Argo, DNS or Cloudflare.

Repo: ConductionNL/Nextcloud-base (public, default branch main). This repo normally lets only humans push. Ruben's explicit permission for THIS lane (22 Dec): you may push to exactly two existing PR branches, `feat/tenant-extra-hostnames` (#138) and `add-tenant/zuiddrecht-prod` (#145). No other branch, never force-push, never rebase a pushed branch, NEVER merge or approve any Nextcloud-base PR, never touch main.

State 22 Dec: both branches are 166 commits behind main and CONFLICTING. #138 has Robert's (rjzondervan) CHANGES_REQUESTED review of 14 Oct with 8 threads, all still unresolved, although every finding was already answered in October: f1, f2, f5, f6, f7, f8 by fix PR #142 (merged into the branch, commits 34c94c0, 6b0bc18, 13687d4, 71e97bc/6da1eaa, 50934c5/bf29d92, 72bb9e3), f3 (apex HSTS) by cb163ee, f4 (no own/paid cert per extra host) by documentation in 4e449cb. Ruben decided 22 Dec: f4 stays documentation only (extra hosts get Let's Encrypt; a per-host own cert is a known limitation for a later PR). #145 (tenant zuiddrecht-prod) is stacked on #138 (it contains #138's commits plus the tenant file nextcloud-platform/values/tenants/tenant-zuiddrecht-prod.yaml).

Task:
1. #138: `git merge origin/main` into feat/tenant-extra-hostnames, resolve every conflict keeping both main's changes and the extraHostnames feature (main has moved 166 commits: read what changed in validate-values.sh, the ApplicationSet and docs first). Re-check the "existing tenants render byte-identical" claim against main's CURRENT tenant files (the October count was 89). Run the repo's own checks: scripts/verify.sh and nextcloud-platform/tests/run-tests.sh (plus render-extra-hosts.sh); all green, or name exactly what cannot run here. Push.
2. #145: merge the updated feat/tenant-extra-hostnames and origin/main into add-tenant/zuiddrecht-prod, resolve, run the same checks, push. Do not change the tenant's scope or pins in this lane.
3. On #138, reply on each of the 8 review threads with the commit that answers it (f4: the documented limitation plus "per-host own cert as a follow-up PR", Ruben's decision). Do not resolve threads yourself (the reviewer does). Then re-request review from rjzondervan. Write the replies in Dutch, plain and short, matching the review's own style; no em-dashes.
4. Hand back in COORDINATOR-QUEUE.md: "nb-zuiddrecht-conflicts-1222 READY #138 <sha> #145 <sha>, checks <results>, review re-requested". Do NOT write MERGE PLEASE: humans merge Nextcloud-base.

## Hand-off change (coordinator, 22 Dec 10:3xZ): the pool cannot push Nextcloud-base
Pool routines have no push access to ConductionNL/Nextcloud-base. The repo is PUBLIC, so clone it read-only (`git clone https://github.com/ConductionNL/Nextcloud-base`) and do steps 1 and 2 as written (merge, resolve, verify) in that clone. Do NOT push it. Instead write to this state branch under `accounts/out/nb-zuiddrecht-conflicts-1222/`:
- `branches.bundle`: `git bundle create branches.bundle origin/main..feat/tenant-extra-hostnames origin/main..add-tenant/zuiddrecht-prod` (both branch heads as local branches named exactly like the PR branches);
- `HEADS.txt`: the two head SHAs and the SHA each was built on;
- `CHECKS.md`: the commands you ran and their results;
- `REPLIES.md`: the 8 Dutch thread replies, each under the thread's first line (the coordinator posts them and re-requests review).
Then write READY in COORDINATOR-QUEUE.md. The coordinator verifies the bundle and pushes it to the two PR branches from the laptop.
