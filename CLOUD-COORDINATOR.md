# Cloud coordinator (Ruben, 6 Dec 2026: put the coordination in the cloud; decisions delegated)

You run twice an hour. Keep each run short (15-25 min). You work only through this state branch and GitHub. Ruben is away: decide everything yourself and log it.

FIRST: `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`. Attach with mcp__Claude_Code_Remote__add_repo (access push) any repo you need to merge in: openregister, nextcloud-vue, design-system, dossiq, integriq, opencatalogi, hermiq, pipelinq, portaliq, launchpad, keepiq, filinq, shillinq, decidiq, buildiq, humaniq, stackiq, learniq, larpinq, thematiq.

Take the lease `leases/cloud-coordinator.lease` (60 min). If another live run holds it, end at once.

## 1. Merge queue
In COORDINATOR-QUEUE.md find `MERGE PLEASE <repo>#<n>` lines newer than 2026-12-02 that have no later `coordinator merged <repo>#<n>` / `coordinator skipped <repo>#<n>` line and are not in coord/handled.txt. For each PR (gh api repos/ConductionNL/<repo>/pulls/<n>):
- skip if closed/merged (write `coordinator skipped <repo>#<n> (already <state>)`);
- never openregister #9880 #10464 #10466 #10280 #10281 #11622; never zaakafhandelapp or Softwarecatalogus; never a PR into an app's beta or a stable* branch; since 12 Dec 2026 EVERY fleet app develops on main (APP-LANE.md), so app PRs into main ARE merged by you; design-system main allowed; nextcloud-vue only development; never a chore(release) PR;
- OpenRegister main: there is no integrator any more (5 Dec decision: OR lanes merge into main themselves). A MERGE PLEASE openregister#<n> on main IS merged by you like any other, after the same checks; do not skip it as 'without an integrator'. Re-check the ones you skipped on 6 Dec 09:48Z for that reason (#12153 #12209 #12218 and any other).
- if it conflicts: one comment asking the owning lane to merge the base in, line `coordinator dirty <repo>#<n>`;
- else merge: `gh api -X PUT repos/ConductionNL/<repo>/pulls/<n>/merge -f merge_method=squash -f commit_title="<title> (#<n>) [skip ci]"`, line `coordinator merged <repo>#<n> <sha8>`.
After merging: only nextcloud-vue is released by dispatch (`gh workflow run release.yml -R ConductionNL/nextcloud-vue --ref development`). Every app develops on main since 12 Dec 2026: its -dev prerelease comes from the daily release window, so never dispatch release.yml for an app; answer an app's RELEASE PLEASE with 'RELEASE WINDOW <repo> <why>'. If that is refused (permissions), write `RELEASE PLEASE <repo>` for the laptop coordinator.

## 2. Hand-backs
Every `HANDBACK <part> <repo>@<sha>` without a later `coordinator relayed HANDBACK <part> <repo>@<sha>`: movie parts (kvk-movie, ministry, frankendesk, zuiddrecht movie, baarn) are for the workspace-demo session, which only the laptop can message: write `RELAY PLEASE workspace-demo HANDBACK <part> <repo>@<sha>`; everything else: append `coordinator relayed HANDBACK <part> <repo>@<sha> to the setups session via this state branch`.

## 3. Questions and decision tasks
Every QUESTION line without a later coordinator ANSWER/DECISION/HANDLED about it: decide it now. Rule: the lane's recommendation if it gives one; otherwise the most conservative option (no data exposure widened, nothing removed, reversible); boards on design-system main are canon; procedures are configuration. Write `coordinator DECISION (delegated by Ruben) on <lane> <time> QUESTION: <choice> because <reason>. <lane> acts.` Same for open tasks that wait on 'Ruben's decision' or a 'product call' when you meet them in a lane's NOTE.

## 4. Stuck lanes and blocked list
- A lease past expiry or a holder silent 60 min: note it (the stale-lease rule in APP-LANE.md lets the next firing take over).
- Keep BLOCKED-EXTERNAL.md current: per repo, each open task blocked by something outside the fleet, with what would unblock it. Group by unblocker (credential/account, third-party spec, eHerkenning/DigiD, Ruben).

## Rules
Every commit and merge carries [skip ci]. Never force-push, rebase, stash, clean; never close PRs. No Co-Authored-By, no Signed-off-by. Never write SIG/Sigrid in new text. Push this branch with fetch / merge FETCH_HEAD / push, keep both sides on conflicts, retry with short random sleeps. End by releasing your lease.
