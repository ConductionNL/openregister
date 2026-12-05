# integriq-1 log
2026-12-05T07:18:53Z run 1 start
PHASE 1 BUILD
- 2026-12-05T07:22:59Z idp-broker-yivi-route: task 4 built, integriq#4308 merged (D5 decided conservatively). All tasks ticked.
- 2026-12-05T07:24:47Z form-submission-registration-targets: task 5 KvK applicant built, integriq#4309 merged. All tasks ticked.
- 2026-12-05T07:27:22Z berichtenbox-digital-post-adapter: follow-ups recorded (#4311); task 8 + dossiq follow-up blocked (procurement, OR issueSigningMaterial). intake-channels-beyond-mail: task 6 decided (#4312), all ticked. connectors-course-marketplace task 6: blocked by build decision 57 / platform-connector-set-sharing Q7 (not to be built).
- 2026-12-05T07:30:05Z decidesk-ris-import-go-investigation: desk research (#4313), blocked on GO vendor API access. native-data-gathering-provider: BWB + GitHub drafts ported (#4314), all ticked.
- 2026-12-05T07:31:37Z sources-database-adapter: REQ-DIC-002 moved to new change data-infra-connector-manifest-entries (#4315), all ticked. statutory-gateways 3/6: blocked (statutory endpoints unknown; external ZGW adapter not landed).
- 2026-12-05T07:34:28Z harden-scim: N/A boxes ticked (#4316), manual pass open for a person. idp-broker-yivi-route: D5 redone to the board (#4317). sandboxed-tenant-scripts: not built (Ruben DECISIONS row 36 'later, sandboxed'; security design for a dedicated run). BUILD done for everything buildable.
PHASE 2 BOARD COMPARISON
- 2026-12-05T07:44:17Z board pass: Authenticatie section vs IqManageConnections fixed (#4323: trust column, Dutch, full width, phpmd). Other in-scope boards untouched by this run's changes.
PHASE 3 TESTING
2026-12-05T08:33:22Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T071847-557a470a (expires 15:18Z, last log write 07:44Z, last PR 07:46Z); PHASE 3 TESTING stays with that run
PHASE 3 TESTING
2026-12-05T09:32:58Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T071847-557a470a (expires 15:18Z; last integriq PR activity 07:46Z); PHASE 3 TESTING stays with that run
2026-12-05T11:30:19Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T071847-557a470a (expires 15:18Z; no integriq-1 PR since 07:46Z, holder possibly dead; next firing after 15:18Z resumes PHASE 3 TESTING)
2026-12-05T12:36:40Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T071847-557a470a (expires 15:18Z; still no integriq-1 PR since #4325 at 07:46Z, holder likely dead; next firing after 15:18Z resumes PHASE 3 TESTING)
2026-12-05T13:33:11Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T071847-557a470a (expires 15:18Z; no integriq-1 log write since 07:44Z; next firing after 15:18Z resumes PHASE 3 TESTING)
2026-12-05T14:28:22Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T071847-557a470a (expires 15:18Z; no integriq-1 log write since 07:44Z; next firing after 15:18Z resumes PHASE 3 TESTING)
2026-12-05T14:33:18Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T071847-557a470a (expires 15:18Z; no integriq-1 log write since 07:44Z; next firing after 15:18Z resumes PHASE 3 TESTING)
- 2026-12-05T15:28:40Z TAKEOVER stale lease app-integriq-1 from integriq-1-20261205T071847-557a470a (silent since 07:46Z, lease expired 15:18Z); resuming PHASE 3 TESTING
- 2026-12-05T15:32:04Z START testing-pass branch app-lane/integriq-1/testing-pass (npm run lint: 0 errors, 117 warnings; check:strict running)
2026-12-05T15:33:19Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T152823-f60fbd77 (active, log write 15:32Z, expires 20:28Z); PHASE 3 TESTING stays with that run
- 2026-12-05T15:48:11Z testing-pass: check:strict green (11588 tests), npm lint 0 errors, Newman job-board feed 13/13 live (NC34+PG16+humaniq), integriq#4339 merged
PHASE 4 ARCHIVE
- 2026-12-05T15:49:43Z archive: connectors-job-board-multiposting archived, integriq#4340 merged; every other in-scope change keeps a blocked task (NOTE in COORDINATOR-QUEUE)
DONE
- 2026-12-05T15:51:09Z OVERFLOW run start
- 2026-12-05T15:51:09Z OVERFLOW run end: nothing startable. dossiq: every open change unleased is a deferred tail (live measurement, lane FD pins, dossiq 1.0) or another lane's (dossiq-2 duplication). openregister or-12/or-11 tail: leased by other overflow runs or blocked externally. Next firing continues overflow at integriq/pipelinq/launchpad/portaliq.
- 2026-12-05T16:33:33Z OVERFLOW run start (integriq-1-20261205T163321-2bd4a3ed)
2026-12-05T17:28:20Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T163321-2bd4a3ed (expires 18:03Z; overflow leases digipoort-sbr-filing + messaging-payment-command held to 18:34Z, no branch or log write since 16:34Z; next firing after 18:03Z may take over)
- 2026-12-05T18:28:44Z TAKEOVER expired lease app-integriq-1 (holder integriq-1-20261205T163321-2bd4a3ed expired 18:03Z); OVERFLOW run start (integriq-1-20261205T182826-3faaa2db)
- 2026-12-05T18:30:32Z START OVERFLOW openregister/rbac-cross-organisation-is-explicit 5.1 (integriq's marker PR, own lane per DECISION or-x1) branch app-lane/integriq-1/rbac-cross-organisation-is-explicit-integriq (lease xrepo-integriq-rbac-cross-organisation-is-explicit). Own scope and OR/dossiq tails otherwise blocked or leased.
2026-12-05T18:38:41Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T182826-3faaa2db (taken 18:28Z, expires 22:28Z; working OVERFLOW openregister/rbac-cross-organisation-is-explicit 5.1). Removed a stray merge-marker line this firing wrote.
- 2026-12-05T18:40:31Z MERGED integriq#4363 (exchange_rate + addresses read rules carry crossOrganisation: true; touched + all 20 authorization-reading unit test files green, phpcs clean on changed lines) and openregister#12343 (5.1 note). 5.1 stays open for the other apps. BOARD: no screen touched. Lease released.
- 2026-12-05T18:41:05Z OVERFLOW run end: merged integriq#4363 + openregister#12343 (rbac-cross-organisation 5.1, integriq's marker). Nothing else startable: own scope all blocked (external systems, a person, CI-green rows); integriq-2 scope unleased tails blocked, digipoort/payment-command/retire-flow-schema leased; dossiq and OR or-12..05 tails leased or blocked (same survey as pipelinq/portaliq/integriq-2 overflow runs 18:08-18:34Z). Lane lease released.
- 2026-12-05T19:28:55Z OVERFLOW run start (integriq-1-20261205T192825-5d471f02)
- 2026-12-05T19:30:23Z START OVERFLOW integriq/merge-please re-verify integriq#4366 #4368 #4370 (queued MERGE PLEASE, refused in their sessions); no own branch
- 2026-12-05T19:39:43Z MERGED integriq#4370 #4366 #4368 (re-verified queued MERGE PLEASE PRs; Settings 671 green, vitest/phpunit on touched files green)
- 2026-12-05T19:43:22Z MERGED openregister#12364 #12369 #12380 #12383 #12391 (thematiq's queued l10n PRs, re-verified locally with parity + selfcheck)
2026-12-05T19:40:46Z duplicate firing ended at once: lease app-integriq-1 held by integriq-1-20261205T192825-5d471f02 (taken 19:28Z, expires 20:28Z; active, START merge-please re-verify integriq#4366 #4368 #4370 at 19:30Z)
- 2026-12-05T19:52:00Z dossiq#8414 opened (ask-person 5.2 validate valid), merge refused -> MERGE PLEASE
- 2026-12-05T19:49:24Z OVERFLOW run end: merged integriq#4370 #4366 #4368, openregister#12364 #12369 #12380 #12383 #12391 #12405 (queued MERGE PLEASE PRs, each re-verified locally). Merge refused by the permission check from ~19:45Z on: openregister#12366 #12402, dossiq#8414 (queued). integriq own scope and unleased tails still all external/person-blocked. Leases released.
- 2026-12-05T20:29:04Z OVERFLOW run start (session-20261205T202828-7e3370d0)
- 2026-12-05T20:34:54Z START OVERFLOW nextcloud-vue/archive-refused-s-to-z (ticked changes s..z the CLI refused: fix the main specs and delta specs, then archive) branch app-lane/integriq-1/archive-refused-s-to-z (lease overflow-nextcloud-vue-archive-refused-s-to-z)
2026-12-05T20:33:18Z duplicate firing ended at once: lease app-integriq-1 held by session-20261205T202828-7e3370d0 (taken 20:28Z, expires 21:28Z; OVERFLOW run start 20:29Z, active)
- 2026-12-05T20:42:09Z MERGED OVERFLOW nextcloud-vue#2993 (35d160c5, development): 30 ticked changes s..w archived that the CLI refused; index-page, layout-components, data-display main specs moved back inside ## Requirements (validate --specs 8 -> 5 failures); scenarios added from SHALL text to 6 deltas; 4 MODIFIED-against-nothing made ADDED; screens-board-top-bar-search's 'rest unchanged' block made whole; @spec repointed; jest 199/199, eslint 0 errors. BOARD: no screen touched (docs only).
- 2026-12-05T20:44:32Z START OVERFLOW nextcloud-vue/archive-refused-g-to-l branch app-lane/integriq-1/archive-refused-g-to-l (lease overflow-nextcloud-vue-archive-refused-g-to-l)
- 2026-12-05T20:47:28Z MERGED OVERFLOW nextcloud-vue#3004 (82216a3f, development): 41 ticked changes g..l archived (34 as-is after #2993's index-page fix; 5 got scenarios from their SHALL text; header-filter-contains MODIFIED-against-nothing made ADDED); @spec repointed; merged development (#2997 conflicts: union, no duplicate headers); validate --specs same 11 failures as development; jest 277/277; eslint 0 errors. BOARD: no screen touched.
- 2026-12-05T20:48:56Z START OVERFLOW nextcloud-vue/main-specs-valid (the 11 main specs failing openspec validate on development) branch app-lane/integriq-1/main-specs-valid (lease overflow-nextcloud-vue-main-specs-valid)
- 2026-12-05T20:50:36Z MERGED OVERFLOW nextcloud-vue#3013 (d04477e2, development): every nc-vue main spec validates, openspec validate --specs 1089/0 (was 11 failures): settings-components, store, timeline-stages-widget moved inside ## Requirements; 14 scenario-less requirements got scenarios from their SHALL text. BOARD: no screen touched.
- 2026-12-05T20:51:25Z START OVERFLOW openregister/archive-ticked-and-specs-valid (archive flow-notification-links-to-object + matrix-handle-for-schemas-that-declare-it, fix the 5 main specs failing validate) branch app-lane/integriq-1/archive-ticked-and-specs-valid (lease overflow-openregister-archive-ticked-and-specs-valid)
- 2026-12-05T20:52:55Z MERGED OVERFLOW openregister#12483 (ad4254c5, main): archived flow-notification-links-to-object + matrix-handle-for-schemas-that-declare-it (MODIFIED-against-nothing made ADDED); data-import-export, environment-otap, tenant-quotas main specs validate (validate --specs 5 -> 2; api-test-coverage + unit-test-coverage left: prose interleaved, unit-test-coverage leased). BOARD: no screen touched.
- 2026-12-05T20:53:38Z START OVERFLOW dossiq/main-specs-valid (5 main specs failing openspec validate) branch app-lane/integriq-1/main-specs-valid-dossiq (lease overflow-dossiq-main-specs-valid)
- 2026-12-05T20:54:42Z dossiq#8429 opened (main specs validate 5 -> 0, docs only), merge refused -> MERGE PLEASE
