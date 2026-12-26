# Tasks: dashboard-leaf-bundles-on-draw

- [x] 1. `DashboardLeafScripts` (lib/Dashboard): the providing apps the grid needs (moved from the widget), and per app its translation script then its leaves chunks, version suffix, nothing for an app whose path cannot be resolved (tests/Unit/Dashboard/DashboardLeafScriptsTest.php).
- [x] 2. `EntryScripts::chunks()` returns an entry's initial chunk names, or null without a build manifest.
- [x] 3. `IntegrationDashboardWidget::load()` hands the URLs to the tile as lazy initial state instead of enqueuing them (tests/Unit/Dashboard/IntegrationDashboardWidgetTest.php).
- [x] 4. `src/user-dashboard.js` loads the URLs in order when the tile is drawn, skips one already on the page, and mounts without them when the state is absent or unreadable (src/user-dashboard.spec.js).
- [ ] 5. Re-measure the core Dashboard with filinq enabled, with and without the tile on the layout (laptop reference stack), and record it in PERF-HANDOFF.
- [ ] 6. Sync the delta into openspec/specs/integration-registry/spec.md and archive.
