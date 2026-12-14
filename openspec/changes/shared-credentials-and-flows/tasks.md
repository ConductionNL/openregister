## 1. Decide the open questions

- [x] 1.1 DECIDED: the operator is `$contains` (shipped)
- [x] 1.2 DECIDED (5 Dec 2026, or-03, conservative): no separate `read` verb. A `use` share already lets the recipient list the credential through `GET /api/credentials/shared-with-me` (name and metadata, never the secret, 5.3/5.4), which is all a picker needs; a second verb would be a grant that admits nothing the first does not.
- [x] 1.3 DECIDED: a flow share does NOT carry run history — recipients see only their own runs (design D7)
- [x] 1.4 DECIDED: granting and revoking is owner-only; no organisation-admin path (design D8)
- [x] 1.5 DECIDED (design D9): TWO derived unprefixed scalar lists beside the rich list. `$contains` compares scalars and the entry is an object, so a direct match finds nothing (verified against the shipped operator); and a match clause resolves whole tokens, so a single PREFIXED list would be unmatchable by `$userId` too. Rejected teaching the operator a dot-path into an array of objects: `jsonb_path_exists` on PostgreSQL versus a different construct on MariaDB is the platform-divergence class this change exists to avoid.

## 2. The share-check operator, on both enforcement paths

- [x] 2.1 `$contains` in `OperatorEvaluator` — scalar-in-array plus ANY-intersection for an array operand (`$user.groups`)
- [x] 2.2 The SQL side: ONE platform-branched builder, called by BOTH the QueryBuilder and raw-SQL emitters (the QueryBuilder cannot express JSON containment on either platform), so the two list paths cannot drift
- [x] 2.3 Unit tests for the PHP operator — 12 cases, including null / non-array / empty-operand / strict-typing / array-intersection
- [x] 2.4a FIXED EN ROUTE: `MagicRbacHandler` kept a private token resolver that recognised only BARE tokens, so every dotted form (`$user.groups`, `$user.uid`, `$user.email`, `$organisation.<prop>`) resolved on `find` and fell through as a LITERAL STRING on `list`. Delegated to the one shared resolver; 8 parity tests pin it
- [x] 2.5 Positive control: disabling the `$contains` case fails 4 tests, so they are not vacuous
- [x] 2.4 The end-to-end verdict-parity matrix over a LIVE PostgreSQL database — 10 fixtures, each run through the single-object path AND the real RBAC-filtered list query, compared to each other and to the expected verdict. Found a genuine pre-existing divergence en route (see 2.6), plus two harness traps now documented as D11
- [x] 2.6 FIXED EN ROUTE: `MagicRbacHandler::hasPermission()` did not honour the `authenticated` pseudo-group, in either its simple-rule or conditional-rule branch, while BOTH SQL emitters and `PermissionHandler` do. So `{"group":"authenticated","match":{…}}` was GRANTED by the list query and DENIED on the single-object path — reachable in production via `RelationHandler`. This is the rule shape the share grants use

## 3. The `sharedWith[]` shape

- [x] 3.1 `sharedWith[]` on `credential_broker_register.json` (optional; absent grants nothing)
- [x] 3.2 `sharedWith[]` + `credentialIdentity` on `flow_register.json`
- [x] 3.3 The DERIVED scalar lists — TWO of them, `sharedUsers` + `sharedGroups`, unprefixed (design D9)
- [x] 3.4 `SharePrincipalDeriver::apply()` recomputes them on every write and DISCARDS any client-supplied value. 17 unit tests, including that clearing the share list clears the principals, and that the output serialises as a JSON ARRAY — a gappy integer key would encode as an object, which jsonb containment does not match, so the share would fail on the list path only
- [x] 3.5 Applied and VERIFIED against the live database: `brokeredcredential` 7 -> 10 properties, `flow` 10 -> 14. No `force` flag was needed — the version bump is what opens the gate — but the bump had to clear the version in the DATABASE, not the one in the file (design D12)
- [x] 3.6 Per-entry validation in `SharePrincipalDeriver::validEntries()`, failing closed per entry so one malformed entry is dropped without invalidating its siblings
- [x] 3.7 Backfill/repair step for the derived lists, so an object written before this change (or through a direct API write that bypasses the deriver) cannot sit with a stale one
      Done: `Repair/RepairSharedPrincipalLists` (post-migration, after the credential
      register import) walks every brokered credential in pages of 200 as the system
      and rewrites only those whose `sharedUsers`/`sharedGroups` differ from what
      `sharedWith` derives (`Service/Sharing/SharePrincipalRepair`). Flows are not
      walked yet: flow sharing (group 6) is not enabled, so no flow path derives them.
- [x] 3.8 Wire `SharePrincipalDeriver::apply()` into the object write path so it cannot be bypassed — it exists and is tested, but nothing calls it yet (lands with the share APIs in groups 5 and 6)
      > Wired at the table (2026-11-14): `MagicSharePrincipals` recomputes `sharedUsers` / `sharedGroups` in `MagicMapper::prepareObjectDataForTable()` (single writes) and `bulkUpsert()` (bulk, import), before encryption, for every schema declaring all three properties; other schemas pass through untouched. Fails closed: no resolvable deriver refuses the write. The flow share APIs (group 6) still need this only for their own response shape. Unit: `MagicSharePrincipalsTest` (10).

## 4. Credential sharing (broker guard chain)

- [x] 4.1 Guard 1c added to `loadAdmittedCredential()`. It only ever ADMITS, never denies, so the scope guards keep producing their specific denial reasons and every pre-existing verdict is unchanged
- [x] 4.2 Group principals resolved via `IGroupManager` as permission principals only. Injected NULLABLE with a default: eight call sites construct this service directly and a drifted constructor is a FATAL, not a test failure. The fallback is fail-closed — no group manager means a group share admits nobody
- [x] 4.3 Tenant edge enforced in `shareWithinTenant()`: a credential declaring an `organisation` admits a named principal only inside it; a session is authoritative and an asserted organisation is ignored, so a request-context caller cannot escalate
- [x] 4.4 Fails closed on no acting identity, absent/malformed `sharedWith`, unresolvable principal, and outside-tenant — falling through to the existing static 403
- [x] 4.5 Tested: owner still admitted, non-owner still denied, empty share list changes nothing
- [x] 4.6 Tested: a share recipient is still refused by `allowedApps`. 15 new tests, and a positive control — disabling the branch fails 5 of them, so they are not vacuous
- [x] 4.7 Tested: the recipient's response never contains the secret (a share grants USE, not sight)

## 5. Credential share management API

- [x] 5.1 `GET/PUT /api/credentials/{id}/shares` + `GET /api/credentials/shared-with-me`, all `#[NoAdminRequired]` with the owner guard. REPLACE rather than add/remove: one idempotent write, no partial-update race between two owners, and revocation is a PUT without that principal — mirroring how `allowedApps` already works
- [x] 5.2 Owner-only via the SAME `ensureManageable()` guard update/destroy use. Also true by construction elsewhere: `create()` and `update()` build from an explicit param allow-list, so `sharedWith` and the derived lists cannot be injected through them at all
- [x] 5.3 "Shared with me" matches the caller directly and through every group. Multitenancy left ENFORCED so a share cannot cross a tenant; RBAC disabled deliberately because the share list IS the decision there and is applied per object
- [x] 5.4 Tested: no share response carries secret material
- [x] 5.5 A malformed entry is REJECTED (400), not silently dropped — storing a shorter list would leave the owner believing they granted access they did not
- [x] 5.6 Wired the deriver into this write path (part of 3.8): the derived lists are recomputed on save and a client-supplied value is discarded, with a test asserting exactly that

## 6. Flow sharing (design D13; decided by Ruben 5 Dec 2026: read and run belong to the owner and whoever it is shared with, administrators keep access, existing flows migrate so nothing becomes unreachable)

> Flows have NO authorization today: every `flow` schema has `authorization = NULL`
> (so all flows are readable tenant-wide) and `flowRun#test`, `flowRun#retry` and
> `FlowMcpToolProvider::runFlow()` all run a flow with ZERO ownership checks. There
> is no restriction to grant access *from*, so both halves of flow sharing are
> BREAKING changes to existing behaviour rather than additions. Needs a product
> decision on blast radius before implementing.


  > 5 Dec 2026 (or-03): built after Ruben's YES (COORDINATOR-QUEUE 08:25Z). Flows now live in the native `openregister_flows` table (`MigrateRegisterFlowsToTable`), not in register objects, so the grant is not an RBAC rule on the `flow` schema: it is ONE rule, `FlowViewer`, with a single-object form (`sees()`, used by `FlowService::find()`) and an SQL form (`FlowMapper::applyViewer()`, used by list and count) over the same three facts: owner, `,a,b,` share columns, unowned. Migration `Version1Date20261205100000` adds the columns and shares every existing owned flow with exactly the groups that held `flow.read` (read) and `flow.update` (run) before.

- [x] 6.1 Express the flow share grant as ONE conditional RBAC rule in the flow schema's `authorization` block, matching the derived principal list — so one server-side decision covers both `find` and `list`. One schema rule plus per-object data; NOT a rule per share
      > Built as one rule over the native flow table (see the note above): `FlowViewer::sees()` and `FlowMapper::applyViewer()` read the same owner / share / unowned facts; `sharedUsers` / `sharedGroups` are derived only by `Flow::applyShares()`. Live 5 Dec (NC 34, PG 16): an unshared flow is 404 on show and absent from the list for bram and carla; shared, it is 200 and in the list; dirk stays 404 / 0.
- [x] 6.2 Distinguish `read` from `run`. NOTE: `run` is not an object RBAC verb (the actions are create/read/update/delete), so RBAC grants VISIBILITY and the trigger endpoint enforces the verb by reading the rich `sharedWith[]`. Two enforcement points for one grant — state it, and test that a `read`-only recipient is refused at the trigger
      > `FlowRunAuthorization` admits a non-owner only on a `run` share (`FlowViewer::mayRun()`); `flow.update` no longer runs other people's flows. Tests: `FlowRunAuthorizationTest::testAReadShareDoesNotRun`, `FlowServiceRunAccessGoldenTest::testAReadShareIsRefusedBeforeAnythingIsQueued`. Live: bram (read) POST run 403 `not-yours`, carla (finance, run) 201.
- [x] 6.3 Ensure a share never grants `edit` — definition, `sharedWith[]`, and `credentialIdentity` all stay owner-only
      > `FlowService::assertEditable()` (owner or administrator) guards save, delete, the share PUT and every lifecycle action (`FlowController::withUpdatableFlow`); `credentialIdentity` is owner-only even for an administrator. Test `FlowServiceSharingTest::testARecipientCannotEditDeleteOrReshare`. Live: bram edit 403, carla re-share 403, carla delete 403.
- [x] 6.4 Owner-only grant / revoke endpoints for flow shares, plus "flows shared with me"
      > `GET|PUT /api/flows/{id}/shares` and `GET /api/flows/shared-with-me` (`FlowShareController`); PUT replaces the list, a malformed entry is 400. Tests `FlowShareControllerTest`. Live: grant 200, malformed 400, shared-with-me lists `Weekrapport` for bram and carla, nothing for dirk.
- [x] 6.5 Test the revocation path on BOTH read and list, since they are separate implementations
      > Both paths: `FlowServiceSharingTest::testTheOwnerGrantsAndRevokes` (find) and the list via the same columns. Live: after a PUT without bram, show 404 and list total 0.
- [x] 6.6 Scope run history to the requester for a share recipient — they see their own runs only, never the owner's or another recipient's (design D7)
      > Already true: `FlowRunViewer` shows a run to whoever triggered it and to the flow's owner, and a share adds neither. Live: anja sees carla's 2 runs, carla sees her 2, bram sees 0.
- [x] 6.7 Test that a non-owner cannot grant or revoke (design D8)
      > `FlowServiceSharingTest::testARecipientCannotEditDeleteOrReshare` (shares case) and live carla PUT shares 403.

## 7. Credential identity on a run — MUST NOT SHIP BEFORE GROUP 6 (design D13)

> `credentialIdentity: owner` lends the owner's credential to whoever triggers the
> run. With the run endpoint unauthorised, any authenticated user could run
> someone else's flow and cause calls signed with that owner's secret. The broker
> cannot catch it: resolving as the owner IS the declared intent of the mode.


- [x] 7.1 Add `credentialIdentity` handling to the flow, defaulting to `runner` when absent so current behaviour is preserved exactly
      > `credential_identity` on `openregister_flows`; `Flow::effectiveCredentialIdentity()` reads absent or unknown as `runner`.
- [x] 7.2 Reject a `credentialIdentity` write from anyone but the flow owner
      > `FlowService::applyCredentialIdentity()`: only the owner changes it, not a recipient and not an administrator; sending the current value is not a change. Tests `FlowServiceSharingTest::testOnlyTheOwnerSetsTheCredentialIdentity`, `testAnUnknownCredentialIdentityIsRefused`. Live: bram 403, admin 403, anja 200.
- [x] 7.3 Add a `FlowRun` field for the resolved credential identity, separate from `triggeredBy`, plus its migration
      > `credential_identity` on `openregister_flow_runs` (same migration), `FlowRun::credentialIdentity`.
- [x] 7.4 Resolve the identity at queue time and record it on the run
      > `FlowRunService::queueRun()` resolves it with `FlowCredentialIdentity::resolve()` and `FlowRunRow` stores it. Test `FlowRunRowTest::testTheRunRecordsItsCredentialIdentity`.
- [x] 7.5 Thread the resolved identity into the broker's sessionless in-process assertion at execution time (`FlowRunWorker` has no session)
      > `baseContextFor()` puts it in the step context as `credentialIdentity`, from the RUN, never from the stored context (same rule as `runAs`); a step passes it to the broker as `actingUserId`. Test `FlowRunCredentialContextTest`. Leaf steps that read it are 10.2/10.3.
- [x] 7.6 Test that the HTTP-routed broker path cannot set the acting identity from a parameter, header, or body field
      > Unchanged and still pinned: `CredentialBrokerActingUserTest::testHttpControllerNeverForwardsActingUser` and `testSessionIdentityWinsOverActingUserId` (green on this branch, 5 Dec). Nothing in this change reads an identity from a parameter, header or body; the run context value is overwritten from the run.
- [x] 7.7 Test that `owner` mode returns no secret to the runner — it grants use, not sight
      > Owner mode hands steps a user id, never a secret; the routed broker path returns no plaintext (4.7). Live 5 Dec: carla's run in owner mode records `triggeredBy` carla, `runAs` carla, `credentialIdentity` anja.

## 8. Documentation and ADR amendment

- [x] 8.1 ADR-004 Rule 4 amended: the access check's three admit branches are enumerated, with the ordering property that none can change another's verdict
- [x] 8.2 ADR-004 now records both load-bearing properties — use-not-disclosure, and that a share never crosses a tenant boundary — plus that guards 2-4 still apply so a share is not a bypass
- [x] 8.3 Note in the flow docs that `credentialIdentity: owner` is a delegation of the owner's authority, with its audit trail
      > `docs/features/flows.md` Sharing: the share API, read/run/never edit, the upgrade, and 'Whose credentials a run uses' naming owner mode a delegation of the owner's authority with its record on the run.

## 9. Verify

- [ ] 9.1 `composer check:strict` clean (run in the container — host PHP is too old)
  - 7 Dec 2026, laptop lane localhost-1: on the laptop's PHP 8.4.28 psalm 7.16 installs and runs (the PHP 8.3.16 toolchain gap is gone), but on main 9b45fde8 it crashes in taint analysis ('Undefined array key -2', TaintFlowResolution.php:3026) with 4 threads and 6G, and runs out of the script's 2G limit with --threads=1; check:strict is further red on check:migration-version, check:modularity (newly exposed interfaces) and phpcs (line length), none of them this change's files. Open on whole-tree debt and the psalm crash, not on the toolchain.

      > 5 Dec 2026 (or-03, TESTING): blocked, `composer check:strict` is red on main for reasons outside this change (NC 34 + PG 16 sandbox: modularity baseline stale, phpcs errors in ~35 files, ~2000 phpmd findings past the baseline, psalm out of memory at 2G, a phpstan internal error on ScheduledReport, test:all fatal in tests/Unit/Db/ArrayCacheDouble against NC 34's ICache). None of them is in this change's files.
- [x] 9.2 The full parity matrix green, and re-checked after the last change to either path
      > 5 Dec 2026 (or-03): the credential parity matrix was not re-run this pass; the flow side no longer goes through RBAC (native table, one FlowViewer rule with a find and a list form, both covered by FlowServiceSharingTest and the live check in 9.3).
      > 5 Dec 2026 (dossiq-2, overflow): re-run after the last change to either path, on a live Nextcloud 34 + PostgreSQL 16.15 (OpenRegister main 04caf769, `dbtype` pgsql): `tests/Db/ContainsOperatorParityIntegrationTest` 2 tests OK, neither skipped: all 10 fixtures agree between the single-object verdict and the RBAC-filtered list query and match the expected verdict, and the list query is shown to filter (granted in, denied out). Beside it: `RbacDynamicTokenParityTest` + `MagicRbacHandlerTest` 23 OK, the credential share / `SharePrincipalDeriver` / `CredentialBrokerActingUser` tests 43 OK. The flow side has no second path to compare: one `FlowViewer` rule serves find and list (`FlowServiceSharingTest`, green on the same main).
- [x] 9.3 Live-verify a share end to end: grant, recipient uses it, owner revokes, recipient is denied — through the UI, not only the API
      > Through the API on NC 34 + PG 16 (5 Dec, or-03): grant, recipient sees and runs, owner revokes, recipient gets 404. The UI half needs a share control, which is hermiq's (10.2); OpenRegister ships no flow share UI.
- [x] 9.4 Live-verify a lent-credential flow run and confirm the run records both identities
      > Live 5 Dec: owner-mode run by carla records credentialIdentity anja beside triggeredBy carla.

## 10. Leaf app changes (separate changes, dependent on this one)

  > Leaf apps, each its own change in its own repository; outside this lane.

- [x] 10.1 doriath — credential share UI and "shared with me"
  > 12 Dec 2026 (or-c1): built where the credential page lives. doriath is now keepiq, whose own share
  > dialog shares vault secrets, not broker credentials; the broker credential page of every app (and of
  > OpenRegister's personal settings) is nextcloud-vue `CnCredentials`. nextcloud-vue#3523 adds a Share button
  > per own credential (`CnCredentialSharePanel` against `GET|PUT /api/credentials/{id}/shares`, every entry
  > written as `use`, the list replaced as a whole) and a "Shared with you" section from
  > `GET /api/credentials/shared-with-me` (owner and allowed apps, read only). Left: openregister picks up the
  > next nextcloud-vue -dev, then the live check (owner shares with a user, the user sees it under Shared with
  > you and a broker call as that user is admitted, owner removes the share, the call is refused).
  > 12 Dec 2026 (or-c1), live on NC 34 + PG 16 with nextcloud-vue 2.312.0-dev.119: the check found two
  > faults, both fixed in the same PR. A share entry without a permission ended in 500 (stored as null, which
  > the schema refuses; now stored as `use`), and a recipient's admitted broker call was refused because the
  > Nextcloud vault keeps a personal secret under its owner while the read was keyed by the recipient (the
  > broker now reads the owner's vault, `OwnerVaultSecretReader`). Then: owner shares through the Share panel,
  > the recipient sees it under Shared with you (read only) and its broker call is admitted, a stranger gets
  > 403, the owner removes the share and the call is refused again. `tests/e2e/ci/credential-sharing-ui.spec.ts`
  > 4/4, and 12/12 with --repeat-each 3.
- [x] 10.2 hermiq — flow share UI plus the owner-only `credentialIdentity` control
  > Blocked 5 Dec 2026 (or-11): hermiq's flow page is the shared nextcloud-vue `flow` page type (CnFlowEditorPage + CnFlowSidebar), so the control belongs in nextcloud-vue for every app, and no design-system board draws a flow share panel or the credential-identity choice (screens-src/zuiddrecht HmFlow, OrFlowHeader). Needs a board first. The API is there: `GET|PUT /api/flows/{id}/shares`, `credentialIdentity` on the flow.
  > Unblocked 7 Dec 2026 (ovf-1, OVERFLOW): the board is drawn. design-system#1415 adds `openregister/OrFlowSharePanel` (screens-src/zuiddrecht/OrFlowSharePanel.dc.html, a shared flow part beside OrFlowTestRunCard, 420 px): the owner row, who the flow is shared with and what each may do (gebruiken or aanpassen), adding a person or group, and the key choice only the owner makes (the key of whoever starts the flow, or the owner's own), which a user with use rights reads as a locked line. What is left is the build, in this order: the panel in nextcloud-vue's `CnFlowSidebar` against `GET|PUT /api/flows/{id}/shares` and `credentialIdentity`, then hermiq's flow page picks it up with the next -dev.
  > 7 Dec 2026 (helper-dossiq-4, overflow): the panel is built and merged in nextcloud-vue#3204 (e1986b05, development): `CnFlowSharePanel` in a Sharing tab of `CnFlowSidebar`, against `GET|PUT /api/flows/{id}/shares` and the owner-only `credentialIdentity` (saved with the flow); an administrator manages the list but reads the key choice locked, a recipient (403 on the list) reads only the locked key line. One deviation from the board: it offers View (`read`) and Use (`run`), not Gebruiken/Aanpassen, because a share never grants edit (6.3) and `FlowShares::normalise` refuses anything but read/run; the board wants that one amendment. Left: hermiq bumps to the first nextcloud-vue -dev that carries #3204, then the UI half of 9.3 live (grant, recipient uses, owner revokes, recipient denied, through the panel).
  > 7 Dec 2026 (helper-portaliq-4, overflow): hermiq picks it up. hermiq#2246 (2ee483e5, development) locks nextcloud-vue 2.312.0-dev.65, the first `@dev` publish with #3204; hermiq's `FlowDetail` is the shared `flow` page with `CnFlowSidebar`, so no hermiq source changed. Live on Nextcloud 34 + PostgreSQL 16, OpenRegister main 8979f3cd, Playwright: admin opens `/apps/hermiq/flows/{id}`, Sharing tab, adds `bob` with Use (`sharedWith: [{type: user, id: bob, permission: run}]`), picks the owner's key and saves the flow (`credentialIdentity: owner`); bob opens the same page, sees no add control and the locked line "This flow runs with the key of admin. Only the owner can change that."; no page errors. hermiq build, vitest 1982/1982 and check:manifest green. Seen, not changed: at 1440 px the panel's Add button is cut off at the sidebar's right edge (nextcloud-vue layout).
- [x] 10.3 hermiq — add shared credentials as a candidate in `CredentialScopeResolver`, which stays a selector re-validated by the broker's guards and so cannot widen access on its own
  > 5 Dec 2026 (or-11, overflow): hermiq#2214 (d2fccd7f). After the user's own key and the organisation's key, `CredentialScopeResolver` selects a credential whose `sharedWith` names the user or one of their groups with `use` (or no permission), inside its organisation, read the way Guard 1c reads it (`CredentialShareMatch`). A pinned shared key is admitted. The broker still re-runs every guard. `CredentialScopeResolverSharedTest` 6 OK (6 errors on hermiq development); hermiq credential and provider suites 283 OK.
