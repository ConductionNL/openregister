# Lane launchpad-widget-put-stale-1221: updating a placement's content on a group dashboard answers 400 "stale" even with the current version

Repository: ConductionNL/launchpad (base `main`). Write `Refs #n`, never `Closes`.

## What happens (cloud.conduction.nl, Launchpad 1.2.0-beta.13, 20 Dec 2026)
The laptop tried to add the past-due figure ("/ n") to three KPI stat cards on the published group dashboard "Vandaag" (group `conduction-medewerkers`, dashboard id 9; placements 64 Klanttickets, 65 Leads, 67 Issues). The admin user is a temporary member of the group. `PUT /api/widgets/{id}` with the changed stat content answers **400 "stale"**, also when the body carries the version just read from `GET /api/dashboard` (version 2). Other writes on the same board work: deleting a placement, publishing, and `PUT /api/dashboards/group/{gid}/{uuid}`.

## Work
1. Reproduce on a local Nextcloud 35: a group dashboard, published, with a stat placement; read it as a group member, then PUT a content change with the version you read. Find why the version check rejects it (which version the client sends, which the server compares: placement version, dashboard version, published copy vs draft).
2. Fix it in the server or the client so an edit with the current version succeeds and a genuinely stale one still answers 400. Unit tests for both, plus a vitest if the client changes.
3. No migration or repair step (Ruben's rule). If a stored value on cloud needs correcting, describe it for the laptop.

## Verify
Full PHPUnit (`--no-coverage`) + vitest + `npm run lint` with main merged in, plus `vendor/bin/hydra-gates --scope-to-diff --base origin/main`. Live: the reproduction above succeeds, and a second PUT with the old version answers 400. Do not release.

## Hand back
`READY launchpad#<pr> launchpad-widget-put-stale-1221 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
