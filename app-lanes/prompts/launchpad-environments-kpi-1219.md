# Lane launchpad-environments-kpi-1219: an Omgevingen KPI card with a 'storing' sub-count replaces the storing table

Repositories: ConductionNL/launchpad (seed, templates, repair), ConductionNL/design-system (board conduction/LpToday). Base `main`. Write `Refs #n`, never `Closes`.

Ruben, 19 Dec 2026, on cloud.conduction.nl's Today board: "on the dashboard I'm missing an environments (with down sub counter) kpi and when we have that kpi card it should click/link to the omgevingen page so we no longer need that down omgevingen table".

Measured: the conduction-boards seed and the conduction template already have a `stat` card "Omgevingen" (caption "{count} met een storing", link /index.php/apps/stackiq/omgevingen), but its source is `{register: stackiq, schema: environment, filter: {status: [active]}}`. There is no schema `environment`: Stackiq's are `clientEnvironment`, `environmentCheck` and `environmentEvent`. The card finds nothing, `hideWhenUnavailable` hides it, and an empty grid cell is left in the KPI row (between Leads and Issues). Monitoring now runs in Stackiq (68 active probed environments on cloud, failing ones as `environmentCheck` rows with `state: failed`).

## Change
1. Board first: amend design-system `screens-src/conduction/LpToday` so the KPI row has the Omgevingen card (big number = active environments, sub line "{n} met een storing" in the danger colour when n > 0, else "alle omgevingen werken"), the whole card links to the Stackiq environments page, and the "Omgevingen met storing" table is gone; rebuild, WCAG gate clean. Merge it (board is the canon).
2. Launchpad: the card reads `clientEnvironment` (status active) for the number and the failing count (environments whose current workplace check is `failed`, or Stackiq's `/api/environments/summary` `outages.failing` if the stat widget can read an endpoint) for the sub line. If the stat widget cannot show a second count, add a `sub: {source, template}` option to the stat content (spec + tests), do not hard-code. Remove the "Omgevingen met storing" table placement from the conduction seed and template.
3. A repair step for existing Conduction boards (cloud's board is seeded): fix the card's source and remove the storing table placement, only on boards seeded from conduction-boards, never touching a placement a user changed (compare with the shipped placement).
4. Also: on cloud the Issues card reads "8 · checks met een storing"; its caption must be "open issues" per the seed; check the repair corrects a stale caption on seeded boards.

## Verify and release
Full PHPUnit + vitest with main merged in. Live in a Nextcloud 35 with Stackiq probes: card shows the active count and the failing sub-count, click opens /apps/stackiq/omgevingen, no table. Release a Launchpad beta per the process.

## Hand back
`READY design-system#<pr> launchpad#<pr> launchpad-environments-kpi-1219 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
