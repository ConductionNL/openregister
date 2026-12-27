# Lane or-main-green-combine-1222: make openregister main green in ONE PR (Ruben, 22 Dec 2026: "fix main")

Read accounts/WORKER.md first. Repository ConductionNL/openregister, base `main` (7ee74755231 at 17:33Z 22 Dec, moves). Branch `feature/fix-main-green-openregister-combined-1222`. Own clone; kill processes by PID only. Commits: Conventional Commits, no trailers of any kind.

## Why this lane exists
Main's PHPUnit is red, and three open fix PRs each fix only a slice, so each stays red on the slices the others fix and none can merge:
- #16658 `feature/fix-main-green-openregister-goldens-20261222-ag6`: Flow goldens, droppedProperties transient (EntityFieldTypesTest ObjectEntity, EntitySnapshotGoldenTest Flow, FlowShareableConfigTypeGoldenTest).
- #16743 `feature/fix-main-green-openregister-bulk-upsert-golden-20261222-cb8`: MagicBulkHandlerBulkUpsertGoldenTest x2.
- #16615 `feature/fix-main-green-openregister-flowtransfer-component`: Modularity / ComponentDefinitionTest (component map + unit bounds).
Also red on every PR (seen on #16687, #16749, unrelated lockfile-only change): FlowsDocumentationTest::testEveryRegisteredNodeIsDocumented, plus ratchet and phpcs on the three PRs above. `quality / Security (composer)` failed on a Packagist advisory API timeout (curl error 28): a flake, rerun, do not "fix".

## Work
1. Branch from origin/main. Merge the three PR branches in (merge commits, no rebase). Resolve conflicts; regenerate goldens and the component YAML with the repo's own generators, never by hand-editing expected values to match.
2. Run the full unit suite locally (`--no-coverage`, or read the `Failures:` count: a green suite exits 1 without a coverage driver). Fix every remaining failure on main, including FlowsDocumentationTest and anything newer that landed since. A golden re-record must be explained in the commit body (what behaviour changed and which merged PR changed it).
3. Ratchet and phpcs: run `tools/sig` ratchet `--check` and phpcs on the tree; fix regressions that main carries (component rows, unit bounds) rather than raising thresholds. If a ratchet regression needs a refactor larger than this lane, write it as one QUESTION line and leave the ratchet red; do not bump the baseline without that line.
4. Once: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`.
5. Open one PR to main, non-draft, no `[skip ci]`, `MERGE PLEASE`, title `fix: main green (combines #16658, #16743, #16615)`. Comment on each of the three PRs pointing at yours; close them once yours is open (they are superseded). Never merge yourself.

## Added 22 Dec 19:25Z
- phpcs on main is also red outside #16764's files (reported by lane or-schema-sources-l1): `lib/Service/Object/DeleteObject.php:826` (line length) and `lib/Db/MagicMapper/MagicPlainIndexes.php:118,126` (inline if). Fix them in #16764; the `composer check:strict` phpcs leg fails for every PR until they are gone.
- The full unit suite did not finish in 40 minutes single-process: shard it (e.g. by `--testsuite` or directory, in parallel processes) rather than waiting on one run.
- In the cloud sandbox composer runs as root: set `COMPOSER_ALLOW_SUPERUSER=1` or check:strict aborts at once.

## Hand back
Append `<UTC> or-main-green-combine-1222 (pool <worker>) READY openregister#<pr> <sha> (unit failures before -> after; ratchet/phpcs status; anything left)` to accounts/COORDINATOR-QUEUE.md. Note that #16687, #16749 and #16753 are waiting on a green main. Then say finished.
