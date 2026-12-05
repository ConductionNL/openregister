# Tasks

## 1. Client

- [x] 1.1 `DashboardIndex` hands `shownSchemaRows` (the first `schemaRowCount` of `schemaData`) to the Objects by Schema table; an immediate `schemaData` watcher grows the count with `renderInBatches` without shrinking it; `beforeUnmount` stops it. `renderInBatches` lives in `src/services/renderInBatches.js`.

## 2. Verification

- [x] 2.1 Jest: `DashboardIndex.methods.spec.js` (batches, refresh, unmount, immediate), `renderInBatches.spec.js`; the dashboard and register view specs green.
- [x] 2.2 Live on the sandbox reference stack with a fleet's registers: page totals and long tasks before and after, in the PR body.
