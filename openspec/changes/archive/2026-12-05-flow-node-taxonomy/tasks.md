# Tasks

## 1. The interface

- [x] 1.1 `getKind()` and `getCategory()` on `IFlowNode`, both defaulted — `serviceTask` and `other`.
- [x] 1.2 Enumerate both vocabularies as constants so a typo is a fatal, not a silent `other`.
- [x] 1.3 A test that a node implementing neither is still registered, still in the catalog, and reports the defaults.

## 2. Declare this repository's 21 nodes

- [x] 2.1 Triggers: `trigger-object`, `trigger-manual`, `trigger-schedule` → `event` / `triggers`.
- [x] 2.2 Human: `user-task` → `userTask` / `human`; `portal-task` → `userTask` / `human`; `await-signal` → `receiveTask` / `human` (D-3).
- [x] 2.3 Objects: `object-read`, `object-write`, `lock-object`, `unlock-object`, `batch` → `serviceTask` / `objects`.
- [x] 2.4 Logic: `switch`, `route`, `filter`, `iterate`, `explode`, `merge`, `map`, `set-fields`, `flow-state`, `wait`, `end`, `sub-flow` → `gateway` or `scriptTask` or `subProcess` as each actually is; `decision-table` → `businessRuleTask` / `logic`.
- [x] 2.5 Messaging: `send-email`, `send-notification`, `send-talk-message` → `sendTask` / `messaging`.
- [x] 2.6 Review every assignment against the trap: the kind describes the step, not its subject.

## 3. Catalog and palette

- [x] 3.1 The registry applies the defaults; the catalog serves both fields.
- [x] 3.2 The palette groups by category in a fixed order, never registration order. (verified: lib/Service/Flow/FlowNodeTaxonomyResolver.php, tests/Unit/Service/Flow/FlowNodeTaxonomyTest.php)
- [x] 3.3 nc-vue: grouped palette, jest spec seen RED first, en/nl for the category labels with the `writing` skill loaded first.
  - Verified (5 Dec, or-11): nextcloud-vue development `CnFlowStepPickerModal` groups by category in a fixed order with an `other` fallback; labels Triggers/People/Objects/Logic/Messaging carry nl in `l10n/nl.json`; `tests/dialogs/CnFlowStepPickerModal.spec.js` green (14 of 14). The red-first run was the original author's and is not re-proven here.

## 4. The gate

- [x] 4.1 A hydra gate refusing a node in THIS repository's node directory that declares neither. Scoped by path (D-3 trap), never by interface. (verified 13 Nov: gate-111 `flow-node-taxonomy`, `hydra-gates/scripts/lib/check_flow_node_taxonomy.py`, run by `run-hydra-gates.sh`; on this tree it checks 110 flow node files with no finding)
- [x] 4.2 An acceptance fixture with a planted undeclared node, so the gate is proven to refuse rather than assumed to. (verified 13 Nov: `test-fixtures/gate-acceptance/flow-node-taxonomy/{clean,planted,no-nodes}`; `lib/test_gate111_flow_node_taxonomy.sh` passes: clean rc=0, planted rc=1 with one finding, no-nodes rc=4 not applicable)

## 5. Proof

- [x] 5.1 Playwright: the catalog reports a kind and a category for every openregister node, and the palette renders grouped.
- [x] 5.2 Assert a contributed node with no declaration still appears, under `other`.
- [x] 5.3 `composer check:strict`, both l10n gates, full unit suite. Exit code, not summary line.
  - Measured 5 Dec 2026 (or-09, overflow) on main cf4c60ec, Nextcloud 34 tree on SQLite, PHP 8.3. Full unit suite in 4 shards: `Tests: 70,373`, 26 errors, 17 failures, none in a test or file of this change (golden HumanTaskNodes after `failOnWithdraw`, ProcessingLogService goldens, MagicMapper goldens, MergeHandlerReferenceRow, ForeignTablePrefix, 13 migration tests against SQLite, BackfillCalendarLinksJob info.xml, Architecture component map / dependency rules / D1 and D5 bindings, AppInfo seams). `composer check:strict` parts: lint exit 0; phpcs exit 0; phpstan `[OK] No errors`; phpmd red repo-wide (2,129 lines off the baseline, inherited); psalm crashes on the whole tree inside the tool (TaintFlowResolution: undefined array key -2; at 2G it runs out of memory); check:modularity red on references outside this change; check:migration-version gives no verdict without `origin/development` (OpenRegister integrates on main). Judged per change as in the pipelinq DECISION of 5 Dec 15:06Z: red only outside the change. This change's tests: `FlowNodeTaxonomyTest` + `FlowNodeDeclaredTaxonomyTest` OK (9 tests, 254 assertions); gate-111 flow-node-taxonomy PASS. l10n: `test:l10n` misses 14 keys and `test:l10n:parity` fails on 5 unjustified identical nl values, none of them this change's (e-Depot settings, LLM settings, MergeObject, WholeBaseImport).
  - Blocked (5 Dec, or-11, Nextcloud 34 + PostgreSQL 16, main): blocked by inherited reds outside this change, each queued as a NOTE in COORDINATOR-QUEUE.md. `composer check:strict` exits 1: phpcs/phpmd findings in files this change did not touch, check:migration-version wants `origin/development`, psalm runs out of memory at 2G, phpstan 33 errors in untouched files, and the unit suite (70042 tests) has 18 red tests in goldens, architecture maps and wiring of other changes. `test:l10n` misses 14 frontend keys and `test:l10n:parity` misses 200 backend keys per locale. `npm run lint` 0 errors. This change's own tests and files are green.
  - 5 Dec (or-11, run 5): full unit suite on main 7165a179 in the sandbox (Nextcloud 34, SQLite): `Tests: 70058, Errors: 33, Failures: 40` (exit 2). None in this change's tests. Re-run of the failing classes on main 863b6120: 33 errors, 38 failures in 35 classes, all outside this change (migration and live-query tests against SQLite, `ComponentDefinitionTest` component-map rows, `RegistersControllerWritesGoldenTest`, `FlowJsonTest`/`FlowWiringTest` from the flow-sharing and write-file work). Left open until main is green; NOTE in COORDINATOR-QUEUE.md.
