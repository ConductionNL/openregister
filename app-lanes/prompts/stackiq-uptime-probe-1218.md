# Lane stackiq-uptime-probe-1218: Stackiq checks the environments itself (HTTP uptime probe)

Repository: ConductionNL/stackiq, base `main`. One PR (or two: spec, then build). Write `Refs #n`, never `Closes`.

Ruben, 18 Dec 2026: "lets also get the monitoring part of our setup up and running and actually monitoring our env that we currently monitor from UptimeRobot". Measured: Stackiq stores and evaluates health results (environment-health-and-backups: REQ-EHB-001 one current check per environment and service, REQ-EHB-002 stale after twice the interval, REQ-EHB-003 availability per day, REQ-EHB-004 outage as incident event) but nothing produces results for hosted environments: results only arrive pushed (`POST /api/environments/report`, self-hosted token). Nothing calls the URLs. UptimeRobot watches about 100 URLs (mostly `https://<tenant>[.accept].commonground.nu/status.php`, plus WOO sites, opencatalogi and conduction.nl), every 60 s, HTTP.

## Change (OpenSpec change first, then build)
- An environment gets an optional probe: `probe: { url, interval (s, default 60, min 30), expect: { status: 200, keyword?: string, json?: { path, equals } } }`. For a Nextcloud `status.php` the default expectation is `installed:true, maintenance:false`.
- A background job runs due probes (respecting interval, a small concurrency cap and a per-request timeout of 10 s, user agent `Stackiq-Probe/<version>`), writes the `workplace` check of that environment through the existing store (state ok/down, short text, latency, time), and lets the existing incident and availability logic do the rest (outage start on the first failure after an ok, recovery event on the first ok). Two consecutive failures before 'down' (UptimeRobot's 'seems down' equivalent).
- Admin: an import endpoint/command that takes a list of `{name, url, interval, paused}` and creates or updates environments with probes by url (idempotent), so the coordinator can import the UptimeRobot list. Paused monitors import as paused probes.
- "Omgevingen met storing" (board conduction/LpToday) and the environment pages show the probe state; a paused probe is neither up nor down.
- Tests: PHPUnit for scheduling, the expectation evaluation (status, keyword, status.php json), the two-failure rule, incident start/recovery, the importer (idempotent); vitest for the UI bits.

## Verify and release
Diff check, full suites once, a live NC35 run with two probes (one pointing at a 200, one at a 500) showing ok and down and an incident. Release a beta per the release process (bump PR, then a published GitHub release; `release.yml` must listen for `release: published`).

## Hand back
`READY stackiq#<pr> stackiq-uptime-probe-1218 <one line, the import command/endpoint>` and the released version in COORDINATOR-QUEUE.md. The coordinator imports the monitor list on cloud (it holds the UptimeRobot export) and proves it. Kill processes by PID only.
