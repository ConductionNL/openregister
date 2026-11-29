# Tasks: dashboard-totals-only-read

- [x] 1.1 `DashboardService::getRegistersWithSchemas(totalsOnly: true)`: the totals and orphaned entries only, with the same statistics as the full answer.
- [x] 1.2 `DashboardController::index` reads `_totals` (1, true, yes, on) and hands it to the service.
- [x] 2.1 `dashboardStore.preloadRegisters()` reads the totals-only answer into `totals` unless the full list is loaded or in flight; `getSystemTotals` / `getOrphanedItems` read the full list first, then `totals`.
- [x] 2.2 `RegistersSideBar` counts registers and schemas from the dashboard entries when loaded, else from the register store's list.
- [x] 3.1 Unit tests (PHPUnit service + controller, jest store + sidebar).
- [x] 3.2 Measure the Registers page and the read on the sandbox reference stack with fleet data, before and after.
