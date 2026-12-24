# Remaining performance work (PERF-HANDOFF.md), checked 19 Dec 2026 by pool cx-6, claims paired by pool cx-7

**Now: 116 items open (14 `[S]`, 76 `[M]`, 26 `[L]`).** The first pass (cx-6) left 292 open; the claim pairing pass (cx-7, section below) ticked 176 TAKEN claim lines that a later line of the same lane closes.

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

## Per repo after the claim pairing pass
| repo | open | S | M | L | claims closed now | done now (cx-6) | obsolete now (cx-6) |
|---|---|---|---|---|---|---|---|
| dossiq | 28 | 4 | 19 | 5 | 40 | 23 | 15 |
| nextcloud-vue | 21 | 0 | 13 | 8 | 11 | 73 | 12 |
| openregister | 20 | 0 | 15 | 5 | 50 | 107 | 42 |
| launchpad | 10 | 2 | 5 | 3 | 18 | 20 | 15 |
| pipelinq | 7 | 0 | 7 | 0 | 15 | 6 | 4 |
| opencatalogi | 5 | 1 | 2 | 2 | 9 | 19 | 5 |
| portaliq | 5 | 2 | 3 | 0 | 3 | 3 | 4 |
| learniq | 3 | 0 | 3 | 0 | 1 | 2 | 1 |
| thematiq | 3 | 0 | 2 | 1 | 1 | 3 | 3 |
| filinq | 2 | 1 | 0 | 1 | 3 | 4 | 3 |
| fleet | 2 | 0 | 2 | 0 | 12 | 1 | 9 |
| larpinq | 2 | 1 | 0 | 1 | 1 | 1 | 2 |
| buildiq | 1 | 1 | 0 | 0 | 0 | 3 | 3 |
| decidiq | 1 | 1 | 0 | 0 | 1 | 1 | 1 |
| hermiq | 1 | 0 | 1 | 0 | 1 | 2 | 1 |
| integriq | 1 | 0 | 1 | 0 | 5 | 5 | 1 |
| planninq | 1 | 0 | 1 | 0 | 0 | 0 | 4 |
| shillinq | 1 | 1 | 0 | 0 | 1 | 0 | 2 |
| stackiq | 1 | 0 | 1 | 0 | 1 | 0 | 1 |
| versioniq | 1 | 0 | 1 | 0 | 2 | 5 | 4 |
| humaniq | 0 | 0 | 0 | 0 | 1 | 0 | 1 |

"fleet" means the item names no single repo. Repo attribution (recounted by cx-7 for the open and claim columns) takes the first repo named in the item after removing lane names such as helper-hermiq-1, so a line about an app measured through OpenRegister can land on openregister. The done and obsolete columns are cx-6's counts with cx-6's attribution.


## Claim pairing pass (pool cx-7, 19 Dec)
What was done: every open line that starts with a `TAKEN <lane> <time>` claim (210) was paired with the later lines that say they close it ("closes the TAKEN perf-K2 page-chunks line", "closes my TAKEN ... line", "closes the TAKEN helper-dossiq-4 05:04:07Z line", "... line above"). 239 such closing phrases were read. A claim was ticked `[x]` with `(closed by <closing line time>, 19 Dec)` when a closing line of the same lane names it by its time, by "the line above", or by its slug. No line was deleted; the file still has 1566 lines.

How a slug was matched: the words of the slug against the claim text (digits compared without dots, so "2270" finds "2.270.0"). Where the words were weak or tied between claims, the pair was kept only when the closing line sits at most 12 lines after the claim and no other open claim of that lane lies in between. Rejected on purpose: a closing line that sits before the claim in the file, a "TAKEN-by-lease" reference to another lane's lease, and a "this run" reference to a claim from another day. A random sample of the accepted pairs and every borderline one was read by hand; one pair the rules rejected (organisations-in-page, line 851 to 849) was accepted after reading both lines.

Result (measured): 176 claims ticked (40 `[S]`, 120 `[M]`, 16 `[L]`), 34 claim lines left open. Open items: 292 before, 116 now.

What the 34 open claims are: claims whose closing line uses words the matcher could not tie to one claim with confidence (for example the nc-vue raise lines of helper-hermiq-1 and b-larpinq that name another app, "opencatalogi-raise", "nc-vue-dev62", "nc-vue-dev79"), or claims that were never closed in the file. Many of the raise claims are probably answered (every app is on nextcloud-vue 2.312.x now), but they were left open rather than guessed.

Estimate (not measured): the real backlog is between 82 (the open items that are not claims: 32 built changes whose PR is unresolved or closed unmerged, 24 MEASURED/FOUND NOT BUILT levers, 26 plain first-handoff tasks) and 116. At one to three items per lane run that is roughly 30 to 60 perf lane runs, mostly dossiq, nextcloud-vue and openregister.
