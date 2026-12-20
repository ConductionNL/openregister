# hours-kpi-1220 state

## 2026-12-20 dd-2 (first pass)
- humaniq: no schema change needed. TimeEntry has userId (NC uid), date, hours; EmploymentContract has userId, startDate, endDate, hoursPerWeek. Register slug `humaniq`.
- nextcloud-vue#3633 (draft, base development, branch feature/stat-limit-remaining-week): `@weekStart`/`@nextWeekStart` tokens (ISO week, local time; sentinel vocabulary + manifest schema 2.254.0 + hash), CnStatWidget `limitStyle: "remaining"` (max(0, limit - value), no amber), static `limit` as fallback when `limitSource` counts null/0. Spec openspec/changes/stat-limit-remaining. Stat/schema/token suites green locally (1044 tests); full Jest was still running at hand-off (it ran on a main-based copy).
- design-system#1583: board conduction/LpToday gets "Uren deze week 32 / 8 nog te boeken" as the first of five KPI cards, row `2fr repeat(4, 1fr)` (Launchpad only allows 6/8/12 grid columns, so 4+2+2+2+2). preview/screens/boards not rebuilt.
- launchpad branch feature/hours-kpi-vandaag (local commit, see below for push state): conduction.json template v22, stat card source TimeEntry sum(hours) {userId:@me, date:{gte:@weekStart, lt:@nextWeekStart}}, limitSource EmploymentContract max(hoursPerWeek) {userId:@me, startDate:{lte:@today}}, limit 40, limitStyle remaining, caption "geboekt / nog te boeken", link /index.php/apps/humaniq/. ConductionBoardsTest updated. Not added to demo-seed/conduction-boards.json (seed still 4 cards).
- Known limitation: contract hours use max(hoursPerWeek) over contracts started by today (OR filters cannot say "endDate null OR >= today"), so an ended contract with more hours wins.

## Next
1. Confirm full Jest on nextcloud-vue#3633, then READY it. Launchpad PR needs a nextcloud-vue release containing #3633 (bump @conduction/nextcloud-vue) before it can be non-draft.
2. humaniq demo seed for "this week": hr-seed.json only has fixed dates (2026-05), and OpenRegister seed import has no relative-date tokens. Needs a humaniq demo-data step that books hours in the current week for the demo users (e.g. the conduction demo's users), or a generic relative-date token in OR's seed import (cross-app: QUESTION first).
3. Decide whether demo-seed/conduction-boards.json gets the card too (test testTheMainDashboardRepeatsNoKpiDashboard reads both).
4. Live check in NC35: 32 h booked + 40 contract hours shows "32 / 8".
