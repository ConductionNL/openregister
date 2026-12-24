# Lane contract-flag-args-1221 (coordinator, 21 Dec 2026): openregister Kernel\Contracts without boolean flag arguments, in every app at once

Read accounts/WORKER.md first. Repos: ConductionNL/openregister plus every fleet app that calls the contracts you change (find them: search each app's lib/ for the interface names).

Why: phpmd BooleanArgumentFlag reports 51 findings in openregister, all on Kernel\Contracts signatures that other apps call. Ruben's rule (20 Dec 2026): cross-app APIs become clean contracts in every app at the same time; no exceptions list, no keeping the old API 'for later'.

## Do
1. List the 51 findings by interface and method (phpmd on openregister main, rule BooleanArgumentFlag).
2. Per method: replace the flag by intent-named methods (e.g. find($id, true) -> findIncludingDeleted($id) / find($id)) or by a small immutable options value object when there are several flags. Implementation classes follow.
3. Move every caller in openregister AND in every consuming app to the new methods in the same change set. Consumers resolve openregister contracts optionally where they already do; keep their fallback behaviour when openregister is absent or older.
4. Delete the flag variants in the same openregister PR once no caller is left.
5. Tests: the implementation's unit tests per new method; each consumer's touched tests with a test double.
6. Merge order: openregister first, then the apps. One feature/contract-flag-args-<date> branch per repo, PR to main, non-draft when green; 'merge after openregister#<n>' at the top of the app PR bodies; READY lines in that order.

Batches are fine (a few interfaces per run); record per interface what is done in accounts/app-state/openregister.md under '## contract-flag-args'. End heartbeat: `end contract-flag-args-1221 BooleanArgumentFlag: <before>-><after>`. Create accounts/done/contract-flag-args-1221 at zero.
