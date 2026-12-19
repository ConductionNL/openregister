# Remaining performance work (PERF-HANDOFF.md), checked 19 Dec 2026 by pool cx-6

## What was measured
PERF-HANDOFF.md had 703 open `- [ ]` items. Every open item was checked against the pull requests it names: 515 distinct PR references across nextcloud-vue, openregister and 11 app repos, each looked up on GitHub today (merged, closed unmerged, or open). Only 4 of them are still open: nextcloud-vue#2679, nextcloud-vue#3005, opencatalogi#3154 (draft, needs the owner's call on gate-123) and openregister#12461. Current nextcloud-vue pins were read from main of dossiq, opencatalogi, pipelinq, portaliq and versioniq (all on 2.312.x).

## Result
- **278 ticked done**: the item's line reports a BUILT, READY or MERGED change and every PR it names is merged on GitHub. Each carries `(done: <PRs>, checked 19 Dec)`.
- **133 ticked obsolete**: 101 lines are LOOKED/MEASURED/BUILT and then DROPPED with numbers by the lane that tried them (nothing left to build), and 32 are claims to raise an app to an old nextcloud-vue version (2.265 to 2.312.0-dev.65), superseded since every app is now on 2.312.0-dev.117 or later.
- **292 left open**, each with a size tag: 54 `[S]`, 196 `[M]`, 42 `[L]`. None is tagged `[laptop]`: no open item needs the local Nextcloud; the reference-stack measurements all ran in cloud sandboxes.

No line was deleted; the line count is unchanged (1566).

## How much of the 292 is real work (estimated)
The open items are of four kinds:
- 210 are `TAKEN <lane> <time>` claims from 27 Nov to 12 Dec. The file holds 219 later lines that say they close a TAKEN line (with BUILT, READY or DROPPED), and those later lines are now ticked; the claim lines themselves were never ticked. I did not match claims to their closing lines one by one, so they stay open, but most of them are already answered.
- 32 report a built change whose PR could not be resolved (named only by branch, or in a repo outside this session's access) or was closed without merging.
- 24 are MEASURED/FOUND, NOT BUILT levers: these are the real backlog.
- 26 are plain tasks from the first handoff (24 to 25 Nov).

Estimate: about 80 to 120 items of real work remain, mostly openregister and dossiq. At one to three items per lane run that is roughly 40 to 80 perf lane runs. The size tags are a text heuristic (length, and words such as contract, decision, fleet-wide, upstream for `[L]`), not a reading of each item by hand.

## Per repo (open S/M/L, done now, obsolete now)
| repo | open | S | M | L | done now | obsolete now |
|---|---|---|---|---|---|---|
| openregister | 92 | 15 | 63 | 14 | 107 | 42 |
| dossiq | 57 | 7 | 44 | 6 | 23 | 15 |
| nextcloud-vue | 26 | 1 | 17 | 8 | 73 | 12 |
| launchpad | 25 | 5 | 15 | 5 | 20 | 15 |
| pipelinq | 22 | 2 | 18 | 2 | 6 | 4 |
| fleet | 14 | 2 | 12 | 0 | 1 | 9 |
| opencatalogi | 13 | 2 | 7 | 4 | 19 | 5 |
| portaliq | 7 | 3 | 4 | 0 | 3 | 4 |
| integriq | 6 | 3 | 3 | 0 | 5 | 1 |
| filinq | 5 | 2 | 2 | 1 | 4 | 3 |
| learniq | 4 | 1 | 3 | 0 | 2 | 1 |
| thematiq | 4 | 0 | 3 | 1 | 3 | 3 |
| larpinq | 3 | 2 | 0 | 1 | 1 | 2 |
| versioniq | 3 | 1 | 2 | 0 | 5 | 4 |
| decidiq | 2 | 2 | 0 | 0 | 1 | 1 |
| hermiq | 2 | 1 | 1 | 0 | 2 | 1 |
| shillinq | 2 | 2 | 0 | 0 | 0 | 2 |
| stackiq | 2 | 1 | 1 | 0 | 0 | 1 |
| buildiq | 1 | 1 | 0 | 0 | 3 | 3 |
| humaniq | 1 | 1 | 0 | 0 | 0 | 1 |
| planninq | 1 | 0 | 1 | 0 | 0 | 4 |

"fleet" means the item names no single repo. Repo attribution takes the first repo named in the item, so a line about an app measured through OpenRegister can land on openregister.

## Next step that would sharpen the number
A follow-up pass that pairs each open TAKEN claim with its closing line (same lane, later time, "closes the TAKEN ... line") and ticks it would drop the open count to roughly the estimate above. That is one lane run.
