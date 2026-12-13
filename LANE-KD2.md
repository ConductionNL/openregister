> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KD2: kvk/LpStart pixel-perfect (launchpad development; nextcloud-vue main for widget options)
Split from lane KD (read LANE-KD.md fully: conditions from the launchpad coordinator, the extension, the split note). You build
the registratiemedewerker start page (registratie group, e.g. sanne.verhoeven), matching kvk/LpStart (design-system main, screens-src/kvk/, ds=kvk) pixel for pixel, as launchpad configuration for the kvk
story installed with the kvk example set (launchpad #2876 started this: data/demo-seed/kvk-boards.json). Lane KD (KD1) owns the
shared widget style options; merge development in to use them. Respect the launchpad merge pause :45-:59 UTC.
Pixel rule and measuring: BUILD-BRIEF. Small PRs, merge on green. Log in log/KD2.md; DONE when the board has no high flags.

## Do not wait (Ruben, 1 Dec 2026 08:15)
nextcloud-vue 2.277.0 is published and contains #2620 (CnHeaderWidget figures). Bump launchpad's lock to ^2.277.0 now,
merge, then have kvk-demo build launchpad from that commit via `LAUNCHPAD_REF` (no launchpad release needed).
