# integriq-2 log
2026-12-05T07:19:53Z run 1 start
PHASE 1 BUILD
platform-connector-set-sharing: tasks 1-2 built, integriq#4321 merged; task 3 peer share blocked on OpenRegister transport design
berichtenbox-client: no code task open; 0.2/5.1/6.x need Logius answers and preproductie DigiD accounts (external)
class-roster-import-target: 3b needs Magister/Somtoday institution onboarding (external)
connectors-digipoort-sbr-filing: preproduction certificate + shillinq confirmation (external)
connectors-inavigator-case-types: blocked, no i-Navigator interface
connectors-webshop-orders: live WooCommerce test shop (external)
dso-activity-mapping-table: 1.1/1.2 need a real STAM verzoekbericht or XSD (external); 6.2 in TESTING
flow-native-synchronization: 3.4 page removal waits on reviewed live syncs (runbook)
messaging-intake-routing-rules: Task 6 Outlook pane waits on a product decision; not built (conservative)
messaging-payment-command-settlements-and-point-of-sale: Mollie test key + shillinq confirmation (external); check:strict in TESTING
objecten-api-facade: register row lives on an unmerged market-intelligence branch (other lane)
opt-outs-in-an-app-table-and-routing-rules-read-as-config: 4.1 follow-up after the copy ran on every instance (runbook)
peppol-readable-payloads-and-scoped-consumer: seed import + shillinq run in TESTING
registry-bindings-speak-the-registry-api: needs Haal Centraal/KvK test credentials (external)
retire-integriq-flow-schema: tasks 3.2/3.4/4/5.4 are the schema runbook per the 29 Nov decision (no schema prune by a lane)
sources-route-distance-and-rdw-lookup: needs an OpenRouteService key (external)
gateway-declared-data-feeds, connectors-graph-document-search-chat-threads, sources-sftp-adapter-watched-folder, zgw-catalogi-served: only gate/CI tasks left, TESTING
PHASE 2 BOARD COMPARISON
2026-12-05T07:39:47Z run 2 start, PHASE 2 BOARD COMPARISON continues (stack: NC34 + PG16)
2026-12-05T07:40:09Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (active, log write 07:35Z); ignore the 07:39Z run 2 start line
PHASE 2 BOARD COMPARISON
2026-12-05T08:38:21Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z)
2026-12-05T09:38:24Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z)
2026-12-05T11:32:42Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z; no log write from holder since 07:35Z)
2026-12-05T12:30:21Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z; no log write from holder since 07:35Z)
2026-12-05T13:30:20Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z; no log write from holder since 07:35Z)
2026-12-05T13:43:25Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z; no log write from holder since 07:35Z)
2026-12-05T13:43:35Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z; no log write from holder since 07:35Z)
2026-12-05T14:30:19Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z; no log write from holder since 07:35Z)
2026-12-05T14:49:30Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T071944-1cb44384 (expires 15:19Z; no log write from holder since 07:35Z)
- 2026-12-05T15:30:38Z TAKEOVER stale lease app-integriq-2 from integriq-2-20261205T071944-1cb44384 (silent since 07:35Z, expired 15:19Z); run 3 start, PHASE 2 BOARD COMPARISON continues
PHASE 2 BOARD COMPARISON: no screens to compare; the lane's only BUILD output (integriq#4321, connector-set sharing listener) is backend-only
PHASE 3 TESTING
2026-12-05T15:38:07Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T153025-31200cf3 (active, took over 15:30Z; expires 21:30Z)
- 2026-12-05T15:57:47Z START testing branch app-lane/integriq-2/testing (check:strict 0, lint 0, Newman 5 collections green, Playwright 4/4, docs build green)
- 2026-12-05T16:09:10Z MERGED shillinq#3628 (a16bb34): invoice Peppol participant lookup by CustomerMaster uuid; live: shillinq sales-einvoice-exchange spec 1/1, integriq peppol_transmission a61718bb written
- 2026-12-05T16:10:23Z MERGED integriq#4341 (1394ae6) testing: check:strict 0, lint 0, coverage guard 93.68%, Newman 5 collections green, Playwright 4/4, docs build green (lockfile resync); all tasks ticked: graph, sftp, zgw, peppol
PHASE 3 TESTING done; still open (external): gateway Power BI, dso 1.1/1.2 STAM sample, payment Mollie key + shillinq confirmation, plus the BUILD-phase blockers
PHASE 4 ARCHIVE
- 2026-12-05T16:11:53Z MERGED integriq#4342 (729aaa4) archive: connectors-graph-document-search-chat-threads, peppol-readable-payloads-and-scoped-consumer, sources-sftp-adapter-watched-folder, zgw-catalogi-served
PHASE 4 ARCHIVE done; 16 changes stay open on external or decided blockers (each has its one-line reason in tasks.md and the BUILD lines above)
DONE
- 2026-12-05T16:12:06Z OVERFLOW run start
- 2026-12-05T16:13:57Z START OVERFLOW dossiq/document-clearance-declared-on-the-schema branch app-lane/integriq-2/document-clearance-declared-on-the-schema (3.3 via OpenRegister validateObject classification-floor, then 3.4)
- 2026-12-05T16:21:17Z OVERFLOW dossiq/document-clearance-declared-on-the-schema: 3.3 done, PR dossiq#8337 open (merge refused in session, queued MERGE PLEASE); 3.4 (delete the guard) left for a later run, branch from dossiq#8337
- 2026-12-05T16:21:32Z run 3 end: leases overflow-dossiq-document-clearance-declared-on-the-schema and app-integriq-2 released; next run: OVERFLOW (dossiq 3.4 once #8337 is merged, or the next unheld change)
- 2026-12-05T16:31:26Z OVERFLOW run start (run 4); MERGED dossiq#8337 (2c13d01) document-clearance-declared-on-the-schema 3.3; continuing 3.4 on branch app-lane/integriq-2/document-clearance-declared-on-the-schema
- 2026-12-05T16:31:37Z document-clearance-declared-on-the-schema 3.4 skipped: lease taken 16:30:49Z by session-20261205T162855-2215d5f0
- 2026-12-05T16:33:25Z START OVERFLOW openregister/unit-test-coverage (standing programme, one slice of untested classes) branch app-lane/integriq-2/unit-test-coverage. Checked first: dossiq unleased changes all blocked (externals, lane FD pins, release-after); OR or-12..or-07 tails leased or blocked; integriq, pipelinq tails blocked externally
- 2026-12-05T16:46:24Z MERGED OVERFLOW openregister/unit-test-coverage slice #12235 (d38e9f58): DeclarationNarrowingTest 27 + DeclarationDigestTest 5, break-checked, phpcs clean; change stays open (standing programme, or-08 DECISION 09:30Z)
- 2026-12-05T16:46:24Z run 4 end: merged dossiq#8337 (its MERGE PLEASE line is done) and openregister#12235; leases overflow-openregister-unit-test-coverage and app-integriq-2 released. Nothing else startable seen: dossiq unleased changes blocked, OR or-12..07 tails leased/blocked, integriq + pipelinq tails external. Next run: OVERFLOW from portaliq/launchpad or another unit-test-coverage slice
- 2026-12-05T17:30:32Z OVERFLOW run start (run 5)
- 2026-12-05T17:33:59Z OVERFLOW run 5 end: nothing startable. Surveyed: dossiq (all unleased changes are dossiq-3 tails: release-after, lane FD pins, live drains, Q-dossiq-L6-4); openregister unleased changes (or-12..or-02 and unassigned: whole-base-import 1.2 needs product accounts, example-set-read-back 4 the ministry build, apphost 3.1 DECISION, the rest external/human/check:strict debt; unit-test-coverage leased to 18:41Z); integriq (own + integriq-1 scope, external creds or CI-green-on-development); pipelinq (portal-sign needs an assurance-substantial IdP), portaliq (mijn-kvk-footer done in #3651 awaiting MERGE PLEASE; rest workspace-demo compdiff), launchpad (workspace-demo measures), filinq/decidiq/keepiq (lane-owned, external or manual-device). Lease app-integriq-2 released.
- 2026-12-05T18:31:08Z OVERFLOW run start (run 6)
- 2026-12-05T18:34:10Z START OVERFLOW openregister/an-app-declares-object-access-rather-than-guarding-it 6.2 (decidiq adopts: every object-access guard names the declarative expression it tried and why it fails, plus an architecture test; keepiq measured N/A, it stores no OpenRegister objects) branch app-lane/integriq-2/an-app-declares-object-access-rather-than-guarding-it-decidiq (lease overflow-openregister-an-app-declares-object-access-rather-than-guarding-it)
- 2026-12-05T18:45:53Z MERGED decidiq#2653 (a575167d) OVERFLOW openregister/an-app-declares-object-access-rather-than-guarding-it 6.2 decidiq half: ten object-access guards name the $memberOf/match/group expression tried and why it fails, source test break-checked (VotingRoundGuard). keepiq measured N/A (vault on its own tables, no OpenRegister objects). zaakafhandelapp stays off limits, so 6.2 stays open on that one line
- 2026-12-05T18:46:54Z MERGED openregister#12358 (a163c98b) an-app-declares-object-access 6.2 note: decidiq adopted, keepiq N/A; change not archivable (6.2 open on zaakafhandelapp, off limits; 1.x-5.x done). BOARD: no screen touched. Lease released
- 2026-12-05T18:48:25Z OVERFLOW run 6 end: merged decidiq#2653 + openregister#12358 (an-app-declares-object-access 6.2: decidiq adopted, keepiq N/A, left open on zaakafhandelapp only, NOTE queued). Re-surveyed after: dossiq (unleased changes all dossiq-N tails: drains, lane FD pins, release-after, Q-dossiq-L6-4), OR or-12..or-01 + or-x (leased or blocked; unit-test-coverage leased to 19:48Z), integriq (external creds, CI-on-development, product decision, sandboxed-scripts later), decidiq (old-engine delete waits on reference instances, 3.4 schedule export, 4.1 ADR-037), pipelinq (drains, NVDA/Orca audit, live portal-sign), portaliq (drains, kvk.tsv rows, coordinator live T5), launchpad (workspace-demo measure). Nothing startable. Lease app-integriq-2 released
- 2026-12-05T18:42:21Z duplicate firing ended at once: lease app-integriq-2 held by integriq-2-20261205T183037-19a691a5 (active, run 6 started 18:30Z; expires 19:40Z)
- 2026-12-05T18:51:40Z run 7 (the 18:42Z firing) ends: run 6 released app-integriq-2 at 18:48Z after a full overflow re-survey (dossiq, OR or-12..or-01 + or-x, integriq, decidiq, pipelinq, portaliq, launchpad) found nothing startable; no new work taken, no lease held
- 2026-12-05T19:30:48Z OVERFLOW run start (run 8)
- 2026-12-05T19:32:25Z START OVERFLOW openregister/main-red RegistersControllerWritesGoldenTest x20 (since #12367, integrator-cloud 19:23Z; golden records Service\Hardening\GrantHold, controller resolves Kernel\Contracts\GrantHoldInterface) branch app-lane/integriq-2/registers-writes-golden (lease overflow-openregister-registers-writes-golden-red)
- 2026-12-05T19:44:38Z MERGED openregister#12431 (b00cc846): RegistersControllerWritesGoldenTest re-recorded, only the container id Service\Hardening\GrantHold -> Kernel\Contracts\GrantHoldInterface (#12367) in 20 cases; 39/39 green, 755 tests of #12367's classes green (PHP 8.3, main b8ce44c1)
- 2026-12-05T19:46:19Z duplicate firing ended at once: lease app-integriq-2 held by session-20261205T193022-d2101cd2 (run 8, active since 19:30Z; expires 20:40Z)
- 2026-12-05T20:07:09Z START OVERFLOW nextcloud-vue/grouped-cards-item-actions last task (learniq work groups, optional lessons, roster onto CnGroupedCardsWidget; keepiq NOTE 19:59Z) branch app-lane/integriq-2/grouped-cards-item-actions (lease overflow-nextcloud-vue-grouped-cards-item-actions)
- 2026-12-05T20:38:05Z duplicate firing ended at once: lease app-integriq-2 held by session-20261205T193022-d2101cd2 (active, OVERFLOW nextcloud-vue/grouped-cards-item-actions started 20:07Z; expires 20:57Z)
- 2026-12-05T20:44:54Z PR OVERFLOW nextcloud-vue/grouped-cards-item-actions learniq#3151 (work groups, optional lessons, roster on CnGroupedCardsWidget; live NC34+PG16 elective e2e 3/3, work-groups Join + Move here green); merge refused by the session, MERGE PLEASE queued. Change tick + archive in nextcloud-vue wait on #3151
- 2026-12-05T20:45:28Z OVERFLOW run 8 end: merged openregister#12431 (RegistersControllerWritesGoldenTest x20 main red from #12367 fixed); opened learniq#3151 (nextcloud-vue/grouped-cards-item-actions last task, live-verified; merge refused, MERGE PLEASE queued). Lease overflow-nextcloud-vue-grouped-cards-item-actions kept until #3151 lands (then tick task 4 + archive in nextcloud-vue). Left: openspec CLI install refused by this session's permission check; OR main Settings.spec red is fixed in larpinq's open #12153. Lane lease released.
- 2026-12-05T20:47:54Z OVERFLOW run start (run 9; lane lease taken after run 8 released it 20:45Z)
- 2026-12-05T20:58:18Z MERGED OVERFLOW openregister/unit-test-coverage openregister#12488 (2e3977e9): OAuth2ProviderConfigTest 10 + OAuth2FlowClaimsTest 7, 8/8 mutations caught. learniq#3151 merge also refused in this session (MERGE PLEASE stands)
- 2026-12-05T21:00:54Z MERGED OVERFLOW openregister/unit-test-coverage openregister#12490 (c1853f68): OAuth2CodeExchangeTest 8, 7/7 mutations caught
- 2026-12-05T21:01:28Z OVERFLOW run 9 end: merged openregister#12488 + #12490 (unit-test-coverage: OAuth2ProviderConfig, OAuth2FlowClaims, OAuth2CodeExchange; 25 tests, 15/15 mutations). learniq#3151 merge refused again here, MERGE PLEASE stands; lease overflow-nextcloud-vue-grouped-cards-item-actions left with run 8 holder until #3151 lands. Next untested OAuth2 classes: OAuth2RefreshExchange, OAuth2ConnectionWriter, OAuth2UpstreamRevoker. Sandbox note: composer dist downloads from github.com refused (could not authenticate), phpunit phar + git-cloned ocp/psr stubs used. Leases overflow-openregister-unit-test-coverage and app-integriq-2 released
