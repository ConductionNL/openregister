# Tasks — semantic-object-handoff-engine (kind: code, depends_on: semantic-object-handoff)

OR-side implementation of the hydra ADR-051 contract. Verify every claim against HEAD before
building — do not restate resolver behaviour from memory (`git show origin/development:lib/Service/SemanticTypeResolver.php`).

## 0. Unblock the dependency (pre-existing defect)

- [x] 0.1 Resolve the committed merge-conflict markers in `lib/Service/SemanticTypeResolver.php` (lines 61–69, 155–159, 193–290 on HEAD 6b0534094; `php -l` fails at line 155) keeping the `origin/development` side of each hunk (the `implementedTypesWithAncestors` / `ancestorTypesForRef` path + the PHPMD suppression docblock), and the matching markers in `tests/Unit/Service/SemanticTypeResolverTest.php`; `php -l` + the resolver unit tests must pass before any task below starts.

## 1. Dialect + validators

- [x] 1.1 Add the seed kind-contract map (data, keyed by kind URI) for `ns#Case`, `ns#Quote`, `ns#Contract`, `ns#Invoice` with mandatory/optional field sets exactly as the hydra contract specs define them (`handoff-contract-case`, `handoff-contract-order-chain`); one source consulted by both validators and the engine.
- [x] 1.2 Add `HandoffAnnotationValidator` (source-schema side) mirroring `PropertyReferenceTypeValidator`'s error style: unique ids, absolute `targetSemanticType` (`handoff-bad-target-type`), trigger `manual`/`lifecycle:<state>` (state must exist in the schema's lifecycle), mapping keys ⊆ contract fields with all mandatory fields mapped, expression kinds ⊆ `[from, const, template, semanticRef, provenance]` (`handoff-bad-mapping-expression`), `whenUnavailable` ∈ {hide, queue}, `onSuccess.set` keys exist on the source schema (`handoff-bad-success-update`).
- [x] 1.3 Add `HandoffContractBindingValidator` (provider side): a schema whose implemented types include a contract-carrying kind and that declares `handoffContract` must bind every mandatory contract field to an existing own property (`handoff-contract-incomplete` listing the missing fields); no binding block ⇒ not a handoff provider (ADR-048 reference resolution unaffected).
- [x] 1.4 Wire both validators into the schema-save path exactly where `NotificationAnnotationValidator` / `CalculationAnnotationValidator` run (`SchemaMapper`).

## 2. HandoffService

- [x] 2.1 Add `lib/Service/Handoff/HandoffService`: load source via `ObjectService` under the caller's RBAC; read the declared entry (`handoff-not-declared` when absent); resolve the provider via `SemanticTypeResolver::resolveSchemaByImplements` filtered to schemas with a complete `handoffContract` binding.
- [x] 2.2 Add the mapping evaluator: `from` copy, `const`, `template` (`{{prop}}` interpolation, HTML-escaped, existing convention), `semanticRef` (carry the reference UUID — never dereference or copy referenced data), `provenance` (engine-filled source pointer); translate contract fields to provider properties exclusively through the `handoffContract` binding.
- [x] 2.3 Make steps create→relations→audit→`onSuccess.set` atomic in one `IDBConnection` transaction: target create through the `ObjectService` write path, `handoff` typed relation on both objects (`handed-off-to` / `originated-from`), one immutable audit row per side (actor, kind, handoff id, correlationId, resolved schema, deferred flag) via `AuditTrailMapper`, source update through the lifecycle-aware write path; any failure rolls everything back and surfaces the underlying error.
- [x] 2.4 Enforce RBAC without escalation: write on the source AND create on the resolved target schema, both as the calling user; permission denial → typed 403 before any write.
- [x] 2.5 Support `trigger: lifecycle:<state>` by invoking the same `execute()` from a lifecycle-transition listener with the transitioning user as actor.

## 3. Degradation — hide + queue

- [x] 3.1 `hide` mode: availability omits the action; direct execute returns the machine-readable `handoff-provider-unavailable` response (409-class, never 5xx).
- [x] 3.2 Add `HandoffQueueEntry` entity + mapper + migration (`oc_openregister_handoff_queue`: source ref, handoff id, kind URI, requesting user, correlationId, attempt counter, status parked/executed/failed-permission/failed-validation/cancelled, timestamps, last error) — append-only attempt semantics per the `WebhookLog` pattern.
- [x] 3.3 `queue` mode: park + audit `handoff.queued` + return 202; drain on (a) schema-save when the saved schema's implemented types (incl. `allOf` ancestors) cover a parked kind, (b) app-enabled events, (c) a fallback `TimedJob` sweep (300 s cadence class, `WebhookRetryJob` pattern) for paths that bypass the listeners (e.g. register import).
- [x] 3.4 Deferred execution runs as the recorded requesting user with RBAC re-evaluated at drain time; lost permission → `failed-permission` + requester notification; audit rows record `deferred: true` with park/drain timestamps.

## 4. Events

- [x] 4.1 Add `HandoffExecutedEvent` (provenance: sourceApp + source register/schema/uuid + subject label + correlationId; target kind + resolved register/schema/uuid; handoff id; deferred flag), dispatched post-commit only; terminal-state feedback reuses the existing ADR-041 conclusion-event pattern via the echoed correlationId; the integration registry is NOT used as transport (gate-27).

## 5. REST surface

- [x] 5.1 Add `HandoffController` with GET `/api/objects/{register}/{schema}/{id}/handoffs` (availability incl. `queued` state and resolver-reason codes for the "provider not installed" UI copy) and POST `/api/objects/{register}/{schema}/{id}/handoffs/{handoffId}` (execute/park).
- [x] 5.2 Register both in `appinfo/routes.php`; `#[NoAdminRequired]` with a per-object authorization guard in each method body (read for availability, write for execute); no `#[PublicPage]`, CSRF enabled; verify route↔method reachability both ways (ADR-005/016/029).

## 6. Tests

- [x] 6.1 PHPUnit (CI way: php:8.3-cli + OCP stubs) for: both validators (accept/reject matrices incl. the four contract error codes), mapping evaluator (five kinds, HTML-escaped template, semanticRef carries UUID only), atomic rollback on target-create failure (no relation/audit/source mutation), RBAC refusal without escalation, hide-mode response shape, queue park/drain incl. failed-permission on drain, and event emission fields.
- [x] 6.2 Newman collection for the two endpoints (available/unavailable/queued/not-declared/forbidden cases); Playwright e2e for the spec's @e2e flow (handoff action offered → executed → provenance visible both ways → degraded explained state with the provider app disabled).
  - 5 Dec (or-x6), Newman half done: `tests/newman/openregister-semantic-object-handoff.postman_collection.json` (in `run-all.sh` as `semantic-object-handoff`), hermetic, run on Nextcloud 34.0.6 with PostgreSQL 16 against OpenRegister main: 25 requests, 40 assertions, 0 failed. Covers available (provider named), executed (target through the `handoffContract` binding, `handed-off-to` / `originated-from` on both sides, `onSuccess` status), unavailable (hide: 409 `handoff-provider-unavailable`), queued (202 parked, availability `queued`), not declared (404) and forbidden (403 for a reader). The same API was also checked by hand with the provider owned by an app that was then disabled: availability `unavailable`, execute 409.
  - Was open: the Playwright half. No screen in OpenRegister or nextcloud-vue offers a handoff action yet (nothing in `src/` calls `/handoffs`), so "the action offered" has no surface to click.
  - 5 Dec (or-x1), Playwright half done: the object page's Actions menu now reads the availability endpoint and offers each handoff (`src/views/object/objectHandoffs.js`, `ObjectDetails.vue`): available ones as "Hand over to <provider>", a queue-mode one without provider as "Queue for an app that can receive <kind>", a parked one disabled as "Waiting for an app that can receive <kind>"; a hide-mode one without provider is left out. `tests/e2e/ci/semantic-object-handoff.spec.ts` on Nextcloud 34.0.6 with PostgreSQL 16.16 against OpenRegister main 573e6f67: offered with the provider named, executed from the menu (case created, `handed-off-to` / `originated-from` on both objects, request status `handed-off`), provider gone (schema no longer implements the kind) -> action absent and direct execution 409 `handoff-provider-unavailable`, queue-mode entry queued and shown waiting. 4 passed, 8/8 with `--repeat-each 2`.

> 5 Dec (or-04): the semantic-object-handoff delta archives now. All six requirements were already in the canonical spec, which is newer (Oct-Nov edits; this delta dates from the July adoption), so ADDED failed with "already exists". The delta is now MODIFIED with the canonical text: `openspec archive` dry run on a copy says "Specs already in sync; no files changed". 6.2 stays open.
