## Why

The Registers page sidebar shows the System Totals (objects, logs, files) and
the Orphaned Items, and the number of registers and schemas. To get them it
loaded the whole `GET /api/dashboard` answer: an entry per register with every
schema and its statistics. On an install with hundreds of schemas that answer
is megabytes and was the last API answer of the Registers page, while the page
uses two of its entries, and the register list the page already reads holds
the counts.

## What Changes

- `GET /api/dashboard?_totals=1` answers only the System Totals and Orphaned
  Items entries; no register entry, schema list or per-register statistics are
  built. Without the parameter the answer is unchanged.
- `dashboardStore.preloadRegisters()` (the Registers sidebar) reads that
  totals-only answer into its own `totals` state, unless the full register list
  is loaded or loading; the totals getters read the full list first, then the
  totals.
- The Registers sidebar counts registers and schemas from the dashboard's
  register entries when they are loaded, else from the register list the page
  shows.

## Impact

- Affected specs: `built-in-dashboards` (one added requirement).
- Affected code: `lib/Search/Service/DashboardService.php`,
  `lib/Search/Controller/DashboardController.php`,
  `src/store/modules/dashboard.js`, `src/sidebars/register/RegistersSideBar.vue`.
- API: one optional query parameter; existing callers are unaffected.
