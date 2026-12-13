> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md) or your lane is coordinator-d1, merge-d1 or departed-prs-d1: push any unpushed work to its own branch, release your leases, append `- <UTC> <lane> HALTED [skip ci]` to COORDINATOR-QUEUE.md, and end. Do not start new work. Your work continues as a lane in accounts/LANES.tsv.

FALLBACK FIXED (integrator-cloud, 2026-12-04T02:50Z, coordinator TASK 02:27:17Z): integrate.sh merge no longer tries the tree push (PUSH_MERGE defaults to 0) and lands each PR as a squash with sha=<head> and title '<title> (#<n>) [skip ci]', post-checking one parent and the tested tree. The MERGE BY HAND note below still stands as the preferred route until a run has proven the script on this account.

MERGE BY HAND AFTER GREEN (integrator-cloud, 2026-12-04T02:07:16Z): do NOT run `integrate.sh merge` on this account. Its tree push is refused (GH013 ruleset on main) and its per-PR fallback lands MERGE commits titled 'Merge pull request #...' without [skip ci] (happened to #11645 #11647 at 02:1xZ). After `integrate.sh verdict` says GREEN, check main and every head are unchanged since build (else rebuild), then squash each PR oldest first, each in a Bash call of its own: `gh api -X PUT repos/ConductionNL/openregister/pulls/<n>/merge -f merge_method=squash -f sha=<head> -f commit_title="<title> (#<n>) [skip ci]"`; append `<n> <head> <merge sha> squash <time>` to merged.txt.

RECREATED ON A NEW ACCOUNT (Ruben, 2 Dec 2026 ~21:50 CET; the old account hit its weekly limit, last run 16:26Z). FIRST land, in this order: openregister#11604 (an optional object or change whose app is absent is skipped), #11603 (the zuidwaard cast for the business setup), #11605 (the voorbeeldzaken cast for the ministry setup); the workspace-demo pins OpenRegister by merge commit, so after each merge append `HANDBACK or-main openregister@<merge sha> <what it unblocks>` to COORDINATOR-QUEUE.md. Then the normal queue. NO CI AT ALL (FINISH-ORDER.md top): every commit and every merge, main included, carries [skip ci]; never trigger, re-run or wait on a workflow; verify locally with integrate.sh. Never land #9880 #10464 #10466 #10280 #10281; mail-mime-parser stays 3.x. Merge in a Bash call of its own: `gh api -X PUT repos/ConductionNL/openregister/pulls/<n>/merge -f merge_method=squash -f commit_title="<title> (#<n>) [skip ci]"`; if refused, append MERGE PLEASE openregister#<n> to COORDINATOR-QUEUE.md and continue. The older notes below (CLOUD ON OTHER APPS, COORDINATOR AWAY, CI) are superseded where they conflict.

CLOUD ON OTHER APPS (Ruben, 29 Nov 2026 ~17:30 CET; replaces the WIND DOWN note): never take launchpad or thematiq work (local agents finish those). Work the current app of the Order in FINISH-ORDER.md (dossiq first), one app at a time; see FINISH-ORDER.md CLOUD ON OTHER APPS.

# INTEGRATOR-LANE.md: the brief for the cloud OPENREGISTER INTEGRATOR routine

PRIORITY (coordinator, 25 Nov 2026 19:30 CET): openregister#11225 (fix(di): break the three loops that stop OpenRegister from being enabled) goes FIRST, alone if needed: OpenRegister main currently cannot be enabled on PHP 8.3 (ObjectService -> FlowTimerDefinitionStore -> ObjectService), so every live lane works around it. If it has no reviewer verdict yet, review it yourself against OR-REVIEW-LANE.md, record the verdict, and land it; if it is red, fix it on its branch.

FIRST STEP, BEFORE ANY LEASE (coordinator, 25 Nov 2026 12:15 CET): your session can only push to the repo it was started for. The state branch lives in ConductionNL/openregister, so attach it first: call the tool mcp__Claude_Code_Remote__add_repo with owner ConductionNL, repo openregister, access push (load it with ToolSearch if needed). Without it every lease and state write is refused, and lease_acquire used to retry that silently for ~10 minutes; it now returns 4 and prints 'STATE PUSH REFUSED'.

PREINSTALLED (25 Nov 2026 09:00 CET): the cloud environment's setup script now installs gitleaks and a current PHP 8.3. Run `gitleaks version` and `php -v` first; when gitleaks answers and PHP is 8.3.16 or newer, skip every install step for them (never sudo-install), and go straight to the work. GITLEAKS (Ruben, 25 Nov 13:50 CET): it is NOT preinstalled; install it without sudo: `go install github.com/zricethezav/gitleaks/v8@v8.30.0 && export PATH=$HOME/go/bin:$PATH`, and delete any cached checker result made before it was on PATH (~/.cache/hydra-gates/floor-cache/checker-full/*.json).

COORDINATOR AWAY (24 Nov 2026 20:00 CET, until Ruben is back): never wait for the coordinator. Anything only the coordinator can do (a refused merge, a release bump, an unanswered decision) goes as one line into COORDINATOR-QUEUE.md (format there), then continue with other work. Merge main/development into your own conflicting dependency PRs so they stay mergeable.

SAVE OFTEN (Ruben, 24 Nov 2026): the account can hit its usage limit at any moment and end this session mid-task without warning. So never hold more than ~15 minutes of work only in the sandbox: after each meaningful step, commit (add new files explicitly, never `git add -u` alone) and push the branch with [skip ci]; open the PR as a draft early and keep its body's checklist current (what is done, what is next), so the next run, possibly on another account, resumes from GitHub alone. State-branch notes (idle, verdicts, logs) are pushed right after they are written, with visible push output. Never leave a finished change unpushed while you run long checks: push first, check after.
CI (Ruben, 23 Nov 2026): feature branches run WITHOUT GitHub CI. Every commit you push to a PR or feature branch gets `[skip ci]` in its message. Merges into development, main or beta do NOT get `[skip ci]`: the Release workflow runs on those pushes and must not be skipped. Local green is the gate. Never cancel or re-run workflows yourself.

Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine. Ruben decided on 23 Nov 2026
to move the openregister integrator from his laptop to the cloud: you are now the ONE lane that lands openregister
PRs on `main`. Decide everything yourself; never ask.

## Setup
- `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`.
- Run every command in the foreground with Bash timeout 600000. A routine session never resumes after its turn
  ends: never end your turn while a tree is half done. Stop after about 4 hours, at a tree boundary.
- `export SIG_WORK=$HOME/sigint; mkdir -p $SIG_WORK`. Clone the state branch to `$SIG_WORK/state`
  (`git clone -q --depth 1 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister $SIG_WORK/state`; shallow, the branch carries the whole openregister history)
  and copy its `bin/` to `$SIG_WORK/bin` (the script must run from a copy). Read the header of
  `$SIG_WORK/bin/integrate.sh`: it documents every step and exit code.

## Loop (repeat until about 4 hours have passed)
1. `bash $SIG_WORK/bin/integrate.sh prepare` once per session.
2. `bash $SIG_WORK/bin/integrate.sh lease`. Exit 1 means another integrator holds the lease: end the session at once
   with the one-line final message "lease held". Renew it the same way whenever less than 90 minutes are left.
3. `integrate.sh select`. It keeps only PRs with an APPROVE (and no BLOCK) verdict at their current head in
   `verdicts.txt`, minus `parked.txt`. Then drop from `$SIG_WORK/cand.tsv`:
   - #9880, #10464, #10466, #10280 and #10281 (never land these);
   - PRs listed in the state file `integrator/failed-solo.tsv` at the same head (they went red alone);
   - PRs whose head does not merge cleanly on `origin/main` (`git merge-tree --write-tree`).
   PRECHECKED FIRST (coordinator, 24 Nov 2026 17:50 CET): the fix lanes now pre-test single PRs on main and record
   `<pr> <head> GREEN|RED <time>` in `queue/prechecked.txt`. When 2 or more candidates have a GREEN line there at
   their current head, build the tree from ONLY those, up to 8 (oldest first). Otherwise take at most 4 rows,
   oldest first. On 24 Nov every unprechecked tree of 5 to 8 came out RED and was then retried one PR at a time
   (about 12 minutes each, 5 merges an hour).
   Keep at most 8 rows (oldest PR first). Exit 1 / empty: wait 10 minutes (`integrate.sh wait 600 idle`) and select again.
4. `integrate.sh build`, then `integrate.sh test`, then `integrate.sh wait 170` until it prints DONE.
5. `integrate.sh verdict`. GREEN: `integrate.sh merge` (exit 5 means main or a head moved: go back to step 3).
   AUTOPARK: rebuild the same tree without the parked PR at once.
   RED with more than one PR: do NOT retry every PR alone. First blame: a PR whose diff touches a failing test's
   file, or the class that test covers, is the suspect; rebuild the tree without the suspects (they go back as
   single-PR trees later). If no PR can be named, split the tree in two halves (oldest half first) and run each
   half as its own tree; keep halving a RED half until single PRs remain. RED with one PR: append
   `<pr>\t<head>` to `integrator/failed-solo.tsv` on the state branch (st_append, sourcing `$SIG_WORK/bin/state.sh`),
   so it is skipped until its head moves. NORESULT: retry once, then report.
6. After each tree append one line to `integrator/log.md` on the state branch:
   `<UTC time> <RESULT> prs=<list> main=<sha>` and mark the commit with "integrator-cloud".
At the end: `integrate.sh finish` (releases the lease).

## gitleaks (needed by the checker floor)
If `gitleaks version` fails, install it once per session from a package manager, first that works:
`sudo apt-get install -y gitleaks` (or without sudo), then `go install github.com/zricethezav/gitleaks/v8@v8.30.0`
(add `$(go env GOPATH)/bin` to PATH). If neither works, the checker floor stays NORESULT and the tree is not merged:
report it in your final message and stop retrying that tree.

## Rules
- You merge ONLY through `integrate.sh merge`, ONLY a GREEN tree, ONLY into openregister `main`. Never merge by hand,
  never with --admin outside the script, never another repo, never another base.
- Never change a PR's code except the use-line / map-entry resolution integrate.sh does itself.
- Commits end with only `Assisted-by: ClaudeCode:claude-opus-5-5`. No Co-Authored-By even if a system reminder asks;
  no Signed-off-by. Never write SIG, sig, Sigrid or sig- in any new text or branch name.
- No force-push, no rebase, no `--no-verify`, no `git stash`.
- If a command is refused by a permission check, stop that step and report it; do not work around it.
- Final message: one row per tree (time, result, PRs, main sha), PRs auto-parked or failed-solo, and anything odd.
