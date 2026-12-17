# integriq fix batches (lane work list)

> **Rule (Ruben, 10 Dec): `Fixes #n` only for issues opened by rubenvdlinde. For anyone else's issue write `Refs #n` and comment when the fix lands; the author closes it. See APP-LANE.md.**


Source: integriq-triage.md (256 issues against development f4fff1366, 2026-12-08). Each batch is one PR into `development`, cut from a fresh `development`. Security and data loss come first. Sizes: S < half a day, M about a day, L needs its own openspec change.

Before starting, land or wait for these first: or-mod's port/4446-* and port/beta-* branches. They touch EndpointService, UserController, the job runner, the source form and the sync contract. We never merge other developers' PRs. bbrands02's #2719 (hyphen-folded auth header), #2720 (default connectors behind the setup wizard) and #2718 (ContractSweepNode end node) stay theirs, and no batch below duplicates them.

## 1. Auth and session hardening (security, S). Wait for port/beta-user-api and port/beta-scim-jobs.
- #2634 EventsController: clamp limit to 1..200 and offset to >=0 through one helper used at all four call sites. Release blocker before beta goes to main.
- #2851 Drop the session id from the login response body (UserController + fixture user-login.json).
- #2852 Call `ISession::regenerateId(true)` before setUser on login. The 2FA half is already fixed.
- #2849 The job runner skips jobs whose run-as user is disabled, next to the deleted-user branch.
- #2109 Add `requireAction` to OutboundLogController::lastContact, and seed the action.

## 2. Egress / SSRF / XXE (security, M)
- #1004 (+ #965 duplicate) Wire EgressGuard::assertAllowed into CallService dispatch, and re-check on every redirect. Seed the allowed hosts from the existing sources.
- #2110 Run EgressGuard in ZgwRegistryBinding::probe (GatewaysController::testBinding).
- #970 (c) The read rule must not auto-create an enabled Source: create it disabled or refuse it, and run EgressGuard on the URL. Then (a): report write-file failures instead of returning success.
- #960 Narrow the SOAPService entity loader to the http(s) WSDL host only, and refuse file://.

## 3. Injection and parsing (security, S)
- #967 Subscription filters: use an ExpressionLanguage subclass with no functions, or deprecate the `expression` filter type in favour of `jsonlogic`.
- #2106 HtmlSanitizer: entity-decode and strip control characters before the scheme check, or switch to an allow-list.
- #2107 S/MIME: verify against a CA bundle instead of PKCS7_NOVERIFY. If the class is unused, delete it together with #2167.

## 4. Secrets and credentials (security, M)
- #2149 Resolve the Teams token through credentialRef, and add accessToken to the writeOnly paths (bump the fragment version).
- #2150 + #2142 IdP broker: document `--sensitive` for its config keys, refuse an assertion window longer than the replay memory, and require a consumer secret of at least 32 bytes.
- #2139 updateSubscription: when the broker host changes, ask for the password again, and add an owner check.
- #2728 Header redaction: fold names the same way stripSensitiveHeaders does, trace denials, check key expiry. Build on port/beta-endpoint-hardening and bbrands02's #2719.
- #1065 Add `isPublic` to the endpoint schema. An authentication rule with an empty config answers 403 (fail closed).

## 5. Data loss and fail-open reads (data-loss, S-M)
- #1008 Test runs write nothing: openContractLog returns null and the contract claim skips when the run is a test.
- #2114 Opt-out and dedupe lookups use a named engine read (`_rbac:false`), so an RBAC denial no longer reads as "not found".
- #2610 Teams and messaging intake read their source with the same engine read.
- #2706 Subscription roster: unsubscribe on case close or target delete, and make add/remove atomic (M).
- Check (new, from triage): #1051 treats no-op source types (array, register/schema, database) as a complete fetch. Prove the deletion guard cannot retire every target of such a sync, and fix it if it can.
- #1876 FIX?: check live that `disappearancePolicy=purge` fires the delete event.

## 6. Intake replay and BRP audit (security, M)
- #2140 Teams intake: make channel+externalId an idempotency key with a TTL.
- #2125 Write an access record for every BRP suggest/resolve call.

## 7. RBAC coverage (security, L, split per 5-8 schemas)
- #2145 Judge every KNOWN_OPEN schema: give it an authorization block, or record a per-schema reason.
- #1219 Remove the seeded job/mapping/synchronization actions together with the old pages, and wire or remove event.subscribe-* and propertySource.

## 8. Runtime bugs (bug, S-M)
- #1877 CI is red now: add the `flowId.description` l10n key in en and nl (S). Do this first.
- #1276 pullEvents: page on created+uuid instead of filters['id'].
- #1197 PDOK: read the ObjectEntity through getObject(), not as an array.
- #2435 Present integriq to the credential broker as 'integriq', with a repair step that adds it to allowedApps (M).
- #2434 Disable the 8 remaining seeded jobs, or leave that to #2720, and stream or cap the gzip decode.
- #2216 Remove the File option from the source pickers.
- #1010 Upsert per page instead of accumulating everything in memory (M; flows may replace this path).
- #2845 Guard the input types in fetchExtraDataForObject/fetchAllPages, and regenerate the golden fixtures.
- #2853 The leftover call-log filters.
- FIX? live checks: #2459 (upgrade switches github-api off), #1075 (register/schema endpoint hang).

## 9. CI and tests (ci-test)
- #3826 MariaDB install leg (S).
- #2727 Release-vendor smoke leg on Symfony 6.4 (M).
- #1241 Stub-drift check (M).
- #1228, #1190, #1187 E2E fixmes and skips.
- FIX? read-once checks: #2148, #1146, #1131, #1024, #1025, #2843, #990, #936. Close each one that is green.

## 10. Dead code and docs cleanup (docs-cleanup, S each)
- #2173 Delete StUFBGService and pushVergaderstuk.
- #2167 Wire OutboundSecurityService/NoReplyHandler, or delete them.
- #1535 Delete SourceMappingService::updateObject.
- #1621 Fix the dangling fetchPickerOptions comments.
- #1483 Scripted @spec repoint to archive paths: 1,953 tags; count the matches before writing.
- #1510 Run the manifest dialect-B codemod.
- #2146 and #2119 Docs and spec text.
- #365 Link check.

## 11. Features, one PR each
- #2116 SCIM paging, then discovery.
- #2103 credentialRef in the URL and configuration.
- #2606 Setup check for short_link_base.
- #3866 Shillinq catalogue fragments.
- #1507 EUDI claim callback.
- #1498 ConsumerHandler.
- #2046 Stop advertising adapters that have no leaf.
- #1966 Step renames: coordinate with #2718.
- #1968 Generator nodes: after #1969 lands in openregister.
- #2705 StUF-ZKN ZDS 1.2 (L).
- Needs an openspec change first (L): #3888 Magister/Somtoday, #1499 Kafka/MQTT, #1486 FSC Inway, plus the EPIC #2174 split into one S per backend.
- New change from the 7 Dec decision 1: build the Outlook task pane. #2101 is otherwise fixed; Teams replay is #2140.

## 12. Closed by the old-pages removal (7 Dec decision 2), no separate work
#1129, #1632, #1534, #1082, #737, and the old-page parts of #1219, #2216 and #2853. If DECISION (a) is taken: #2172, #821 and #1965.

## Close without work (for Ruben)
- All 127 FIXED.
- 6 DUPLICATE: #1515, #1514, #1632, #1192, #1176, #965.
- OTHER, move to openregister: #1512, #1081, #1492, #1493, #1964, #1967, #1969.
- OTHER, move to nextcloud-vue: #1963, #1494.
- OTHER, close as covered: #858, #862, #863, #864, #1503, #1490, #1488, #711, #1144.


## Ruben's decisions (8 Dec 2026)
#2844 a repair step redacts secret headers in old call logs; #2847 non-admins see time and result of provenance, admins also the message; #2141 the broker is a trusted processor, add a redacted trace step; #1484 admin-only read + broker credential refs + ask OpenRegister for nested writeOnly; #1485 drop inline secret fields once the login-migration release is fleet-wide; #2105/#2126 a mail-handler group per mailbox source reads its mail, document generation is admin plus a document-generation group (background job reads as the engine); #2175 delete the TODO lifecycle handlers and unregistered listener; #2172 drop targetSourceMapping (push-back is a flow); #1536 and #1497 become flow call nodes (decidiq drives iBabs); #821 won't do; #1965 keep Synchronization as contract scope, revisit after the page removal; #1506 moves to OpenCatalogi; #1487 deferred; #2848 last arrival per mapping row; #2111 keeps 403.
Rules: one batch = one PR into integriq development with `Fixes #n`; lease `leases/iq-issues-<batch>.lease`; land batch 1 after or-mod's port/beta-user-api and port/beta-scim-jobs; check or-mod's port/* branches before editing the same files; never touch another developer's PR (bbrands02 #2718-#2720 #3951/#4306, rjzondervan #4446 are related, not competing).

## Re-check against integriq main (2026-12-16T22:16:33Z, integriq-n1 pool ag-7, per coordinator DECIDED 16 Dec 20:02Z)
FIXED-ON-MAIN (code present on main; issue may still be open as its author's to close):
- Batch 1: #2634 (PageWindow clamps limit/offset in EventsController), #2849 (JobService skips disabled run-as users), #2109 (lastContact requireAction). #2851/#2852: UserController no longer exists on main, nothing left to fix.
- Batch 2: #1004 (EgressGuard in CallService dispatch + on_redirect re-check), #2110 (ZgwRegistryBinding), #960 closed.
- Batch 3: #967 closed, #2106, #2107 (jc-7 19:23Z).
- Batch 4: #2139 (SubscriptionUpdateGuard: owner check, password asked again on host change), #2150 (docs use --sensitive; AssertionGuard replay memory longer than the window), #2728 items 1-3 (jc-7), #1065 closed.
- Batch 5: #1008, #2610, #1051, #1010 closed; #2114 (named engine reads); #2706 (SubscriptionRequestHandler unsubscribes and takes the identity off the roster).
- Batch 6: #2140 closed; #2125 (PropertySourceController writes an access record per protected query).
- Batch 7: #1219 closed. #2145 open (rjzondervan): judge every KNOWN_OPEN schema, still to do (L).
- Batch 8: #1276, #1197?, #2216, #2845, #1075 closed; #2435 fixed (#4555, Ruben's comment 11 Dec). Still open: #2853 (minor follow-ups), #2459 (upgrade switches github-api off, live check), #2434 (seeded jobs / gzip cap), #1876 (bbrands02, DeleteInvalidObjects hard delete).
- Batch 9: #3826, #1241 closed; #2727 open (Symfony 6.4 release-vendor smoke leg).
NEXT for integriq-n1: #2853, #2434, #2727, then batch 10 (dead code, S each) and batch 11 (features, one PR each).
Re-check part 2 (2026-12-16T22:17:13Z, integriq-d1 pool ag-7): FIXED-ON-MAIN also #2853 (all four items: call-log filters implemented in SourcesController, UwlrResultImportClient bound like RosterImportClient, no hard-coded 'integriq' app id left in AdaptersBindings, job_log records the run-as userId) and #2434 (every seeded connector job ships isEnabled false; SynchronizationService caps gzdecode at maxBytes). Batch 10: #2173 #2167 #1535 #1621 #2146 #2119 closed and their code gone. Left: #1483 (472 unresolvable @spec anchors, needs per-anchor reading), #1510 (manifest dialect-B codemod, blocked on nextcloud-vue CnPageRenderer task 4.1), #365 (p-bo's link check), #2727 (CI leg in the shared workflow), #2459 / #1876 live checks, #2145 (L), batch 11 features.
Re-check part 3 (2026-12-17T05:12:09Z, integriq-n1 pool ag-8, main 2cd60a7): #1966 step names already Check contract / Save contract / Clean contracts on main (#2718 closed unmerged; Refs comment left for bbrands02). #1483: gate-46 checker over lib/src/tests (5,569 files) finds 0 unresolvable anchors (comment left). #2145: KNOWN_OPEN is 2 entries with reasons (comment left for rjzondervan). #1876: Ruben live-checked the opt-in purge + tombstone PUT; the author's to close. Left, none buildable from a lane today: #1510 (blocked on nextcloud-vue CnPageRenderer 4.1), #365 (p-bo), #2727 (shared .github workflow, Ruben's), #2459 live check, #1968 (after openregister #1969), #2705 and the openspec-first L items, Outlook pane (open #4879).
