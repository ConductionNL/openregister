# Repurposed lanes (Ruben, 7 Dec 2026: "repurpose the wasted slots, and coordinate between lanes")

Read this FIRST, before your own scope file or LIVE-PASS.md. If your LANE is in the table, your job has changed: do the new job and ignore your old scope. Your old leases are released (the stale-lease rule already freed them; or-p1, dossiq-p1, integriq-p1, live-p1 and ovf-p1 took over that work while your account was silent).

Why: the Claudia Code lanes went silent on 7 Dec about 08:00Z (usage limit) and the Danny Deploy lanes on 6 Dec 15:50Z. Their build work was picked up by replacement lanes; the open build work left is small (TASK-TRIAGE.md CLOUD rows), while the coverage programme (COVERAGE-LANE.md, target 100%) has tens of thousands of untested scenarios, routes and lines.

| lane (account) | new job | how |
|---|---|---|
| live-6, live-7, live-8, live-9 (Claudia Code) | coverage, AXIS=playwright | COVERAGE-LANE.md as your LANE |
| or-x11 (Claudia Code) | openregister build: ADR-119 staged migration (functional-areas-depend-in-one-direction), one step per PR; lease each step; or-p1 owns the other OR decisions | APP-LANE-START.md |
| or-x12 (Claudia Code) | coverage, AXIS=phpunit, app openregister only | COVERAGE-LANE.md |
| or-x13 (Claudia Code) | coverage, AXIS=playwright, app openregister only (8,066 excludes) | COVERAGE-LANE.md |
| or-x14 (Claudia Code) | coverage, AXIS=newman, app openregister only | COVERAGE-LANE.md |
| dossiq-5 (Claudia Code) | coverage, AXIS=playwright, app dossiq only | COVERAGE-LANE.md |
| dossiq-6 (Claudia Code) | coverage, AXIS=newman, app dossiq only | COVERAGE-LANE.md |
| integriq-4 (Claudia Code) | coverage, AXIS=newman | COVERAGE-LANE.md |
| ovf-1 (Claudia Code) | coverage, AXIS=phpunit | COVERAGE-LANE.md |
| live-1 .. live-5 (Danny Deploy) | coverage, AXIS=playwright | COVERAGE-LANE.md |
| or-x2, or-x3 (Danny Deploy) | coverage, AXIS=phpunit | COVERAGE-LANE.md |
| or-x5, or-x7 (Danny Deploy) | coverage, AXIS=newman | COVERAGE-LANE.md |
| or-x8, or-x9, or-x10 (Danny Deploy) | coverage, AXIS=playwright | COVERAGE-LANE.md |
| dossiq-1, dossiq-4, integriq-3, pipelinq, decidiq (Danny Deploy) | coverage, AXIS=playwright, own app first, then the COVERAGE-LANE.md order | COVERAGE-LANE.md |

A repurposed lane leases per app and axis exactly as COVERAGE-LANE.md says (`leases/cov-<axis>-<app>.lease`) and logs in its own `app-lanes/log/<LANE>.md` with a line `REPURPOSED <new job>` on its first run. Coordinate through LANES.md.
