Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this lane (14 Dec 2026) for the environments programme. Decide everything yourself, never ask; record decisions in your final message.
RULES (all binding):
- Git identity in every clone, before any commit: git config user.name "Ruben van der Linde"; git config user.email "ruben@conduction.nl". Never change it. NO Co-Authored-By and NO Signed-off-by trailers; add the trailer "Assisted-by: ClaudeCode:claude-opus-5-5". Conventional commits.
- Continue the named branch from GitHub (it holds a previous lane's pushed work: read `git log origin/main..HEAD` and the diff first, then finish the task). Fetch with explicit refspecs: git fetch origin +refs/heads/main:refs/remotes/origin/main +refs/heads/<branch>:refs/remotes/origin/<branch>. Never rebase, never force-push; pick up main with git merge origin/main; afterwards `git diff --name-only origin/main` must list only files your change owns (restore anything else from origin/main).
- SAVE OFTEN: commit and push after every step (a limit or crash can end you any moment).
- Procedures (Woo, bezwaar, ...) are configuration; code is generic and named by what it does. Use Nextcloud security primitives (ICrypto, ICredentialsManager, IThrottler), never a parallel mechanism.
- commonground.nu surfaces never name an operator or hosting partner (no Centric); the mark is "powered by Conduction".
- Never touch other repositories, DNS, any cluster, cloud.conduction.nl or shared instances.
- Copy: Dutch and English, Conduction voice: no em-dashes, no Title Case, short sentences, address the reader as "je".
- Design canon: ConductionNL/design-system boards (sources screens-src/<set>/<Board>.dc.html in the public repo; renders https://identity.conduction.nl/screens/boards/<set>-<Board>.html?ds=<set>). Specs are merged on each repo's main under openspec/changes/.
- Verification: touched tests + lint while building; once at the end the repo's full check if the toolchain is available (`COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, read `Failures:`; `npm run lint`; touched vitest). Inherited failures in files you did not touch: report, do not fix. If a tool is missing in this environment, say so; do not fake results.
- openspec: validate with `npx --yes @fission-ai/openspec@latest validate --changes --strict`.
- Hand back: push the branch, then open a PR to main with the REST API if you can: gh api repos/ConductionNL/<repo>/pulls -f title=... -f head=<branch> -f base=main -f body=... (body: what changed, what you verified with results, what you could not verify, decisions; end with a line disclosing AI assistance). Do NOT merge. If PR creation fails, just make sure everything is pushed; the coordinator opens it. End your run with a final message: branch head SHA, PR URL or "not created", checks and results, decisions.
TASK (coordinator, 15 Dec 11:45 CET): the laptop admin-merged about 40 hand-backs this morning (squash). These 12 PRs now conflict with main, mostly because their stack parent was squash-merged and parallel lanes touched the same files. For EACH one, in this order: check out its branch, `git merge origin/main` (never rebase, never force-push), resolve, keeping main's changes AND the PR's own change (a stack parent's commits are already on main in squashed form: take main's text for them and keep only this PR's own delta on top), run the touched tests + lint, push, and verify that `git diff origin/main --stat` shows only this PR's own change. Then write a MERGE PLEASE line (repo#n, new head SHA, tests run with results) to COORDINATOR-QUEUE.md. Do NOT merge yourself.
1. portaliq#4605 and #4607: DONE (merged by the laptop 12:20 CET), skip.
2. portaliq#4606: DONE (merged). Then #4609 (reply time), then #4610 (satisfaction)
3. pipelinq#5263 (first response projection), then #5264 (satisfaction)
4. pipelinq#5265 (followers), pipelinq#5266 (relations)
5. portaliq#4613 (relations, after pipelinq#5266)
6. launchpad#4400 (Omgevingen KPI, stacked on #4399, which is merged): ConductionBoardsTest must stay green (seed = template minus the listed keys)
7. keepiq#2256: DONE (resolved by its own lane, merged 15 Dec 11:50 CET), skip.
If a PR turns out to be fully contained in main already, close it with a comment naming the commit on main that carries it.
