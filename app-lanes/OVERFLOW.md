# Overflow: what a lane does after its own log says DONE

Ruben, 5 Dec 2026 09:15Z: a lane that finished its own scope keeps working instead of idling. Every hourly run of a DONE lane:

1. Write `- <UTC> OVERFLOW run start` in your own log (below DONE; DONE stays).
2. Archive first (6 Dec): any open change in any fleet repo whose tasks are ALL ticked gets archived before anything else (openspec archive, delta specs synced, one docs-only PR, merged).
2b. Issue batches (Ruben, 8 Dec): take the first unleased batch of `issues/LAUNCHPAD-FIXES.md` (batch 5 belongs to widget-kit-1/2), then `issues/NCVUE-FIXES.md` (PK batches belong to widget-kit-1/2 and PG), then `issues/DOSSIQ-FIXES.md`, then `issues/OPENREGISTER-FIXES.md` and `issues/INTEGRIQ-FIXES.md`, before any openspec change. dossiq lanes (dossiq-a3, dossiq-p1) start with DOSSIQ-FIXES.md batch 1; openregister lanes (or-a3, or-p1) with OPENREGISTER-FIXES.md batch 1 (RBAC fail-open); integriq lanes (integriq-a3, integriq-p1) with INTEGRIQ-FIXES.md batch 1 (auth and session).
3. Otherwise pick ONE open openspec change nobody holds, in this order:
   1. dossiq (`openspec/changes/` on development) not leased and not listed in a dossiq-N.txt whose lane has a START line for it;
   2. openregister (main): take from the END of `app-lanes/or-12.txt`, then or-11, ... (the OR lanes work from the top);
   3. integriq, then pipelinq, launchpad, portaliq;
   4. any other fleet app's open change (not zaakafhandelapp, not Softwarecatalogus).
   Skip changes whose only open tasks are listed in `BLOCKED-EXTERNAL.md` (external dependencies may stay open, Ruben 6 Dec); also check humaniq, stackiq, buildiq, planninq and versioniq, which have no lane of their own.
3. Lease it per HELPER-LANE.md (`leases/overflow-<repo>-<change>.lease`, push the lease before you start). Skip any change with a live lease.
4. Run the four phases (BUILD, BOARD COMPARISON, TESTING, ARCHIVE) for that change on one stack, exactly as APP-LANE.md says, with the same save-as-you-go branches (`app-lane/<your lane>/<change>`) and START lines in your own log, tagged `OVERFLOW <repo>/<change>`.
5. When it is archived, release the lease and take the next one in the same run while time allows.

Merging: Ruben authorised (5 Dec 09:15Z) every app lane to merge its own locally verified PRs into the integration branch of any fleet repo it works in (development; OpenRegister main), every commit and merge with [skip ci]. Attach the repo with mcp__Claude_Code_Remote__add_repo (access push) when it is not attached yet.
