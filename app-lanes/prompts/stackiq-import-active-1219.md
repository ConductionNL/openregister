# Lane stackiq-import-active-1219: an imported environment with a running probe is active

Repository: ConductionNL/stackiq, base `main`. One small PR. Write `Refs #n`, never `Closes`.

Measured 19 Dec 2026 after importing the UptimeRobot list on the live instance (stackiq 0.3.0-beta.4): `EnvironmentProbeImport` creates every environment with `status: planned` (lib/Service/Environment/EnvironmentProbeImport.php around line 199), while `EnvironmentSummaryService` counts only `status === 'active'` (lines ~118, 150, 206). Result: 85 probed environments, 2 of them failing, and the summary (and every view built on it) said 0 environments, 0 failing until the coordinator set the 68 unpaused ones to active by hand.

## Change
- The importer creates an environment whose probe is NOT paused as `active`; a paused probe stays `planned`. An update by the importer does not change the status of an existing environment (a human may have set it).
- Spec delta on environment-uptime-probe (importer requirement) with a scenario for both cases.
- PHPUnit: new unpaused -> active, new paused -> planned, existing environment status untouched.

## Verify and release
Diff check, full PHPUnit once. Release with the next stackiq beta (bump PR, published GitHub release).

## Hand back
`READY stackiq#<pr> stackiq-import-active-1219 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
