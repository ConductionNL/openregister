# Tasks: dashboard-widgets-wait-in-their-cells

- [x] 1.1 `DashboardIndex.vue`: drop `:loading` from CnDashboardPage; `awaitingFirstData` (loading and no data yet) shows a busy loading state inside each OpenRegister widget slot.
- [x] 1.2 Unit test: while the first reads run the grid renders with a busy state per widget; once data is in the widgets show it.
- [x] 1.3 Measure the dashboard on the sandbox reference stack before and after (total, first content, request timeline).
