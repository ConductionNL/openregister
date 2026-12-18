# Lane launchpad-hexwave-setting-1218: the Today banner's hex wave is a setting in its widget form

Repository: ConductionNL/launchpad, base `main`. One PR. Write `Refs #n`, never `Closes`.

Ruben, 18 Dec 2026, on cloud.conduction.nl (Launchpad 1.2.0-beta.3), board conduction/LpToday: "The day start widget doesn't yet have the pulsing hex background." Measured: the banner on his board renders WITHOUT `CnHexWaveBackground` (no `[data-testid="today-first-hexwave"]`); motion is not reduced. The `today-first` widget only draws it when its placement content has `hexWave: true` (and `hexWaveEmblem`), which the conduction-boards seed sets since 17 Dec; boards seeded before that, like Ruben's, never got it, and the settings form (the today-first widget form) has no control for it, so a user or admin cannot switch it on without re-seeding (which would overwrite the board).

## Change
- The today-first settings form gets a "Hex wave background" toggle (`hexWave`) and an emblem picker/field (`hexWaveEmblem`, default the set's emblem, e.g. `/apps/launchpad/img/conduction-logo-white.svg`), with the same i18n (nl/en) and form conventions as the other today-first settings. Labels in sentence case, no em-dashes.
- A repair step (or migration) that, for placements of widget `today-first` on boards seeded from the conduction-boards seed (board slug/seed marker conduction/LpToday) whose content has no `hexWave` key, sets `hexWave: true` and the seed's `hexWaveEmblem`. Idempotent, touches nothing a user set explicitly (a present `hexWave: false` stays false). Log what it changed.
- Tests: PHPUnit for the repair step (missing key gets set, explicit false kept, other widgets untouched, second run no-op); vitest for the form toggle round-trip.

## Verify and release
Diff check, full suite once. Then release a beta per the process (bump PR, then publish a GitHub release on the merge commit; release.yml listens for `release: published`). Report the version: the coordinator updates cloud (a small jump, check the commit count first) and runs the check that the banner shows the hex wave.

## Hand back
`READY launchpad#<pr> launchpad-hexwave-setting-1218 <one line>` and the released version in COORDINATOR-QUEUE.md. Kill processes by PID only.
