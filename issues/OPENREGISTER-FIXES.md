# OpenRegister fixes: lane work list

> **Rule (Ruben, 10 Dec): `Fixes #n` only for issues opened by rubenvdlinde. For anyone else's issue write `Refs #n` and comment when the fix lands; the author closes it. See APP-LANE.md.**


From the triage of 669 open issues (see openregister-triage.md). Each batch below is one PR-sized unit for a lane, base `main`. Security first, then data loss, then bugs, chores and features. Rows marked FIX? need the live check in their approach column before any code is written.

Not planned here: #4241 is fixed in WilcoLouwerse's PR #9974, #11364 in bbrands02's PRs #11110/#11109 (we do not merge other developers' PRs and build nothing competing). #1955 is in Ruben's own PR #11461. DECISION rows wait for Ruben and are listed in the triage file.

## 1. RBAC fail-open on object read/write paths [security]

- #1954 (FIX): [HIGH] RBAC fail-open: hasPermission grants when object data absent. In MagicRbacHandler::conditionalRuleMatches (and the PermissionHandler twin) return false when a match block exists and objectData is null; for create, pass the incoming data as objectData; audit hasPermission callers that rely on the grant. Size M, with unit tests
- #5144 (FIX): Bulk save: a row whose schema cannot be loaded skips the property safeguard. In the row safeguard, when a row names a schema that cannot be loaded and RBAC applies, refuse the row (same message as schemalessRowRefusal). S.
- #4074 (FIX): A self-loop lifecycle transition runs no guard, no authorization list and no action. In LifecycleValidationListener::validate, treat an edit for which edits->namesTransition() is true as a transition and evaluate authorization, condition and requires; add a test for succeeded->succeeded. S.

## 2. Cross-tenant and cross-caller read leaks [security]

- #1534 (FIX): Tighten LinkedEntityService cross-tenant scan: per-row access check + caller scoping + audit log. In LinkedEntityService::scanMagicTables keep schema discovery unscoped but drop every schema/object the caller cannot read (PermissionHandler read check per schema, RBAC-filtered magic query per row), and log cross-tenant hits; unit-test a non-reader gets nothing. Size M
- #4926 (FIX): fix(object-actions): the selection route lists the actions of a schema the caller cannot read. In selection(), refuse 404 unless the caller may read the schema (PermissionHandler hasPermission read on the schema/register, as the object list does); test with a default-closed schema. S.
- #4705 (FIX): Facet labels: the distributed label cache is shared across callers and bypasses the per-caller read check. Scope the distributed key by caller (uid + active org) or always pass cached labels through CacheHandler::visibleNames() before use; add a test with two callers of different read rights. S.
- #5140 (FIX?): Aggregations return explicit-reveal property values unmasked as group keys. Live: aggregate with group-by on an explicit-reveal property as admin and non-admin; expect refusal or masked keys. If raw, call ExplicitReveal::isExplicit in AggregationRunner::assertFieldsAreReadable and refuse. S.

## 3. Credential broker hardening [security]

- #2718 (FIX): Credential broker: sessionBrokerRequest trusts a body-supplied appId (Guard 2 self-asserted); sessionless personal-scope read falls back to system namespace. Bind the calling app server-side: mint a per-app session nonce at page boot (initial state) and verify it in sessionBrokerRequest instead of trusting body appId; also make the sessionless personal-scope read fail closed instead of falling back to the system namespace. Files: CredentialController, CredentialBrokerService. Size M.
- #4653 (FIX): Credential broker: allow-rules match a query-truncated path, while the outbound call uses the raw path. Build the outbound URL from the same canonical form that was matched (decoded path re-encoded + query appended separately), and reject %3F/%2F-encoded separators and dot-segments anywhere in the raw path. S.
- #4652 (FIX): Credential broker: a successful brokered call leaves no record, although the spec promises "an audit of every use". Record every brokered use (credential id, app id, acting user, method, matched rule, status code; never the secret) in the audit trail or a broker-use log, and dispatch an event. S.

## 4. Default-closed authorization for registers (Ruben's PR #11461 in flight for #1955; #2011 is cross-repo) [security]

- #1955 (FIX): [MEDIUM] Object write path is default-open (anonymous/any-user create & update). Finish openspec change rbac-default-authenticated via Ruben's PR #11461 (needs the *_register.json authorization sweep #2011 first); close after merge. Size M
- #2011 (FIX): wave-12 follow-up: fleet sweep of *_register.json to add authorization blocks ahead of default-closed flip. Script a fleet sweep: list every *_register.json schema without an authorization block per app and open one PR per app adding explicit blocks; then flip the default. Size L (cross-repo)
- #5142 (FIX): Destruction-list register and schema ship without authorization (default-open). Add an authorization block to the destructionList schema and the register (read/create/update limited to admin + records-manager group), and a repair step updating existing instances. S.

## 5. Doelbinding purpose guard on the remaining object endpoints [security]

- #3976 (FIX): Doelbinding rollout: the purpose guard covers 3 of 30 object endpoints. Audit each read endpoint listed in the issue against refuseUnboundPurpose/PurposeBoundTables, add the guard on the resolution step (or move enforcement into the MagicMapper read path so every controller inherits it), with one test per endpoint. M.

## 6. API key / JWT authorization wiring [security]

- #4042 (FIX): An outside system cannot get an API key limited to what it may do, because the scoped key check never runs. Wire consumer API-key/JWT authentication into the request path (middleware or an NC auth backend for /api routes) that calls authorizeApiKey/authorizeJwt and binds the grant ceiling; or delete the dead path. M. Related: #4004.

## 7. Per-user rate limits (Files) and SMS/WhatsApp send limits [security]

- #11361 (FIX): Signed-in users share an IP-based rate limit on most FilesController methods. Add a finite #[UserRateLimit] to every FilesController method that has only #[AnonRateLimit] (as ObjectsController did for BUG-RATE-1), and extend FileAddingPostureTest to all methods; then sweep other UI-called controllers. S.
- #5147 (FIX): Residual risks from the deleted IDOR triage note have no tracking issue. Add #[UserRateLimit] (or a per-user quota in the dispatch service) to smsSend/whatsappSend, or restrict them to a configured sender group; file privately if exploitable. S.

## 8. Accepted #3477 review findings (party-link tenant scope, legal hold on cascade erasure, concept delete guard) [security]

- #3975 (EPIC): Accepted findings from the #3477 review — carry to the next beta. Split into 3 child issues: party-link tenant scope (S, security), legal hold on cascade erasure (S, data-loss: load the entity in cascadeRefusal and ask hasActiveLegalHold), concept guard fail-closed with a named refusal (S). Re-read the full body for items 3-8 (truncated in the download).

## 9. Example sets and draft deletes that destroy data [data-loss]

- #4706 (FIX): Example sets: remove deletes the set's organisation without checking whether objects outside the set use it. Before deleting, count objects in the organisation outside the set's record (cross-table query on _organisation over the register's magic tables); if any, keep the organisation and name it in 'left'. M.
- #4665 (FIX?): Bulk delete ignores every draft rule: others' drafts deleted, soft-deleted, no `draft.removed`. Live: bulk-delete your own draft and someone else's; expect the other refused, yours hard-deleted with a draft.removed audit entry; if soft-deleted, route drafts in deleteObjects through DeleteObject's draft path.

## 10. Data-loss live checks (verify first, then fix) [data-loss]

- #2492 (FIX?): A tombstoned uuid wedges the next object (uuid index has no soft-delete predicate); permanent: true observed failing once on a RESUMED run. On a live instance: run a flow delete node with permanent:true on a resumed run, check whether `Permanent deletion requested` is logged and what type `permanent` has when it reaches permanenceOf(); then loosen permanenceOf to a bool cast of true/'true'/1 and add a test.
- #3312 (FIX?): Object create skips required-property validation that every later update enforces. On a live instance: create an object of a schema with a required property (a) via POST /api/objects and (b) via a flow object-write node, both omitting the property; both must return 400. If (b) stores it, make ObjectWriteNode's create path validate like update.
- #3673 (FIX?): A create response echoes a property the schema drops, so the caller is told a write succeeded that did not. Live: POST an object with an undeclared property, compare 201 body vs fresh GET; if echoed, render the create response from the persisted entity (SaveObject result) or report dropped keys in a header/@self.dropped. S.
- #4477 (FIX?): Translatable property is wrapped again on every partial update (`{"nl":"{\"nl\":\"X\"}"}`). Live: PATCH one other field of a Pipelinq lead with a translatable title, read the title column; if it becomes {"nl":"{\"nl\":...}"}, decode string-encoded maps in normalizeTranslationsForSave before wrapping (S) and add a repair step for already double-wrapped values.
- #3985 (FIX?): configuration.linkedTypes and tmloDefaults are dropped on import while the import answers Import successful. Live: re-import dossiq's register, read schema 'case' configuration, confirm linkedTypes + tmloDefaults stored; if linkedTypes ids are dropped (app not in registry at import time), surface droppedKeys as import warnings.

## 11. Delete semantics: soft delete fires update events, delete notifications never fire [data-loss]

- #4299 (FIX): Soft delete fires update events (not delete events), leaves the object folder behind and audits no content. Dispatch ObjectDeletedEvent (flagged soft) after softDelete via ObjectEventGate; keep the folder until purge but record that; include the pre-delete data snapshot in the delete audit entry. M. Coordinate with #4054.
- #4054 (FIX): Notifications on record delete never fire: the notification listener is not registered for deletes. Register ObjectDeletedEvent for AnnotationNotificationListener and add a 'deleted' trigger branch (render from the pre-delete object), or reject trigger.type deleted in NotificationAnnotationValidator so it cannot save silently. S.

## 12. Install/enable/update on PostgreSQL, MySQL, SQLite [bug]

- #562 (FIX): Database error when running migration. Guard cleanupTableDuplicates() with $this->connection->tableExists() and skip when the organisation column is absent; then verify an upgrade from 0.2.6 on PostgreSQL 15 succeeds. Size S
- #2727 (FIX): cannot enable openregister due to SQLSTATE[42000]. Drop the setDefault('{}') on the JSON column (keep notnull false; the entity already defaults to []/{} in PHP) in that migration, so fresh MySQL installs pass; add a MySQL install leg check. Size S.
- #4311 (FIX): [BUG] Unable to enable OpenRegister 2.1.0 on nextcloud with MySQL DB 8.4.11. Drop the default (notnull false, null default) on JSON/TEXT columns in those migrations and in any later ones; fill [] in code. Test install on MySQL 8.4. S.
- #4259 (FIX): On SQLite, magic tables declare JSON columns, and every later app migration on the instance fails. In MagicColumnSql::platformType return TEXT on SQLite (detect SqlitePlatform as MagicMapper.php:9996 does). S.
- #959 (FIX?): App "Open Register" fails to enable on PostgreSQL due to invalid JSON index. On a fresh PostgreSQL 17 + NC32 instance, install the current release (occ app:enable openregister) and check it enables without 'data type json has no default operator class for access method btree'; if it fails, the log names the index to drop
- #11363 (FIX): Updating through Nextcloud's own updater fails when a release adds a repair step that needs a newly registered service. Make repair steps and migrations construct new-version-only dependencies themselves (e.g. new ClassAliasMap(ClassAliasMap::ENTRIES)) or resolve them lazily with a fallback, and add a test that every repair step resolves with only the previous release's registrations. M.
- #3452 (FIX): A repair step's descriptor version is a hand-maintained duplicate, and three of nine have drifted. Drop the REGISTER_VERSION constants and read info.version from the descriptor JSON in the shared repair base before calling importFromApp(); add a unit test that walks lib/Repair and fails on any constant/descriptor mismatch. Size S-M.
- #2724 (FIX?): DI construction failure in a controller returns HTTP 200 + 0-byte body instead of 500. On a live instance, make a controller dependency unresolvable (e.g. remove a bound interface) and GET its route: if the response is 200 with 0 bytes, reproduce on a vanilla NC app to decide whether it is a Nextcloud core bug (report upstream) or ours.

## 13. Search correctness [bug]

- #3676 (FIX): _order on a dotted _extend path is silently ignored, and the caller cannot tell. MagicSearchHandler::applySorting: either order on the related row via the RelatedRowFilter join (JSON path on the referenced table) or refuse dotted keys with a 400 / report them as ignored like the EncryptedOrderRefusal pattern. M (S for refusal only).
- #4038 (FIX): Chunk arm of _content_search ignores dictionary rewrite and history narrowing. Pass the expanded _search and the history-narrowed id set into ContentSearchWidening and have ContentSearchHandler::widen restrict chunk hits to those ids. S.
- #4164 (FIX): Non-Latin text: search ignores capitalised Cyrillic, and translatable values over ~40 Cyrillic characters cannot be saved. Replace strtolower with mb_strtolower on search terms in MagicSearchHandler/MagicFacetHandler/HyperFacetHandler/ObjectSource providers/ContactMatchingService; json_encode complex values with JSON_UNESCAPED_UNICODE in MagicMapper and MagicBulkHandler. S, test with a Cyrillic title.
- #9616 (FIX): Array, tmlo and related-row filters fail on MariaDB/MySQL with PostgreSQL-only SQL. Give the tmlo filter a MariaDB branch (JSON_UNQUOTE(JSON_EXTRACT(_tmlo, '$.field'))) and quote related-row aliases/columns via the query builder; run the dossiq tab-count probes on MariaDB. S.
- #2060 (FIX): Unified Search: register-i18n titles render as raw JSON, and manifest deepLinks are not applied to resourceUrl. In ObjectSearchResultFormatter::titleOf resolve register-i18n values (array or JSON-encoded map) to the request language, fallback base language, en, first non-empty; reuse TranslationHandler's resolver. Size S
- #2591 (FIX): GraphQL: a root field resolves a schema by NAME across all registers, silently returning another app's data. Detect slug collisions in the GraphQL schema generator and qualify colliding root fields with the register slug (e.g. hrmq_employee) or add a required `register` argument; add a generator test with two same-slug schemas. Size M.
- #4039 (FIX): Facets only describe the metadata arm of _content_search. Compute facets over the union id set (metadata arm + chunk-arm ids) after widening; add a test that a chunk-only hit appears in @self.schema facet counts. M.

## 14. Objects API and magic mapper [bug]

- #2426 (FIX): findAll() documents top-level 'register'/'schema' config keys it never reads — callers get a silent empty result (11 sites found in one app). In ObjectService::scalarFilter fall back to top-level $config['register'/'schema'] (so documented callers work) and correct both docblocks; unit test in ObjectServiceTest. Size S.
- #2434 (FIX): getMapper() silently discards a slug register/schema and returns an UNCONSTRAINED adapter. In getMapper(), keep the 'objectEntity' type-hint escape but resolve other slugs via RegisterMapper/SchemaMapper find() (or throw on an unknown slug); unit test both spellings. Size S.
- #2726 (FIX): Magic tables: hardcoded DECIMAL(10,2) for number properties and VARCHAR(255) _name mirror break large real-world data. Truncate the `_name` mirror to 255 characters (mb_substr) where it is hydrated, or widen it to TEXT with a prefix index; add a test with a 300-character title. Size S.
- #3593 (FIX): A knowably ambiguous business identifier answers a bare 500, naming neither row. ObjectsController::ambiguousIdentifierResponse + catch sites: carry the matched uuids (MagicMapper findInRegisterSchemaTable can return them, filtered by the caller's read right) in the 409 body. S. Or close as dup of #3590 if naming rows is not wanted.
- #2701 (FIX?): MagicMapper::findAcrossAllMagicTables crashes with getUuid() on null when a create-listener does a synchronous find() right after insert. On a live instance: create an object in a schema with a synchronous ObjectCreatedEvent listener that calls ObjectService::find(uuid) without register/schema (e.g. filinq EnrichmentRunner) and check for `getUuid() on null`; if it reproduces, null-guard the resolved row in findAcrossAllSources and return DoesNotExist.
- #2509 (FIX?): Named arguments to magic setters: 0 confirmed left, 106 receivers still unresolved. Re-run the per-receiver audit script from #2506 on main; fix any confirmed `->setX(x: ...)` on magic-only setters and add a PHPStan rule or gate so new ones fail.
- #4598 (FIX?): Creating an object fails with lifecycle-invalid-value when the body has an empty file property. Live: schema with x-openregister-lifecycle (field status, initial Draft) and a type:file property; POST without status and with the file key empty/null; if 422 lifecycle-invalid-value, make the initial-state listener apply the initial when the field is absent regardless of other empty keys. S.

## 15. MCP endpoint [bug]

- #4478 (FIX): MCP: expired session answers HTTP 200 instead of 404, and sessions expire 1 h after `initialize` even when active. Return HTTP 404 for an unknown/expired Mcp-Session-Id (per Streamable HTTP), and refresh the session TTL on each valid request in validateSession(). S.
- #4479 (FIX): MCP: schema-derived `_search` tool with no declared filters emits `filters.properties: []` (array) — clients reject the tool. Return new stdClass() (or (object)[]) from filterProperties when empty, also for the default branch at :872; test tools/list JSON for a schema without filters. S.
- #4374 (FIX): MCP endpoint accepts Basic auth only (`@CORS`), so OAuth 2.1 clients (claude.ai, ChatGPT connectors) cannot connect. Add a non-CORS MCP route (or drop @CORS and handle CORS headers in the controller) that accepts Bearer tokens from Nextcloud's oauth2/user_oidc, plus /.well-known/oauth-protected-resource metadata. M.

## 16. Notifications, i18n and l10n [bug]

- #4300 (FIX): Annotation notifications: recipient without a personal language gets Dutch; no l10n fallback for templates, "Open in %s." and action labels. Resolve the recipient language via IFactory::getUserLanguage($user) (honours force_language/default_language), and fall back to l10n-translated strings for 'Open in %s.' and action labels when a template lacks the language. S.
- #1904 (FIX): i18n: backend listener/handler error messages are hardcoded English (not via IL10N). Route user-facing 4xx exception messages through IL10N in lib/Listener and lib/Service/Object handlers (or return error codes the frontend translates); add nl l10n keys. Size L, batch per area
- #3093 (FIX): l10n(is): 33 recorded corrections were never applied — Register and File are both "Skrá". Run the l10n apply pipeline (`npm run l10n:apply`) for `is` so the recorded corrections land in l10n/is.json/is.js, then re-run tests/l10n/check-l10n-parity.js. Size S.
- #4475 (FIX): The unsubscribe line in external mail has no Dutch translation. Add the Dutch strings (and the send-email step help/validation strings from #4367) to l10n/nl.json + nl.js. S.

## 17. Flow engine [bug]

- #3287 (FIX): Flow engine: contributed nodes get no runAs scoping, no template rendering, and edge-level conditions import silently. Render contributed-node config values against the run item before execute() in RegistryStepDispatcher, or pass FlowValueTemplate through the node context; add a test with a '{{ case.assignee }}' config value. Size M.
- #3575 (FIX): Task: a migration cannot carry completedAt, and flow-task-entity cites a defect dossiq already fixed. In TaskBuilder, accept completedAt only on the trusted import() path (not HTTP create) and set completed_at; add a test. Check flow-tasks spec for the stale dossiq defect citation and remove it. Size S.
- #2159 (FIX): openregister.runFlow: no parameter channel and no ADR-063 hints. Add an optional 'parameters' object to the runFlow input schema, validate it against the flow's declared action inputs (ActionInputsNode) and pass it as run input. Size S
- #2163 (FIX): Flow nodes cannot see their step id or onError policy — execute() receives step['config'], not the step. Add stepId and onError to the node context in RegistryStepDispatcher/FlowNodeCall so nodes can name the failing step and choose per-item error items under onError: continue. Size S
- #2905 (FIX?): Federation install stores an imported flow ownerless, so no read path can ever see it; register-authored flows cannot be bundled. On a live instance: author a flow as a register object, call POST /api/federated-config/bundle with its uuid in flowIds and check it appears in the bundle; then install the bundle and GET /api/flows to confirm the installed uuid is visible.

## 18. TMLO / archiving [bug]

- #11038 (FIX): `/api/tmlo/*` answers 422 for an object whose archival data is only in `retention`. Let hasTmlo accept an object whose retention block carries archival data (or drop the guard and let MdtoSourceReader decide), same for the other /api/tmlo/* paths; test with a retention-only object. S.
- #11039 (FIX): Let an app add supplement elements to the MDTO that `MdtoXmlGenerator` writes. Add a typed event (e.g. MdtoInformatieobjectSupplementEvent) dispatched per object that lets an app add XSD-valid informatieobject elements (aggregatieniveau, omschrijving, taal, dekkingInTijd, beperkingGebruik, betrokkene), validated against the vendored XSD. M.
- #3552 (FIX): Let a schema name the property its destruction date comes from. Add an optional `actionDateProperty` to x-openregister-archival: when set and the object carries a valid date there, RetentionEvaluator uses it as the action date instead of computing one; spec it in archival-annotation-vocabulary first. Size M.
- #2030 (FIX): Add per-object archival-category (classificatie) write endpoint. Add a guarded PUT /api/archival/objects/{id}/classification in ArchivalController that sets retention.classificatie (selectielijst resultaat), validates it against SelectielijstReference, writes an audit row and recomputes the nomination; RBAC = archivist role. Size M
- #4048 (FIX): Records managers cannot approve destruction, place a legal hold, hand over to the e-Depot or collect exports without calling the API. Add manifest pages (config over nc-vue widgets) for destruction lists with approve action, legal holds, and transfer lists, driving the existing RetentionController/transfer routes. M. Coordinate with #4228/#11052 (archiving owned by openregister).
- #2743 (FIX?): Retention engine: disposition dispatch + selective anonymisation with audit-hash preservation. On a live instance: give a schema a retention rule with disposition anonymise, let an object expire, run the retention job, and check the object is anonymised (not deleted) and `verifyChain()` still reports valid.

## 19. Integrations (dbal-source, endpoints, link routes) [bug]

- #2157 (FIX): dbal-source: single-object GET with non-numeric id against integer-pk table returns 502 instead of 404. In DbalObjectSourceProvider::findObject return null (404) when every id column is integer-typed and the id is not ctype_digit, before querying; optionally fall back to objectNameField/slug column. Size S, unit test
- #2181 (FIX): dbal-source detail view surfaces junction-table back-references (*_via_*) as user-visible fields. Mark synthesised inverse properties (e.g. objectConfiguration.handling related-object + an x-openregister inverse flag) and have the detail Data card skip them / render them in a relations section; do not use visible:false (hides everywhere). Size S-M
- #1851 (FIX): EndpointService: implement placeholder execute*Endpoint dispatchers (View/Register/Schema/Webhook). Implement the four dispatchers in lib/Service/EndpointService.php (view via view search, register/schema via ObjectService query, webhook via WebhookService delivery), or reject those target types at endpoint create with 422 until built. Size M
- #1535 (FIX): Deprecate legacy linkedEntity#reverseLookup route (underscore-prefixed _{type}). Since the mail sidebar ships inside OR (same version), drop the legacy route at routes.php:1345 and the linkedEntity#reverseLookup controller method plus its tests; note it in the changelog. Size S
- #2454 (FIX): Four integration providers have no JS face — brp-haalcentraal, kvk, message-dispatch, opencorporates advertise tabs that never mount. Add JS integration registrations for brp-haalcentraal and message-dispatch in src/main.js (same shape as kvk at :82), or stop advertising them as leaf faces; re-run gate-24. Size S.
- #1414 (FIX?): events#index + contacts#index return 500 — caught by 2026-05-01 Playwright smoke. On a dev instance GET /api/objects/{register}/{schema}/{id}/events and /contacts for a real object, as admin and as a user without a calendar/addressbook; expect 200 or a graceful empty list, fix the controller if 500
- #1913 (FIX?): TimeTrackerLinkService: link returns 404 for an existing client. On a live instance with TimeManager: create a client as admin, POST /api/objects/{r}/{s}/{id}/time-tracker {entryType:client,id:<uuid>} and check 201 vs 404; if 404, log the resolved table name from fetchByUuid
- #1867 (FIX?): External integrations (xwiki/openproject) need a configured OpenConnector source for full E2E. On a live instance with integriq: configure xwiki and openproject sources (docs/Integrations/xwiki-openconnector-source.yaml) and check browse + link + create from the leaves; if green, add a mock-upstream E2E

## 20. Credentials and keepiq migration (4517 lands in nextcloud-vue) [bug]

- #4010 (FIX): vault→keepiq lazy migration only runs in a user session, so background jobs fail closed on a never-opened credential. The vault is user-scoped so a cron cannot migrate it; return a distinct refusal code (credential-not-migrated, names the owner) and add an admin view/notification listing un-migrated credentials so owners open them once. S.
- #4517 (FIX): The personal credential wallet creates credentials no app may use and offers no way to allow one. In nextcloud-vue CnCredentials render the allowed-apps picker in the personal scope too (create form and per-credential), then bump nc-vue in openregister. S-M (nextcloud-vue repo).
- #4008 (FIX): Credential broker: no provider describes key material an app reads back to sign with (integriq S/MIME mints under generic-apikey). Add a generic 'signing-key' / 'keypair' provider entry (fields: privateKey PEM, certificate, passphrase; no outbound auth scheme) to credential-providers.json and let the broker resolve it for local use by the owning app. S.
- #4009 (FIX): Credential broker flattens a multi-field keepiq secret to one string, blocking secret-request-driven source configuration. Add a structured read (array of named fields) to CredentialStore/DoriathCredentialStore and the broker, keeping get() for single secrets; JSON-encode on put only as transport. M.

## 21. Performance [bug]

- #10010 (FIX): Dashboard takes 10+ seconds on many schemas and shows 0 while loading. Compute register/schema stats with the grouped queries (MagicStatisticsHandler/AuditTrailMapper getStatisticsGroupedBySchema) in one pass, and show a loading state instead of 0 in the tiles. M.
- #5141 (FIX): ReferencedCalculationListener re-saves dependent objects inline in the user's write. Always queue the recompute (CalculationRecomputeQueue) instead of re-saving inline, or lower the sync limit to a small number and queue the rest; suppress webhooks/flow triggers for materialisation-only saves. M.

## 22. Schema validation [bug]

- #2579 (FIX): getSchemaObject() drops every JSON Schema composition keyword, so no leaf app can express a conditional-required or a discriminated union. In Schema::getSchemaObject() copy the non-parent-reference composition keywords (inline allOf/oneOf/anyOf subschemas and if/then/else) into the validator object, leaving parent-reference allOf entries to SchemaComposition; add ValidateObject tests for conditional-required and a discriminated union. Size M.
- #2168 (FIX): ANNOTATION_VOCABULARY drops silently — same defect has recurred 4 times; add a usage-derived guard. Add a unit test that greps lib/ for 'x-openregister-[a-z-]+' configuration reads and fails when a read key is missing from AnnotationVocabulary::KEYS (allowlist for non-config uses). Size S
- #1628 (FIX): Implement: Datetime Input Handling. Finish the remaining requirements of openspec/specs/datetime-input-handling (check which write/bulk/search paths still bypass DateTimeNormalizer with grep for `new DateTime(` / `new \DateTimeImmutable(` on user input), then set status done and close. Size S-M

## 23. UI [bug]

- #2412 (FIX): Features tab always renders the empty state: docs/features.json is generated at build time but never reaches the UI. Provide 'features_roadmap_features' from ShellBootReads (read docs/features.json at runtime) or import docs/features.json in the roadmap view at build time; add a unit test. Size S.
- #1922 (FIX): Adopt Documentation links in widget/page Actions menus (nc-vue#447). Pass :documentation-url on CnWidgetWrapper / CnDashboardPage / CnIndexPage surfaces pointing at openregister.conduction.nl pages (ideally from src/manifest.json). Size S
- #4052 (FIX): A Thematiq house style cannot be published, trusted or installed from any screen, because no page drives the federated config routes. Add a 'shared configurations' page (publish / browse peers / install, honouring trust) over the federated config routes, generic per shareable type; thematiq's type then appears there. M.
- #774 (FIX?): Frontend: trying to retrieve deleted object after deletion. On a live instance delete an object from the object list and detail page with devtools open; if a GET on the deleted id (404) follows the DELETE, fix the post-delete navigation; otherwise close
- #2722 (FIX?): Object detail/edit modal cosmetic issues on virtual (object-source) schemas. On a live instance with a virtual (object-source) schema, open the detail/edit modal of a row with an integer relation (applicant_id: 1): check it renders as a number/link, not "1/1/1970", and that the console has no `reading 'validation'` TypeError.
- #2942 (FIX?): #/schemas/:id renders the dashboard instead of the schema detail. On a live instance navigate to #/schemas/1 and confirm SchemaDetails renders (not the dashboard); if it still falls back, check the manifest router's custom-component registration for SchemaDetails.
- #3670 (FIX?): TaskInboxService: subject is null for every task, so the Subject column is dark. Live: seed a dossiq case with a task, GET the task inbox, assert task.subject names the case; if null, check whether TaskInboxService gets its object service injected (objects===null path).

## 24. Multitenancy live checks [bug]

- #976 (FIX?): fix: App setup should assign registers to the default organisation. On a dev instance, set a register's organisation to a non-existent UUID and call /api/objects/{register}/{schema}; if 500, make the import fall back to the default organisation and the filter tolerate unknown orgs
- #2094 (FIX?): saasMode:true — cross-org RBAC denial on internal schema reads (DocuDesk 'Document Template') despite adminOverride:true. On a live instance: occ config:app:set openregister multitenancy --value='{"saasMode":true,"adminOverride":true}', create a filinq template in org B, as admin in org A POST /apps/docudesk/api/documents/generate; 200 = close, 403 = make PermissionHandler's org check honour adminOverride for admins
- #1472 (FIX?): Support row-level group-membership predicates in schema read rule (groupIn semantics). On a dev instance declare a read rule match {permissions.viewers: {$in: '$user.groups'}} (array field) and list as a non-member and a member; if rows leak or the rule errors, add an array-overlap operator to the SQL emitter in lib/Db/MagicMapper/MagicRbacHandler.php
- #2714 (FIX?): x-property-rbac: no row-conditional match (only field vs. $userId, no allOf combinator). Check on a live instance whether a property `authorization.read` entry with a row condition (match on an object field value plus a group) expresses scholiq's pupil-dossier-notes case; if yes close pointing at the native dialect, if not add an allOf combinator to ConditionMatcher.

## 25. Ops, CI and dependency chores [chore]

- #2409 (FIX): npm install rewrites 53 dev→prod flags in package-lock.json with no dependency change. Run `npm install --no-audit --no-fund` once on main and commit the normalised package-lock.json in a standalone chore PR so later diffs are clean. Size S.
- #2469 (FIX?): PHPStan cannot run locally: phpstan.neon resolves a path that no ordinary install has. On a fresh `composer install` of main run `./vendor/bin/phpstan analyse -c phpstan.neon lib/Service/Object/DeleteObject.php`; if it still aborts on quality-config/vendor/nextcloud/ocp, fix the path in hydra-gates quality-config/phpstan-base.neon (ConductionNL/.github).
- #2789 (FIX): tsconfig staat op strict: true, maar er is geen typecheck-script — tsc draait nergens. Add `"typecheck": "vue-tsc --noEmit"` (or tsc for .ts only) to package.json and wire it into code-quality.yml; first measure the error count, and if large, start with a baseline so the gate is green on arrival. Size S-M.
- #4474 (FIX): Add richdocuments 10.x and 9.x to the richdocuments contract CI matrix. Add richdocuments 10.x and 9.x (paired with NC 33/32 server images) to the matrix. S.
- #5386 (FIX): docker-compose.demo.yml: add a cron container so background jobs and scheduled flows run. Add a 'cron' service using the same nextcloud image and volumes with entrypoint /cron.sh, and set backgroundjobs_mode=cron in the demo init. S.
- #4043 (FIX): Search cannot run on an external engine any more, but composer still requires elasticsearch. Remove the dependency from composer.json/lock (and the capability row stays 'none' by decision of the removed index tier). S.
- #2745 (FIX): Re-pin ddn/sapp to a tagged release once cross-line matching lands. Tag a release on the Conduction sapp fork once the branch is merged, then re-pin composer.json/composer.lock to that tag. Size S.
- #5146 (FIX): Explicit service factories omit optional dependencies autowiring would supply. Pass appConfig and groupManager into CacheNameScopeSources; re-check ImportHandler (schemaShapeValidator, appManager), WebhookMapper (interceptionCache, lib/Db/IntegrationsMapperRegistrar.php:74) and the rest of the issue's table; add a test that each explicit factory passes every optional constructor dependency. S.
- #1275 (FIX?): PHPUnit workflow gives various errors and gets stuck after 32 percent. Read the latest Code Quality run on main: if the PHPUnit job completes, close; otherwise capture the first erroring test class
- #1276 (FIX?): Newman tests fail on Quality Check. Read the latest Code Quality run on main: if Newman is green, close; otherwise attach the failing collection request

## 26. Docs [chore]

- #180 (FIX): Links in Open Register App beschrijving verwijzen naar 'page not found'. Point the three <documentation> URLs in appinfo/info.xml to https://openregisters.app/docs/... and check the App Store description links; ships with the next release. Size S
- #305 (FIX?): Broken documentation links. Run a link checker (e.g. lychee) over README.md and the deployed openregisters.app; fix any 404 routes in docusaurus/ sidebars. If none fail, close with that evidence
- #1371 (FIX): rapportage: docs for aggregations the WOO + audit-trail templates expect. Add lib/Resources/RapportageSchemas/templates/README.md (or a docs page) pairing each template widget with the x-openregister-aggregations declaration on publication / audit-trail schemas. Size S
- #2877 (FIX): Spec archival-annotation-vocabulary still requires the retired OCA\OpenRegister\Cron\ArchivalRetentionTask. Amend the spec requirement at :240-242 (and the mentions at :79,:91) to the BackgroundJob namespace and `<job>` element. Size S.

## 27. Test and quality debt (weekly debt sweep, not feature lanes) [chore]

- #1501 (FIX): AI companion: end-to-end Playwright test against opencatalogi (non-decidesk pilot). Add a Playwright e2e spec (in opencatalogi or OR tests/e2e) that opens the chat companion on a publication page and asserts a tool_call/tool_result round-trip; needs an LLM stub or a live model in CI. Size M
- #1546 (FIX): Implement: API Integration Test Coverage to 100%. Wire the Newman + PCOV coverage run into the nightly workflow (not per-PR per verification order), tick task 32 and archive the change. Size S
- #1557 (FIX): Implement: OpenRegister Legacy Quality Cleanup. \| echo 'PHPMD not installed'` fallback in composer.json (5.2)\|Hand to the weekly debt sweep: one PR per PHPMD category, then remove the composer.json phpmd fallback and the phpstan baseline and archive the change. Size L
- #1865 (FIX): Wire integration-leaf Playwright mount-check into CI (needs live NC). Add a job (nightly or in dark-suites.yml style with a live NC) that installs the backing apps and runs npm run test:e2e:integrations. Size M
- #1866 (FIX): Backing-app test coverage: @group requires-app-* leaf tests skipped in CI. Add a scheduled job (extend .github/workflows/dark-suites.yml) that installs the backing apps and runs --group requires-app-*. Size M
- #2283 (FIX): Stale class-level @method docblocks shadow the real signature in 34 lib/Db files — they camouflaged 4 runtime fatals. Script-remove every class-level @method whose name is natively declared in the same class (lib/Db), run phpstan/psalm and fix revealed calls. Size S-M
- #2288 (FIX): JSONResponse generic invariance: 5 controller endpoints declare array<never,never> headers where the constructor produces array{}. Change the headers template arg to array{} on the five listed index()/search() methods (or all 144) and re-run phpstan. Size S
- #3579 (FIX): Three register-slug pin shapes RegisterSlugPinTest cannot see, in three apps that were never on the list. Add patterns (with known-bad samples, as testEachRegisterPositionPatternStillMatches requires) for the three shapes in the issue. Size S.
- #2479 (FIX?): 262 risky tests are silently costing coverage, and the bill lands on whoever adds the 263rd. Run the coverage leg (`phpunit -c phpunit.xml` with pcov) on main and count "Risky:"; if still ~262 for OCA\OpenRegister\Db\ObjectEntity, add #[UsesClass(ObjectEntity::class)] to the affected tests or drop beStrictAboutCoverageMetadata.
- #1777 (FIX): [bundled] Lower-severity findings from 2026-05-24 retrofit (UI-state, client-side filters, performance heuristics). Re-check items 3,4,7,8 one by one; make the 10000 fallback cap a documented app setting and close the rest as done. Size S
- #1798 (FIX): [bundled] Phase 3c quality findings (file-actions, search, ai-mcp, notificatie, data-import-export, mail-sidebar, app-manifest). Re-walk the bundle; fix the Art 20 export first (populate objects owned/created by the user via MagicMapper, M) and file the remaining live items as single issues, then close the bundle
- #3582 (FIX): isResolved() does not narrow slug for consumers: one @psalm-assert-if-true would fix it fleet-wide. Add `@psalm-assert-if-true !null $this->slug` to isResolved()'s docblock. Size S.
- #2725 (FIX?): Bulk CSV import: control characters abort whole chunk; import response counters always empty (array_flip warning). On a live instance import a CSV with 0x01/0x07 bytes in a free-text column: if the whole chunk is rejected as "Invalid Spreadsheet file", strip C0 control chars (except tab/CR/LF) before handing the file to the Csv reader in ImportService::importCsvFile and report per-row errors.

## 28. Features, after Ruben's decisions [feature]

- #1372 (FIX): rapportage: server-side rendering for `mode: statistics` widgets. Add a statistics resolver in ReportRenderService mapping audit-trail/statistics and action-chart-data to the mapper calls under the same RBAC/tenant context, memoised per request; unit test both endpoints. Size M
- #4472 (FIX): Object-file migration for S3 primary storage and server-side encryption. Implement the move via the Files API copy+delete (View::rename across storages handles S3 and encryption) instead of local-only moves, with a dry-run tally; test on S3 primary and SSE. M-L.
- #4473 (FIX): Opt-in share of a register's object files into the Files app. Add a register setting 'share files into Files' that creates a read-only group/user share of the register's folder in the openregister home (FileSharingHandler), revoked when switched off. M.
- #4046 (FIX): A user cannot share a saved search with a group, only with everyone. Accept sharedGroups/sharedUsers in the views create/update path (lib/Search/Controller/ViewsController.php + ViewService), validate that the caller is a member of each group, persist via setSharedWith; test read-back by a group member. S.
- #2281 (FIX): broker: mint GitHub App installation tokens, so a pushing forge credential stops being a human action. Add a github-app credential type: store App id + private key, mint an RS256 JWT (web-token/jwt-library already present) and exchange it at POST /app/installations/{id}/access_tokens on demand, caching until expiry. Size M
- #2308 (FIX): AppHost observability: objectCount has no labelMap, grouped sources cannot emit zero placeholders, and ProviderMetricSource duplicates every provider family. Add labelMap/labelDefaults to the objectCount/objectSum branch of MetricDescriptor::validateSource and apply them in ObjectMetricSource::expandGroups; add zero-placeholder emission for grouped object sources and dedupe ProviderMetricSource families. Size M.
- #2066 (FIX): Node sidecar for user code — the option that unlocks a real Code node. Finish task 1.2 (CI builds the runner image and publishes its digest; install docs name it), then archive the change and close. Size S
- #2070 (FIX): Flow parity: execution tooling — history, retry, pin/mock data, partial runs. Add step output pinning to the flow builder: store pinned items per step on the draft flow version and make FlowDryRunService use them instead of executing the step. Size M
- #2071 (FIX): Flow parity: MCP surface at parity with n8n's. Add an McpClientNode that calls a configured external MCP server's tool with broker credentials; register it via RegisterFlowNodesEvent. Size M
- #1470 (EPIC): Scholiq wedge dependencies: appendOnly, tenant-key API, calculatedChange, idempotencyKey, dateDiff, alsoDispatchLifecycle, widget-ref aggregations. Remaining part: item 6 alsoDispatchLifecycle only; ask learniq whether it still needs it, then split into its own issue or close the umbrella
- #4476 (EPIC): MCP field report: what a sales team's AI assistant needed on top of the built-in tools (proposals). Umbrella: children #4374, #4478, #4479; split the generic tool proposals into individual feature issues only where Ruben wants them, then close this report.
- #11052 (EPIC): The archiving process (nomination to destruction or transfer) is openregister's: filinq handoff notes. Remaining children: #4048 (records-management screens), #11038 (TMLO reads retention), #11039 (MDTO supplement hook), #5142 (destruction-list register authorization), #3975 item 2 (legal hold on cascade). Close this handoff once those are tracked.


## Ruben's decisions (8 Dec 2026)
Security and integrity: #2432 read/list get a separate opt-in flag to close them; #2644/#3596 new keyword x-openregister-system-owned (fields only the backend or a flow writes; admins cannot bypass); #2328 a separate hash-chained tombstone ledger; #1774 no clear-all on the audit trail.
RBAC: #4034 custom verbs declared in the schema's authorization block; #4064 learniq moves to native match rules, import warns on x-property-rbac; #1795 keep skipping unchanged protected values, document it; #2001 one admin-set auditor group.
Data: #4708 data-subject requests do a draft-aware pass plus audit redaction; #4709 drafts take no part in RESTRICT/CASCADE; #4692 a file with no owning object counts as closed; #4707 oversized deferred entries store the payload aside and are delivered; #2706 deleting a referenced credential returns 409 with its references; #2709 field encryption: key rotation only; #1720 document Postgres JSON key order, consumers use arrays; #2339 delete the dormant PDF->ODT fallback; #1775 remove the no-op ?_validate middleware.
Other: #977 empty state with 'create calendar'; #1261 keep 'certificate' + glossary line; #1262 e-Depot in-process; #1778 split the spec only; #2710/#4691 unattended handoffs run as the declaring app, case flows get runAs on the trigger node; #2720 client_credentials first; #2730 build EML anonymisation now (M); #4075 transition-event slug flag defaults on with a repair step; #4167 accept integriq's MigrationRecord matched on provenance; #12241 census then type-aware comparison; #2705 DMN/CMMN: BUILD (7 Dec decision).
Parked or closed: #1452 #1460 #1474 #2715 #2065 #2306 #2702 #2708 #2728 #2739 #2717 #1373 parked; #2729 won't do; #1908 stay on integriq; #1969 OpenRegister stays the foundation; #2711 SQLite removed from info.xml.
Rules: one batch = one PR into openregister main with `Fixes #n`; lease `leases/or-issues-<batch>.lease`; #4241 and #11364 are covered by other developers' PRs (no competing work); #1955 by Ruben's own PR #11461; never touch or-mod's modularity work or another developer's PR.
