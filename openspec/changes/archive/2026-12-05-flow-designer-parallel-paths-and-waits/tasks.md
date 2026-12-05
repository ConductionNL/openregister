# Tasks: flow-designer-parallel-paths-and-waits

## 1. Editor

- [x] 1.1 The flow editor shows a node with two or more incoming edges with a "Wait for all paths" toggle that writes `join: true`, and draws a joined node so it reads differently from a merging one. Verify: component test on the node config form and the node badge.
  - Built (5 Dec, or-11): nextcloud-vue#2832 (merged on development). `CnFlowNodeEditModal` offers "Wait for all paths" on a step with two or more incoming connections and commits `join: true` through `useFlowStore.setNodeJoin`; `CnFlowDetail` marks a joined step "Waits for all paths" with a double edge. `tests/dialogs/CnFlowJoinAndAwaitSignal.spec.js` 3 failed of 7 without the change, 7 of 7 with it.
- [x] 1.2 The await-signal node is in the palette with its signal key and the routes it can continue on. Verify: component test that the palette offers it and the form saves its config.
  - Built (5 Dec, or-11): the await-signal step is a catalogue entry, so the picker offers it and the generic form saves its `signal`; pinned by the same spec in nextcloud-vue#2832.
- [x] 1.3 A flow imported from BPMN opens on the canvas with its split, its join and its waits as nodes and edges, and saves through the same path as a drawn flow. Verify: e2e that imports a BPMN file with a parallel gateway pair, opens it, moves a node and saves.
      > 2026-11-13: the import half is built. A `parallelGateway` used to be refused and dropped, so a split/join model lost both paths' meeting point; it now imports as `openregister.merge`, with `join: true` where two or more flows enter (`FlowBpmnImporter::withJoins()`, `ParallelGatewayImportTest`). The e2e that opens, moves and saves it is still to write.

  - 2026-12-05 (or-11): `tests/e2e/ci/flow-bpmn-parallel-import.spec.ts`, 2 passed on Nextcloud 34 + PostgreSQL 16, OpenRegister main: a BPMN file with a parallel gateway pair and two waits imports through `POST /api/flows/import/bpmn`, opens on the canvas with 6 steps and 6 lines, the join marked "waits for all paths" and the split not, the two paths side by side; one step is dragged, saved from the toolbar, and the stored flow keeps the new place, the join and every edge. Two fixes it needed: a file without a diagram is now laid out by depth (`BpmnDiagramLayout::laidOut()`, the paths after a split used to sit in one row, `ParallelGatewayImportTest::testThePathsOfASplitAreDrawnSideBySide` red before, green after), and a dragged step was never written to the store (nextcloud-vue#2864, merged on development; the spec passes once OpenRegister takes the next `-dev` release).

## 2. Run as drawn

- [x] 2.1 A flow drawn with a split, a joined node and a wait runs to its end only after both paths finish and the signal arrives. Verify: e2e that draws the flow, starts a run, sends the signal and reads the run page.
  - 2026-12-05 (or-11): `tests/e2e/api-direct/flow-parallel-paths-and-waits.spec.ts`, 1 passed on the same stack (worker driven through occ): the flow is drawn through the flows API (split, two set-fields paths, a merge with `join: true`, an await-signal with a correlation key, a last step); the test run passes both paths and the join once, after both, and stops `suspended` before the last step; `POST /api/flow-run-signals/{key}` and one FlowRunWorker pass finish it, and `GET /api/flow-runs/{uuid}` reads `completed` with both paths' fields and the signal's answer. OpenRegister has no separate run page in the UI; the run read is that page's source.

## 3. Docs

- [x] 3.1 `docs/` section on drawing parallel paths and waits, with the BPMN import as the second route.

> 2026-11-13: 1.1 and 1.2 are canvas and palette work in `@conduction/nextcloud-vue`, not in this repository; the server already serves `openregister.await-signal` with its form (`AwaitSignalNode::configForm()`). 2.1 is an e2e. Docs: `docs/features/flow-parallel-paths-and-waits.md`.
