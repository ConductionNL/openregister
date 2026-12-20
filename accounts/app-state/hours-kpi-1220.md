# hours-kpi-1220 state

## 2026-12-20 dd-2 (first pass)
- humaniq: no schema change needed. TimeEntry has userId (NC uid), date, hours; EmploymentContract has userId, startDate, endDate, hoursPerWeek. Register slug `humaniq`.
- nextcloud-vue#3633 (draft, base development, branch feature/stat-limit-remaining-week): `@weekStart`/`@nextWeekStart` tokens (ISO week, local time; sentinel vocabulary + manifest schema 2.254.0 + hash), CnStatWidget `limitStyle: "remaining"` (max(0, limit - value), no amber), static `limit` as fallback when `limitSource` counts null/0. Spec openspec/changes/stat-limit-remaining. Stat/schema/token suites green locally (1044 tests); full Jest was still running at hand-off (it ran on a main-based copy).
- design-system#1583: board conduction/LpToday gets "Uren deze week 32 / 8 nog te boeken" as the first of five KPI cards, row `2fr repeat(4, 1fr)` (Launchpad only allows 6/8/12 grid columns, so 4+2+2+2+2). preview/screens/boards not rebuilt.
- launchpad#4562 (DRAFT, branch feature/hours-kpi-vandaag): conduction.json template v22, stat card source TimeEntry sum(hours) {userId:@me, date:{gte:@weekStart, lt:@nextWeekStart}}, limitSource EmploymentContract max(hoursPerWeek) {userId:@me, startDate:{lte:@today}}, limit 40, limitStyle remaining, caption "geboekt / nog te boeken", link /index.php/apps/humaniq/. Filters use operator-in-key (date[gte], startDate[lte]). demo-seed/conduction-boards.json LpToday page mirrors the template (seed v20). Fixtures humaniq-TimeEntry/EmploymentContract added; DemoSeedFilterTokensTest knows the week tokens. tests/Unit: 8097 tests, only AnalyticsCallerGuardGoldenTest red (unrelated to this change, not investigated).
- Known limitation: contract hours use max(hoursPerWeek) over contracts started by today (OR filters cannot say "endDate null OR >= today"), so an ended contract with more hours wins.

## Next
1. Confirm full Jest on nextcloud-vue#3633, then READY it. Launchpad PR needs a nextcloud-vue release containing #3633 (bump @conduction/nextcloud-vue) before it can be non-draft.
2. humaniq demo seed for "this week": hr-seed.json only has fixed dates (2026-05), and OpenRegister seed import has no relative-date tokens. Needs a humaniq demo-data step that books hours in the current week for the demo users (e.g. the conduction demo's users), or a generic relative-date token in OR's seed import (cross-app: QUESTION first).
3. Launchpad: bump @conduction/nextcloud-vue to the release with #3633, run vitest + lint + hydra-gates, then READY.
4. Live check in NC35: 32 h booked + 40 contract hours shows "32 / 8".

## 2026-12-20T22:06:28Z dd-6
- Next 2 DONE without a cross-app change: OpenRegister example sets already resolve relative dates, including a weekday pin (`{{date:-6@mon}}`). humaniq#1638 (feature/hours-kpi-conduction-week, NON-draft) adds humaniq's `conduction` example-set fragment. Noor, Jules, Sam and Fenna get an Employee (linked to their account), an open-ended EmploymentContract (40/32/40/36 h) and TimeEntries pinned to this ISO week's weekdays with `{{date:k-6@day}}` (k = 0 for Monday; checked for an install on every weekday). Booked: 32/24/36/20, so Noor's card reads 32 / 8. Test tests/Unit/Settings/ConductionWeekHoursTest.php; full PHPUnit 5497 OK.
  - Caveat: the hours are relative to the INSTALL day, so on a long-running demo they belong to the install week only.
  - Optional follow-up: OR lib/Settings/example-sets/conduction.json `apps` lists [openregister, pipelinq]. That list only feeds the "skipped apps" report (ExampleSetOrder). Fragments come from every enabled app that ships the file, so humaniq's installs either way. Adding humaniq there is cosmetic.
- design-system#1583 MERGED 21:53Z (5 KPI cards, hours card first). BUT Ruben's later addition (queue 21:5xZ, lane launchpad-board-fill-1220 addition 1) moves the hours card to the TOP ROW: today banner 8 cols x 4 rows + weather 2 cols + hours 2 cols. board-fill does that row and leaves the hours slot. Once it lands, this lane must take the hours card OUT of the KPI row (board + template + seed; the KPI row goes back to 4 cards) and put it in that slot.
- launchpad#4562 (draft) and cb-8's launchpad#4561 (non-draft) BOTH bump the conduction template to v22 / seed to v20. Whichever merges second must merge main and bump to v23 / v21.

## Next (updated by dd-6)
1. Wait for: the nextcloud-vue#3633 merge and release; launchpad#4561 and #4565 merges; board-fill addition 1 (top row with the hours slot).
2. Then on launchpad#4562: merge main, bump template/seed versions past main, move the card into the top-row hours slot (2 cols) and drop it from the KPI row, bump @conduction/nextcloud-vue, run vitest + lint + PHPUnit + hydra-gates, then READY.
3. Live check in NC35 with humaniq#1638 installed (`occ openregister:example-set:install conduction` or the equivalent): Noor sees 32 / 8.
- 2026-12-20T22:13:36Z dd-6 (via board-fill): the top-row slot now exists. design-system#1584 puts the hours card at the top right (2 cols); launchpad#4561 @2299962 leaves (10,0,2,4) free in the conduction template + seed. On #4562: after #4561 merges, merge main, place the hours stat at gridX 10, gridY 0, w 2, h 4 (not in the KPI row), and bump the template to v23 / seed to v21.
- 2026-12-20T23:45:03Z nextcloud-vue#3633 merged into development (23:44Z, CI green). Next: launchpad#4562 bumps @conduction/nextcloud-vue to the first release containing it, then READY.
