## Why

The OpenRegister dashboard passed `loading` to CnDashboardPage while its own
reads (`GET /api/dashboard`, the search-trail statistics) ran. CnDashboardPage
then hides the WHOLE grid, so the library Tasks widget (CnTasksWidget, the
viewer's open flow tasks) is only created once those reads are back, and it
starts its own `GET /api/flow-tasks` after them: two reads in series instead of
side by side. On the sandbox reference stack that last read started after the
page's load event and was the last thing the page waited for.

## What Changes

- The dashboard grid renders at once; CnDashboardPage no longer gets `loading`.
- Every OpenRegister widget (the five KPI tiles, popular terms, objects by
  register, objects by schema, the distribution chart) shows a loading state in
  its own cell until the first dashboard data is in, under the same condition
  that used to hold the grid (loading and nothing to show yet).
- Library widgets (Tasks) mount with the grid and start their own reads beside
  the dashboard reads.

## Impact

- Affected specs: `built-in-dashboards` (one added requirement).
- Affected code: `src/views/dashboard/DashboardIndex.vue`.
- No API change.
