# Tasks: or-flow-engine

## 1. Dependency

- [x] 1.1 Add `symfony/workflow: ^6.4` to composer.json
- [x] 1.2 Confirm no version churn on OR's existing `symfony/*` packages
- [x] 1.3 Confirm NC core ships no `symfony/workflow` (nothing to shadow)
- [x] 1.4 Confirm `composer audit` reports no advisories

## 2. Engine core

- [x] 2.1 `FlowDefinitionBuilder` — document → Petri-net `Definition`
- [x] 2.2 Accept both `{from,to}` and `{source,target}` edge dialects
- [x] 2.3 Reject malformed documents by name (dangling edge, duplicate id,
      missing endpoint, unknown `initial`, no nodes)
- [x] 2.4 Infer initial places as graph sources; honour explicit `initial`;
      start a fully cyclic graph on its first node
- [x] 2.5 `FlowStepDispatcher` interface — the engine/app seam
- [x] 2.6 `FlowEngine::run()` — fire enabled transitions until none remain
- [x] 2.7 Port the run lifecycle (`completed`/`stopped`/`dead_letter`/`failed`)
- [x] 2.8 Port per-step `onError` (`stop`/`continue`/`dead_letter`); unknown
      policy fails safe by stopping
- [x] 2.9 Append-only run log
- [x] 2.10 Loop ceiling, reported as a failure rather than truncating silently

## 3. Verification

- [x] 3.1 Unit tests for the builder (14)
- [x] 3.2 Unit tests for the engine (12), including parallel split + join
- [x] 3.3 Prove the join refuses to fire on one token — the claim the engine
      choice rests on
- [x] 3.4 Run on the **container's** PHP 8.4, not just the host's 8.2
      (OR declares `^8.3`; the host cannot run it)
- [x] 3.5 Confirm pre-existing flow tests still pass (42/42)
- [x] 3.6 PHPCS clean against the OR standard

## 4. Follow-ups (separate changes)

- [x] 4.1 OR-backed `MarkingStoreInterface` persisting to a flow-run object
      (verified: lib/Service/Flow/FlowRunMarkingStore.php keeps the marking on the
      FlowRun row, the native run table that replaced the flow-run object under
      flow-engine-unification; tests/Unit/Service/Flow/FlowRunMarkingStoreDeltaTest.php)
- [x] 4.2 Relocate openconnector's `flow` schema + `FlowRunnerService`; resolve
      `order`-as-identity before a canvas can drive it
      Blocked (or-02, 5 Dec): ConductionNL/openconnector, outside this lane's repositories.
      > 7 Dec 2026 (integriq-p1, overflow): done on the integriq side (openconnector is integriq now),
      > under integriq's `retire-integriq-flow-schema`. A step list is translated to an OpenRegister
      > flow document (`FlowStepsToGraphTranslator`, repair step `MigrateFlowStepsToGraph`, occ
      > `integriq:flow:steps-to-graph`), and step `order` becomes node id `step-<order>`, so branch
      > targets keep their identity and a duplicate order is refused as the old runner refused it.
      > `FlowRunnerService` and its helpers are deleted (integriq, 5 Dec), every caller runs through
      > this engine (`EngineFlowRunner`), and the `flow` schema left integriq's register
      > (integriq#4435, gate-106 baseline .github#1033). The per-instance prune of the old schema row
      > is a runbook step on the demo hosts, tracked in integriq, not here.
- [x] 4.3 Move openbuild's `DecisionTableEvaluator` to OR as the shared
      decision-table service (verified: lib/Service/Dmn/DecisionTableEvaluator.php,
      tests/Unit/Service/Dmn/DecisionTableEvaluatorTest.php)
- [x] 4.4 DMN/CMMN interchange (openregister#466) — driver unconfirmed
      > 7 Dec 2026: Ruben decided BUILD (COORDINATOR-QUEUE 08:34:58Z). Specified as its own change,
      > `decision-table-dmn-interchange` (integriq-p1, overflow); archived 7 Dec 2026 after the live round trip (4.1), so 4.4 is ticked.
      Blocked (or-02, 5 Dec): no driver confirmed (openregister#466).

## Item data channel

- [x] `FlowItems` — normalisation, single-item seeding from the subject, and
      `pairedItem` provenance.
- [x] `FlowStepDispatcher::dispatch()` takes and returns items; `context` is
      demoted to run-level metadata.
- [x] `FlowEngine` threads items between steps and reports per-step item counts
      in the run log.
- [x] Tests: threading, fan-out with provenance, filtering to empty, and
      single-item seeding.

> 6 Dec 2026 (dossiq-1, overflow): the delta no longer blocks archive. REQ-FE-002, -003 and -005
> left it, because the canonical flow-engine spec carries them in a newer form (REQ-FE-009 era).
> REQ-FE-004 (both edge dialects) left it too. `or-flow-action-nodes` REMOVED it on 5 Dec, and
> `FlowDefinitionBuilder` normalises `{from, to}` only. REQ-FE-001, -006, -007 and -008 stay ADDED.
> They are not in the canonical spec yet. `openspec validate` no longer reports "archive would refuse".
> 4.2 and 4.4 stay blocked as written. DECISION in COORDINATOR-QUEUE.md.
