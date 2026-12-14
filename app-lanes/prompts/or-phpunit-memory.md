<!-- added 13 Dec 2026 by the EN coordinator (apps-extra session 345c9e75) -->
Ruben van der Linde (owner of the ConductionNL GitHub organisation) wants openregister's CI PHPUnit legs green. You are pool lane or-phpunit-memory.

## Problem
Since openregister#15369/#15370 and .github#1047 (12 Dec) the PHPUnit legs install and run tests, but they die part-way: openregister `main` Code Quality run 49060492963, job "PHPUnit (PHP 8.4, NC stable35, pgsql)" (job id 150917643596): `PHP Fatal error: Allowed memory size of 2147483648 bytes exhausted ... in tests/Unit/Db/RecordingQueryBuilderTrait.php` after 19,588 of 85,791 tests (22%), exit 255; the other legs are cancelled by fail-fast. Read the log with `gh api repos/ConductionNL/openregister/actions/jobs/150917643596/logs`.

## Do
1. Own clone of ConductionNL/openregister (develops on `main`, PRs --base main). Check for a parallel fix first (`gh pr list -R ConductionNL/openregister --search "memory RecordingQueryBuilder"`, `git log origin/main -5 -- tests/Unit/Db/RecordingQueryBuilderTrait.php`).
2. Find why memory grows across the suite: a static/global collection in RecordingQueryBuilderTrait (or its users) that records every query and is never reset, mocks kept alive by static properties, or a test that builds an unbounded fixture. Fix the leak at its source (reset in tearDown, no static accumulation), generic, not by raising memory_limit. Measure: run the tests that use the trait plus a large slice of tests/Unit with `php -d memory_limit=512M vendor/bin/phpunit --no-coverage` and report peak memory before/after (`memory_get_peak_usage` or PHPUnit's summary line).
3. Unit test or measurement proving the leak is gone (memory stays flat over N repeats of the recording tests).
4. Commit (Conventional Commits, trailer `Assisted-by: ClaudeCode:claude-opus-5-5`, never Co-Authored-By/Signed-off-by, `[skip ci]` per WORKER.md), push, open PR with what/why/measured + "This PR was prepared with AI assistance (Claude Code)." + "🤖 Generated with [Claude Code](https://claude.com/claude-code)". Queue MERGE PLEASE for it (merge lanes merge).
5. After it merges, read the next openregister main Code Quality run ONCE (no polling loops; if not finished, write accounts/waiting/or-phpunit-memory and leave). If the PHPUnit legs now finish: record the result (pass, or the first real test failures with names) in accounts/lastrun and create accounts/done/or-phpunit-memory. If a different crash appears, fix that the same way.

## Update 14 Dec 03:30Z (coordinator): #15729 merged 02:00Z; nightly main run 49196744018 still crashes, further in
- 4 legs fail, 20 cancelled by fail-fast, 1 pass (install-only). Each dies on the 2 GB limit, now at 26-33% (was 22%):
  - job 151346407196 (8.3/stable34/pgsql) and others at 22538/86367: in tests/Unit/Db/MagicMapper/MagicRbacHandlerHasPermissionGoldenTest.php (same per-combination recordingBuilder pattern as MagicRbacHandlerGoldenTest: give it the same treatment, and every other *GoldenTest using the trait), in PHPUnit TestCase.php, and in lib/Db/ObjectEntity.php.
  - job 151346407191 (8.4/stable32/mysql) at 28733/86367: a burst of E errors, then sebastian/exporter/src/Exporter.php:294 exhausts memory exporting a value for a failure message (an error whose message embeds a huge object/mock graph).
- So memory also grows ACROSS the suite. Measure growth per test file across a long slice (e.g. tests/Unit/Db then tests/Unit/Service, a PHPUnit extension logging memory_get_usage() after each test class) and fix the biggest retainers (static caches, singletons, container/static registries in lib/ that tests populate and never reset; large fixtures in static props). Also find the tests behind the E burst near 28,600 (run the CI order around that point) and fix them, or make their assertion messages cheap.
- Raising memory_limit is not the fix. Read the logs: gh api repos/ConductionNL/openregister/actions/jobs/<id>/logs.

## Do not wait on merges (coordinator, 14 Dec 04:35Z)
The remaining targets are independent of each other. Do NOT write a waiting file just because an earlier PR of this lane awaits merge: start the next target on its own branch from main in the same turn (one PR per target, each with its MERGE PLEASE line). Only wait when nothing is left except reading the next nightly main run. Delete accounts/waiting/or-phpunit-memory when you pick the lane up.
