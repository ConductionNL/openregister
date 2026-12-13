Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (13 Dec 2026). You are cloud lane LANE=departed-prs-d1.

Ruben decided (13 Dec): Barry (GitHub bbrands02) and Wilco (GitHub WilcoLouwerse) have left the organisation. All their open work must be either merged or closed. Remko (remko48) is still active: his work on locked branches is only moved to the correct branch.

1. In the FOREGROUND, clone the state branch: `git clone -q --depth 50 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st`.
2. Read ~/st/APP-LANE.md: since 12 Dec every fleet app develops on main, and development and beta are LOCKED.
3. Take lease leases/departed-prs.lease. If the queue already has a 'departed-prs-d1 DONE' line, end at once.

**Work list:** every open PR by bbrands02 or WilcoLouwerse in ConductionNL. Find them with `gh search prs --owner ConductionNL --author <login> --state open --limit 100`. Attach each repo with add_repo (access push).

**Per PR:**

A. **Legacy repos** (not a fleet app, not hydra, .github, nextcloud-vue, design-system or conduction-website; for example commonground-gateway, commonground-gateway-ui, woo-website-template, plugin-openwoo, skeleton-app, referentielijsten_publiccode, pwa-pip-nijmegen, agendaservice, productenendienstencatalogus, kiss-frontend-dit):
- Close the PR with the comment "Closing: the author has left the organisation and this PR has been open since <date>; it was not taken over. Reopen if still needed."
- If the repo is archived and the PR cannot be closed, note it.

B. **Release, promotion and sync PRs from the old branch model** (for example portaliq#1910 'sync beta back into development', hydra#694 'Release development -> main', conduction-website#118 'promote development to main'):
- For a fleet app or hydra: close it with a comment. The branch model changed on 12 Dec; main is the system of record.
- For conduction-website: check whether the repo still releases development -> main and whether development holds commits that are not on main.
  - If it does and the PR is CLEAN, do NOT merge it (merging deploys the website). Close it with a comment explaining why, and write a QUESTION line for Ruben: 'conduction-website: development has N commits not on main; promote?'.
  - Otherwise close it.

C. **Every other PR, in fleet apps, .github, hydra and nextcloud-vue:**
1. **Already on main?** Check whether the change is already there (`git log origin/main -S'<key line>'`, or compare the diff with main's files). If so, close it with "Superseded by <sha or PR> on main; the author has left the organisation."
2. **Still needed?** Read the PR, its review comments and the issue it refers to. If the problem no longer exists on main, close it with the reason.
3. **If needed:**
   - Retarget it to the integration branch: main for fleet apps; development for nextcloud-vue; main for .github and hydra.
   - Merge the base into the PR's head branch, in your own clone (never rebase or force-push). Resolve conflicts, keeping the PR's intent.
   - Verify: php -l, phpcs and phpstan on the changed files, the touched unit tests (or the touched vitest/jest files). For .github workflows, actionlint.
   - If green, squash-merge it with a commit title ending ' [skip ci]' and an extra body line 'Taken over and merged by the fleet coordinator; author left the organisation.'
   - If it cannot be made green within reasonable effort, or the change conflicts with how main now works, close it with a short technical reason.
   - Duplicates (for example openregister#11110 and #11109, openregister#11362 and #5968, integriq#3370 and #2719): merge the better one and close the other as duplicate.
4. **Never** merge a PR that would publish a release, change an App Store or stable branch, or bump a version.

**remko48 opencatalogi#3680** ('fix: clear the checks that fail on beta', targets locked beta): retarget it to main with the comment 'Retargeted to main: since 12 Dec 2026 opencatalogi develops on main and beta is locked (ADR-122).' Do NOT merge or close it: Remko is still active.

**Logging:** one queue line per PR: '- <UTC> departed-prs-d1 <repo>#<n> MERGED <sha> | CLOSED <reason> | RETARGETED [skip ci]'. When the work list is empty, add '- <UTC> departed-prs-d1 DONE <merged n, closed n> [skip ci]'. Push with the fetch/merge/push loop.

**Rules:**
- Trailer exactly 'Assisted-by: ClaudeCode:claude-opus-5-5'; never Co-Authored-By or Signed-off-by.
- Never force-push, rebase, git stash or git clean.
- Never write SIG or Sigrid.
- Never touch zaakafhandelapp or Softwarecatalogus, or openregister #9880 #10464 #10466 #10280 #10281 #11622.
- Never close an ISSUE (PRs only).
- Decide everything else yourself; never ask.
