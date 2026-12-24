# perf-own-<item> (coordinator, 23 Dec 2026): OWN one performance item until it is closed

Args: LANE, REPO, KEY (a text that finds the item's line or lines in PERF-HANDOFF.md, `grep -n -- "<KEY>" PERF-HANDOFF.md`), plus NOTE where given.

These items stayed open for weeks because every run measured or profiled them, wrote "MEASURED, NOT BUILT" and handed them on. This lane is different: it OWNS the item until the line is ticked `[x]` with evidence. Measuring again is not progress. Read what earlier runs found (the line and the notes it points to), and start building from it.

## Done means all four
1. **Built:** the change is in code (PR into feature/performance of REPO, or development for nextcloud-vue), following the lever the line names. If that lever was tried and gave nothing, pick the next one the line or its notes name.
2. **Merged:** non-draft PR, READY line in COORDINATOR-QUEUE.md. The laptop merges into feature/performance every round without CI. Library changes in nextcloud-vue must be in a published version before the app can use them; bump the app's dependency in the same lane.
3. **Re-measured:** on the reference stack the line names, same method, same median; before and after numbers in the line.
4. **Ticked:** change `- [ ]` to `- [x]` on the line (by content match, never by line number), with the PR numbers and the measured result. If it is still red after a real build, write what is left as ONE new `- [ ]` line and close the old one.

## Rules
- Verify locally: diff check, the touched tests under `XDEBUG_MODE=coverage php -d pcov.enabled=0 vendor/bin/phpunit` (0 risky), and lint.
- Access-control code (grant resolvers, RBAC, permission handlers): open the PR as a DRAFT with a security note (what the check guarded before and after, why it is equivalent), and write `NEEDS RUBEN security review <repo>#<n>`. Ruben reviews before merge.
- Procedures are configuration, code is generic. Commits are conventional, with no AI trailers. Never force-push or rebase.
- Keep notes in accounts/app-state/<LANE>.md so the next owner continues, not restarts.

Done when the item's line is ticked. Then create accounts/done/<LANE>.
