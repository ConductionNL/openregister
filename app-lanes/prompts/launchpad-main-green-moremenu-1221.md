# Lane launchpad-main-green-moremenu-1221: launchpad main is vitest-red in LaunchpadMoreMenu.spec.js

Repository: ConductionNL/launchpad (base `main`). Branch `feature/fix-main-green-launchpad-1221`. Write `Refs #n`, never `Closes`.

## What is red
On main (c75c2e81 and later), after a clean `npm ci`, `npx vitest run` fails 5 cases in `src/components/Workspace/__tests__/LaunchpadMoreMenu.spec.js`, all in the Powered by footer: "puts a divider between the two Powered by logos (board LpMore)", "bundles both Powered by logos instead of building an app URL (review item 26)", "shows each brand's own logo ... (review item 43)", "draws Conduction's hex mark before its wordmark ... (review item 48)", "ends in the Powered by footer under both columns, unless left out (review item 7)". Typical: `expected [] to have a length of 6 but got +0`. beta.13 (bc19db6b) was green.

Probable cause: 580fa0bd "perf(workspace): load the settings-dialog sections and the More menu footer on demand" (promoted in #4568) made the footer an async component, and the spec asserts before it resolves.

## Work
Fix the spec so it waits for the on-demand footer (await the dynamic import / flushPromises), or, if the footer is now genuinely missing at runtime, fix the component. Keep the on-demand load (it is a performance requirement). Do not weaken the assertions.

## Verify
Full vitest + full PHPUnit (`--no-coverage`; `AnalyticsCallerGuardGoldenTest::testGuardOutcomes` is a known inherited red, report it, do not fix it here unless trivial) + `npm run lint`, with main merged in. Merge on local green (`--admin`, `--match-head-commit`).

## Hand back
`MERGED launchpad#<pr>@<sha> launchpad-main-green-moremenu-1221 main vitest green` in COORDINATOR-QUEUE.md (the laptop cuts launchpad 1.2.0-beta.14 from it). Kill processes by PID only.
