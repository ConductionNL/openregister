# Tasks

Sequenced so each stage is independently shippable. Mapping first because the map
node depends on consolidation; webhooks second because they turn flows into a
delivery surface; rule parity last because each node is separately useful and the
list is long.

## 1. Consolidate the mapping engine

- [x] 1.1 Diff `openconnector/lib/Service/MappingService.php` against
      `openregister/lib/Service/MappingService.php` method by method and record
      every behavioural difference, not just the missing-method list. Two copies
      that drifted may differ inside methods with the same name.
      (or-12, 5 Dec) Measured, not read: both engines run on the cases of the two mapping goldens (`scripts/record-integriq-mapping-parity.php`); the copy now lives in Integriq (`ConductionNL/integriq`, the former OpenConnector). Every difference is in `consolidation.md`.
- [x] 1.2 Port `renderTemplateString` into OpenRegister's service.
      (or-12, 5 Dec) `MappingService::renderTemplateString()` and `MappingServiceInterface`, in the mapping rules' sandboxed environment; `MappingServiceIntegriqParityTest::testRenderTemplateStringRendersAsIntegriqsCopyDid`.
- [x] 1.3 For each difference found in 1.1, decide and record which behaviour is
      correct. A silent pick is a data-correctness bug with no audit trail.
      (or-12, 5 Dec) D-1 to D-6 in `consolidation.md`; every one keeps OpenRegister's behaviour, so its evaluation does not change.
- [x] 1.4 Add a test that evaluates the same stored mapping through both call
      paths and asserts identical output. This must be observed FAILING against
      the two-copy state first, or it proves nothing.
      (or-12, 5 Dec) `tests/Unit/Service/MappingServiceIntegriqParityTest.php` against the recording `fixtures/mapping-integriq-parity.json`. Observed failing first: with no decisions it fails on 69 differences (`Tests: 1, Assertions: 1, Failures: 1`); with D-1 to D-6 it passes, and it fails again on a new drift or a stale decision.
- [x] 1.5 Point OpenConnector's callers at OpenRegister's service.
      Open (or-12, 5 Dec): the code is in ConductionNL/integriq (the former OpenConnector), not blocked by access; the plan is in `consolidation.md` ("What only one copy has"): Integriq keeps its mapping lookup, contributes its Twig functions through `RegisterMappingFunctionsEvent`, and moves the endpoint helpers into its own classes.
      Progress (pipelinq overflow, 5 Dec): Integriq's contributed functions now run in OpenRegister's engine, integriq#4353. They were `[MappingRuntime::class, ...]` callables, which OpenRegister's sandbox cannot load (`Unable to load the "OCA\Integriq\Twig\MappingRuntime" runtime`, reproduced); they are now bound to a runtime instance, and `uuidFor` (22 uses in shipped connector sets), `getFiles` and `getFileContents` were added. Left: `MappingService::executeMapping()` delegating to OpenRegister's `executeMapping()` / `executeListMapping()` with the hydrated `Mapping`, and Integriq's golden tests (`MappingServiceExecuteGoldenTest`, `MappingServiceCastGoldenTest`) moved to OpenRegister's answers for D-2, D-3, D-5. Integriq's unit bootstrap only stubs OpenRegister, so that needs a stub of OpenRegister's engine or an integration test against a real instance. The `slugify` filter cannot be contributed (the event takes functions); OpenRegister has `createSlug`, and no shipped set uses `slugify`.
      Measured (pipelinq overflow, 5 Dec, integriq development 0a8a6cb6): OpenRegister's sandbox (`MappingTwigSandbox`) refuses Twig that 12 of Integriq's shipped connector sets use in their mappings (151 mappings scanned): the filters `filter` (5 sets), `map` (4), `reduce`, `sort`, `column`, `url_encode` (1 each) and the function `attribute()` (5). Sets: canada-canadabuys, dutch-laws-bwb, github-repos, greece-diavgeia, ireland-etenders, kong-gateway-discovery, lightspeed-shop-source, nextcloud-marketplace, shopify-shop-source, staff-to-untis, ted-eu, woocommerce-shop-source. Twig tests (`is defined`, `is empty`, ...) are not restricted. So delegating `executeMapping` before those names are allowlisted (or the sets rewritten) breaks those connectors. Allowlisting widens the sandbox: OpenRegister pins twig 3.31.1, where `filter`/`map`/`reduce`/`sort` take only arrow functions in sandboxed mode, but that is a decision for whoever lands the delegation, with a test per name.
      Allowlisted (pipelinq overflow, 5 Dec, per the DECISION in COORDINATOR-QUEUE): `MappingTwigSandbox` now allows the filters `filter`, `map`, `reduce`, `sort`, `column`, `url_encode` and the function `attribute`, each rendered in `MappingServiceSandboxGoldenTest::testIntegriqFiltersAndAttributeRender` (observed failing on the old list), with the negative control `testTheAddedNamesReachNoCode` (a string callable is refused, `attribute()` calls no object method). Left for 1.5: the `executeMapping` delegation itself and the golden moves.
- [x] 1.6 Delete `openconnector/lib/Service/MappingService.php`.
      Open (or-12, 5 Dec): the code is in ConductionNL/integriq (the former OpenConnector), not blocked by access; the plan is in `consolidation.md` ("What only one copy has"): Integriq keeps its mapping lookup, contributes its Twig functions through `RegisterMappingFunctionsEvent`, and moves the endpoint helpers into its own classes.
      Progress (pipelinq overflow, 5 Dec): the endpoint helpers left `MappingService`: `translateVngFilterOperators`, `translatePartyIdentifierFilter`, `expandRelations` into `OCA\Integriq\Service\VngQuery` (integriq#4348), and `renderOutput` into its callers through `Format\MappingOutput` (integriq#4349). Left in `MappingService`: the evaluation itself (waits on 1.5), `findMapping`/`getMapping`/`getRuleMapping`/`getMappings` (stay in Integriq as its lookup, per consolidation.md), `encodeArrayKeys`, `coordinateStringToArray`, `renderTemplateString`.
- [x] 1.7 Confirm no `MappingService` remains outside OpenRegister, including in
      DI registration and tests.
      Open (or-12, 5 Dec): the code is in ConductionNL/integriq (the former OpenConnector), not blocked by access; the plan is in `consolidation.md` ("What only one copy has"): Integriq keeps its mapping lookup, contributes its Twig functions through `RegisterMappingFunctionsEvent`, and moves the endpoint helpers into its own classes.
      Done (pipelinq overflow, 5 Dec), with DECISION (pipelinq) in COORDINATOR-QUEUE: the second engine is deleted, the class name stays. integriq#4365 removed Integriq's evaluation (its Twig environment, `mapToDot`, every cast, `MappingShape`, `MappingCast`, `CastTarget`); integriq#4367 removed its `Twig\MappingExtension` and `Twig\MappingRuntimeLoader`. What keeps the name `OCA\Integriq\Service\MappingService` is the caller's lookup that consolidation.md keeps in Integriq (find, hydrate, organisation boundary) and a facade over OpenRegister's engine; renaming it would touch 269 files with no change in behaviour. Checked: no Twig `Environment` and no cast code left in Integriq's `lib/Service/MappingService.php`; its tests construct it only through `OpenRegisterMappingEngine`, on OpenRegister's engine.

## 2. The mapping node

- [x] 2.1 Add `openregister.map` implementing `IFlowNode`, resolving its mapping (verified: lib/Service/Flow/Nodes/MapNode.php, tests/Unit/Service/Flow/Nodes/MapNodeTest.php)
      by id or slug.
- [x] 2.2 Register it through `RegisterFlowNodesEvent` so every app's flows can (verified: lib/Listener/FlowNodeRegistrationListener.php, tests/Unit/Listener/FlowNodeRegistrationListenerTest.php)
      use it.
- [x] 2.3 Fail the step when the mapping cannot be resolved, naming the (verified: lib/Service/Flow/Nodes/MapNode.php, tests/Unit/Service/Flow/Nodes/MapNodeTest.php)
      identifier. Do NOT pass items through unchanged.
- [x] 2.4 Unit-test both paths, including the negative: assert the failure, and (verified: lib/Service/Flow/Nodes/MapNode.php, tests/Unit/Service/Flow/Nodes/MapNodeTest.php)
      assert the items were not silently forwarded.
- [x] 2.5 Add it to the node catalogue endpoint so the authoring palette offers it. (verified: the palette lists every registered node; tests/Unit/Service/Flow/FlowNodeCatalogueParityNodesTest.php)

## 3. Webhook request binding

- [x] 3.1 Bind path, query, headers and decoded body into the run context under (lib/Service/Flow/FlowWebhookRequest.php, `context.request`; route /api/flows/hooks/{token}/{path}; docs/Features/flow-triggers.md)
      one documented key.
- [x] 3.2 Ensure a manual run with the same context behaves identically to a (tests/Unit/Service/Flow/FlowWebhookRequestTest.php)
      triggered one — no ambient request state.
- [x] 3.3 Test a lookup by an id carried in the path. (FlowWebhookRequestTest, FlowWebhookControllerTest::testTheCallIsBoundUnderRequest...)

## 4. Webhook authentication

- [x] 4.1 Add an authentication declaration to the webhook trigger: `none`, (TriggerWebhookNode `authentication`: signature | secret | none)
      shared secret, body signature.
- [x] 4.2 Reject before queueing. A rejected call must create NO run row. (FlowWebhookController::refusal() before queueRun; tests assert queueRun never called)
- [x] 4.3 Fail closed: an unknown method or a missing secret rejects. `none` is (TriggerWebhookNode::authenticationOf; unknown refused at save and at call)
      reachable only by explicit choice, never as a default.
- [x] 4.4 Negative-control the guard — assert a call WITHOUT credentials is (FlowWebhookControllerTest: missing, wrong, empty-stored secret, unknown method, empty declaration)
      refused, not only that a call with them succeeds. A guard only tested on
      the happy path is untested.
- [x] 4.5 Verify the fail-closed default from a fresh install, not from a (fresh NC 34 + PostgreSQL 16, 5 Dec: tests/e2e/ci/flow-webhook-delivery.spec.ts 'a trigger that declares no method refuses an unsigned call', 404 and 0 runs)
      hand-built fixture.

## 5. Webhook responses

- [x] 5.1 Let a flow declare its response: status, headers, body. (webhook trigger `response`; lib/Service/Flow/FlowWebhookResponse.php; FlowWebhookController::answer())
- [x] 5.2 Refuse at SAVE time when a response-declaring flow is asynchronous, (FlowWebhookResponse::refuseOnAsync() from FlowTriggerValidator::validate(); FlowWebhookResponseTest)
      naming the conflict.
- [x] 5.3 Return an error status when the flow fails, never a success with an (500 with runId and status; FlowWebhookControllerTest failed/throws cases)
      empty body.
- [x] 5.4 End-to-end test with a real HTTP call, asserting on the STATUS CODE as (tests/e2e/ci/flow-webhook-delivery.spec.ts, 3/3 live 5 Dec: 201 + X-Order + body; unsigned 404 with no run; async+response refused 400)
      well as the body.

## 6. Rule/node parity

Each node: contributed via `RegisterFlowNodesEvent` by its owning app, added to
the catalogue, unit-tested including the failure path, and failing (never
silently completing) when it cannot do its work.

- [x] 6.1 `openregister.extend-input` (lib/Service/Flow/Nodes/ExtendInputNode.php, tests/Unit/Service/Flow/Nodes/ExtendInputNodeTest.php)
- [x] 6.2 `openregister.locking` (as `openregister.lock-object` + `openregister.unlock-object`, lib/Service/Flow/Nodes/LockObjectNode.php / UnlockObjectNode.php, registered through LockFlowNodes; tests/Unit/Service/Flow/Nodes/LockNodesAccessGoldenTest.php, tests/e2e/ci/flow-lock-nodes.spec.ts)
- [x] 6.3 `openregister.audit-trail` (lib/Service/Flow/Nodes/AuditTrailNode.php, tests/Unit/Service/Flow/Nodes/AuditTrailNodeTest.php)
- [x] 6.4 `openregister.write-file` (lib/Service/Flow/Nodes/WriteFileNode.php, tests/Unit/Service/Flow/Nodes/WriteFileNodeTest.php; live 5 Dec on NC 34 + PG 16: listed in /api/flow/node-catalog, a manual run wrote receipt-A-1042.txt on the object, an unknown object failed the run naming it)
- [x] 6.5 `openregister.javascript` — sandboxing decided and written down BEFORE (as `openregister.code`, lib/Service/Flow/Nodes/CodeNode.php; the sandbox is decided in openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/design.md: the code runs in a sidecar, never in the PHP process)
      implementation; this one executes caller-supplied code.
- [x] 6.6 `openconnector.synchronization` (as `openconnector.synchronization-run`, ConductionNL/integriq `lib/Flow/SynchronizationRunNode.php`, registered through `RegisterFlowNodesEvent` in `lib/Flow/FlowNodeListener.php`; failure path `tests/Unit/Flow/SynchronizationRunNodeTest.php::testFailedSynchronizationRaises` and `testCeilingBreachRaisesAndNeverTruncates`; the proposal's table already lists it as existing. Checked on integriq development 0a8a6cb6, pipelinq overflow 5 Dec.)
- [x] 6.7 `openconnector.extend-external-input` (ConductionNL/integriq `lib/Flow/ExtendExternalInputNode.php`, registered in `lib/Flow/FlowNodeListener.php`; runs the rule through the endpoint's own `RuleService::extendExternalUrl()`; failure paths `tests/Unit/Flow/ExtendExternalInputNodeTest.php` (unknown rule, other type, the rule's 400 answer under stop, `__error` under continue). integriq#4358, pipelinq overflow 5 Dec; also fixes a list of URLs falling through to a second fetch with the array as its URL.)
- [x] 6.8 `openconnector.download` (integriq `lib/Flow/DownloadNode.php`: attaches the object's file under `binary.<binaryProperty>` as base64 + mimeType + fileName + fileSize; the file choice moved out of `EndpointService` into `Service\DownloadRuleFile`, shared by both, rule-processor golden unchanged; failure paths `tests/Unit/Flow/DownloadNodeTest.php`. integriq#4359, pipelinq overflow 5 Dec.)
- [x] 6.9 `openconnector.fileparts-create` and `openconnector.filepart-upload` (integriq `lib/Flow/FilePartsCreateNode.php`, `lib/Flow/FilePartUploadNode.php` on a shared `RuleItemNode` base; the two rules' work moved unchanged into `Service\FilePartRules`, `EndpointServiceRuleProcessorsGoldenTest` unchanged; a refused part or an unwritten part fails the item, `tests/Unit/Flow/FilePartNodesTest.php`. integriq#4360, pipelinq overflow 5 Dec.)
- [x] 6.10 Assert the engine still references no app id and no specific node type. (tests/Unit/Service/Flow/FlowEngineHasNoAppKnowledgeTest.php)
- [x] 6.11 Re-run the vocabulary comparison from the proposal and confirm only
      `custom` remains without a node.
      Measured (pipelinq overflow, 5 Dec; node ids registered in openregister main `lib/` and integriq development `lib/Kernel/FlowNodeIds.php` at daf6bf79): `save_object` object-write, `override` set-fields, `error` stop, `mapping` map, `synchronization` synchronization-run, `flow` sub-flow, `javascript` code, `extend_input` extend-input, `extend_external_input` extend-external-input, `download` download, `write_file` write-file, `fileparts_create` / `filepart_upload` fileparts-create / filepart-upload, `locking` lock-object + unlock-object, `audit_trail` audit-trail, `approval` approval-request, `composite_fanout` composite-fanout, `avg_bsn_policy` avg-bsn-policy, `referentienummer` reference-number (integriq#4361), `selfurl_hal` selfurl-hal (integriq#4362: the step names the Integriq endpoint the links point at, as a flow has no endpoint of its own); `authentication` and `webhook_signature` are covered by the webhook trigger's `authentication`. Only `custom` is left without a node.
      Live (pipelinq overflow, 5 Dec, fresh NC 34 + PostgreSQL 16, openregister main 6f4b9f3e + integriq development daf6bf79): `/api/flow/node-catalog` lists all 18 Integriq nodes, the seven new ones included (DI resolves each). A manual flow trigger -> reference-number -> avg-bsn-policy -> end over stored rules stamped `kenmerk` `KC-2026-<uuid>` and replaced the BSN with its sha256; the same flow with a BSN failing the 11-proef ended `failed`, naming the rule and the reason, and never reached `end`.

## 7. Verification

- [x] 7.1 Playwright e2e over the flow surface, each assertion observed failing (live pass, decision 139)
      before it passes.
      Webhook part done (or-02, 5 Dec): tests/e2e/ci/flow-webhook-delivery.spec.ts 4/4 on NC 34 + PG 16; against the controller, trigger node, validator and routes from before #11707 three of the four fail (400 expected, 201 got; 201 expected, 404 got; 401 expected, 404 got), the fourth guards the signature default that already held. Map and write-file (or-02, 5 Dec): tests/e2e/ci/flow-map-node.spec.ts 3/3 live, the write-file case also passing without files_antivirus (the run fails naming it, nothing written); observed failing by mutation on the instance: a map step that passes items through fails both map cases, a write-file step that reports a file without writing it fails the write-file case.
- [x] 7.2 Confirm the mapping-parity test from 1.4 is still meaningful after
      consolidation — with one implementation left it can no longer compare two,
      so replace it with a fixture asserting the retained behaviours.
      Not blocked by access (pipelinq overflow, 5 Dec): ConductionNL/openconnector is now ConductionNL/integriq, which a lane attaches like any fleet repo. The rule lives in integriq's `EndpointService::processRules()`; `lib/Flow/FetchFileNode.php` is the pattern (a rule reference run per item, a `FlowNodeException` naming the rule, `onError`).
      Done (pipelinq overflow, 5 Dec): with Integriq's copy gone the comparison cannot run, so `MappingServiceIntegriqParityTest`, its recording and `scripts/record-integriq-mapping-parity.php` are replaced by `tests/Unit/Service/MappingServiceRetainedBehaviourTest.php` and `fixtures/mapping-retained-behaviour.json`: this engine's answers on the same 32 execute cases and 37 casts x 27 values, recorded after the parity test passed on main (the `date` cast formats the current time and stays with `MappingServiceCastGoldenTest`). It also asserts D-1 to D-6 by name. Observed failing: with `?bool` of `''` answering `false` again, both tests fail (Failures: 2); restored, OK (3 tests, 391 assertions).
