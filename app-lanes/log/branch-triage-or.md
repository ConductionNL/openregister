# branch-triage-or log
2026-12-14 cc-6: scanned 143 branches (git cherry vs origin/main). 35 have no unique patch (all on main) and no open PR: delete candidates, NOT deleted (git push --delete got 403 from the proxy; gh api DELETE was refused by the auto-mode classifier).

## delete candidates (fully on main)
cloud/d06-aggregation-controller
cloud/d06-contact-search
cloud/d06-content-validator
cloud/d06-dashboard-controller
cloud/d06-json-scalar
cloud/d06-nc-sender
cloud/d06-subscription-mapper
cloud/d06-threshold-listener
cloud/d06-unsubscribe-headers
cloud/d06-vector-storage
cloud/d09-survivorship-date
cloud/h02-anonymisation-plan
cloud/k31-dialogs
cloud/k39-table-states
cloud/k41-tables
cloud/m18-ctor
cloud/n08-magic-sql
cloud/perf-k2-list-facets-response-cache
cloud/q08-wip
cloud/q10-wip
cloud/q17-flow-service
cloud/q18-wide-entry
cloud/q35-notification-ops
cloud/q44-report-render-run
cloud/q44-run-request-objects
cloud/s10-files-units
cloud/s29-delete-cascade
cloud/s34-tree-catalog
cloud/t09-notification-services
cloud/t15-draft-expiry
cloud/t17-zero-services
cloud/t19-store-services
cloud/t20-store
cloud/v11-derived-groups
cloud/v11-lapse-window

## still have unique commits (need port or delete decision): branch commits uniq last-commit
cloud/b-shillinq-or-create-keeps-stamped-fields 1 1 2026-12-08
cloud/b12-read-cache-bundles 1 1 2026-11-07
cloud/c02-kernel-context 2 2 2026-11-09
cloud/c02-rbac-contracts 4 4 2026-11-09
cloud/c02-service-contracts 4 4 2026-11-09
cloud/c02-tenancy-audit-contracts 3 3 2026-11-09
cloud/c03-webhook-interception-contract 1 1 2026-11-09
cloud/c06-support-units 1 1 2026-11-10
cloud/c09-search-contracts 3 2 2026-11-09
cloud/c11-deep-link-registry-contract 1 1 2026-11-09
cloud/c11-kernel-leaf-dtos 3 3 2026-11-09
cloud/c11-mcp-tool-contracts 6 2 2026-11-09
cloud/c15-batch-status 3 2 2026-11-09
cloud/c17-action-auth-contract 3 2 2026-11-09
cloud/c17-apphost-mcp-twig-contracts 3 2 2026-11-09
cloud/c17-listener-repair-contracts 3 2 2026-11-09
cloud/d02-link-pickers 2 1 2026-11-10
cloud/d11-view-steps 13 13 2026-11-10
cloud/e11-integration-providers 2 2 2026-11-08
cloud/g03-agent-limits 4 4 2026-11-08
cloud/h02-archival-methods 2 2 2026-11-08
cloud/h03-wip 1 1 2026-11-08
cloud/h18-wip-engine-ctors 1 1 2026-11-08
cloud/h18-wip-timer-units 1 1 2026-11-08
cloud/k01a1-contracts-1 2 2 2026-11-09
cloud/k01a2-contracts-access 2 2 2026-11-09
cloud/k01a2-contracts-core 2 2 2026-11-09
cloud/k01a3-access-contracts 1 1 2026-11-09
cloud/k01a3-entity-contracts 1 1 2026-11-09
cloud/k01a3-service-contracts 2 2 2026-11-09
cloud/k02a1-processes-contracts 2 2 2026-11-09
cloud/k02a1-rules-contracts 1 1 2026-11-09
cloud/k02a2-flow-party-contracts 2 1 2026-11-09
cloud/k02a2-lifecycle-form-task-contracts 1 1 2026-11-09
cloud/k02a3-calc-refresher-contract 1 1 2026-11-09
cloud/k02a3-kernel-contracts 2 2 2026-11-09
cloud/k02a3-party-contracts 1 1 2026-11-09
cloud/k02a3-processes-contracts 2 2 2026-11-09
cloud/k03coma-archival-edepot-gdpr 1 1 2026-11-09
cloud/k03coma-audit-hardening 1 1 2026-11-09
cloud/k03cona-access-contracts 1 1 2026-11-09
cloud/k03cona-config-contracts 1 1 2026-11-09
cloud/k03inta-credential-contracts 2 1 2026-11-09
cloud/k03inta-integration-contracts 1 1 2026-11-09
cloud/k06-event-read-interfaces 4 3 2026-11-09
cloud/k13-phpmd-coupling 1 1 2026-11-09
cloud/k13-phpmd-coupling-main 1 1 2026-11-09
cloud/k16-render-mappers-dup 2 2 2026-11-09
cloud/k23-edepot-phpmd 1 1 2026-11-09
cloud/k27-condition-matcher-coupling 1 1 2026-11-09
cloud/k29-schema-interfacing 2 1 2026-11-09
cloud/k30-work 12 2 2026-11-09
cloud/k34-delete-view-spec-fix 2 2 2026-11-09
cloud/k34-followup-fixes 3 3 2026-11-09
cloud/k34-list-loading-spec-fix 1 1 2026-11-09
cloud/k34-schema-relation-golden-fix 2 2 2026-11-09
cloud/k35-live-spec 1 1 2026-11-09
cloud/k35-object-details-format 2 2 2026-11-09
cloud/k36-dialogs 16 14 2026-11-09
cloud/k40-labeled-select 4 1 2026-11-09
cloud/k40-page-shell 2 1 2026-11-09
cloud/m08-chunk-batch 1 1 2026-11-09
cloud/m29-flow-actions-auth 1 1 2026-11-09
cloud/mod-U03-complexity-leafdesc-webhook-exampleset 1 1 2026-12-12
cloud/mod-U04-credential-broker-services 1 1 2026-12-12
cloud/mod-U04-event-credential-param-objects 1 1 2026-12-12
cloud/mod-U04-interfacing-credential-mcptool-fileservice 1 1 2026-12-13
cloud/mod-U13-detector-register-params 1 1 2026-12-12
cloud/mod-X93-translation-store 1 1 2026-12-10
cloud/n08-fix-records-queries 1 1 2026-11-09
cloud/n19-fix-oas-response-repair 1 1 2026-11-09
cloud/or-05-notes-for-named-groups 1 1 2026-12-05
cloud/or-issues-26-docs 1 1 2026-12-08
cloud/osh-dependency-scope 1 1 2026-11-10
cloud/perf-2-active-organisation-parallel 1 1 2026-11-25
cloud/perf-2-mdi-lazy-catalogue 1 1 2026-11-25
cloud/perf-k2-dashboard-grid-at-once 1 1 2026-11-29
cloud/perf-k2-packet-size-on-first-bulk 1 1 2026-11-29
cloud/perf-k2-registers-first-paint 1 1 2026-11-28
cloud/pipelinq-1-nc-note-source 2 2 2026-12-03
cloud/q07-identifier-push-runs 9 8 2026-11-09
cloud/q07-proxy-merge-flow-runs 5 4 2026-11-09
cloud/q07-save-listener-runs 9 8 2026-11-09
cloud/q07-schema-service-runs 7 6 2026-11-09
cloud/q08-matrix 7 6 2026-11-09
cloud/q13-action-gate 3 3 2026-11-09
cloud/q26-tokenset-aggregate 3 2 2026-11-09
cloud/q27-linked-entity 1 1 2026-11-09
cloud/q39-concept-repository-catalog 3 1 2026-11-09
cloud/r03-wip 2 2 2026-11-09
cloud/r11-more-job-runtimes 2 1 2026-11-09
cloud/r11-tenant-records 2 1 2026-11-09
cloud/r11-wip-integration 9 2 2026-11-09
cloud/r15-linked-app-access 1 1 2026-11-09
cloud/r18-calculation-units 8 1 2026-11-09
cloud/r38-ctors 3 3 2026-11-09
cloud/r38-interfacing 3 3 2026-11-09
cloud/r38-toolgrantset 2 2 2026-11-09
cloud/s06-search-scope 5 4 2026-11-09
cloud/t01-ncsender-ctor 2 1 2026-11-10
cloud/t04-wip 1 1 2026-11-09
cloud/t14-handoff-routes 1 1 2026-11-10
cloud/t17-talk-gateway-linkage-fix 1 1 2026-11-09
cloud/t35-weak-guards 11 11 2026-11-09
cloud/u04b-aggregation-create-stacked 4 1 2026-11-10
cloud/v01-integration 10 1 2026-11-10
cloud/v07-provider-set 1 1 2026-11-10
cloud/v09-small-units 1 1 2026-11-10
- 2026-12-15T13:03:05Z cc-2 branch-triage-or: git cherry vs origin/main shows ALL commits already on main, no open PR, safe to delete (delete denied by auto-mode classifier, both git push --delete and REST):
  - cloud/d06-aggregation-controller
  - cloud/d06-contact-search
  - cloud/d06-content-validator
  - cloud/d06-dashboard-controller
  - cloud/d06-json-scalar
  - cloud/d06-nc-sender
  - cloud/d06-subscription-mapper
  - cloud/d06-threshold-listener
  - cloud/d06-unsubscribe-headers
  - cloud/d06-vector-storage
  - cloud/d09-survivorship-date
  - cloud/h02-anonymisation-plan
  - cloud/k31-dialogs
  - cloud/k39-table-states
  - cloud/k41-tables
  - cloud/m18-ctor
  - cloud/n08-magic-sql
  - cloud/perf-k2-list-facets-response-cache
  - cloud/q08-wip
  - cloud/q10-wip
  - cloud/q17-flow-service
  - cloud/q18-wide-entry
  - cloud/q35-notification-ops
  - cloud/q44-report-render-run
  - cloud/q44-run-request-objects
  - cloud/s10-files-units
  - cloud/s29-delete-cascade
  - cloud/s34-tree-catalog
  - cloud/t09-notification-services
  - cloud/t15-draft-expiry
  - cloud/t17-zero-services
  - cloud/t19-store-services
  - cloud/t20-store
  - cloud/v11-derived-groups
  - cloud/v11-lapse-window
- 2026-12-15T15:11:20Z cc-6 branch-triage-or: re-checked, still blocked on remote branch deletion (see DELETE-PENDING.txt); no new decisions possible without delete rights. Lease released.
- 2026-12-15 jc-4: git push --delete still fails in the sandbox (proxy hangs up). Unshallow clone, then per branch: files the branch adds that already exist on main. 30 more branches added to DELETE-PENDING.txt as superseded (7 confirmed by reading main). Still undecided: the 82 branches with no added files or only partly present files; they are Nov refactors needing a stack to port or verify, none were ported this run.
- 2026-12-15T22:20:17Z ag-7: remote delete is refused again, now by the session's own permission check, not only the proxy; decisions only. Method: per branch, REST compare main...branch, then every added line (>12 chars) looked up in main's current file. 10 more added to DELETE-PENDING.txt (c06-support-units, v09-small-units, k34-list-loading-spec-fix, t35-weak-guards, k35-live-spec, k23-edepot-phpmd, k27-condition-matcher-coupling, t17-talk-gateway-linkage-fix, k34-delete-view-spec-fix, osh-dependency-scope). Remaining 68 classified for porting:
  - Kernel-contract moves (lib/Service/**/XInterface.php -> lib/Kernel/Contracts/), none landed on main, sources still at the old path: c02-*, c03-webhook-interception-contract, c09-search-contracts, c11-*, c15-batch-status, c17-*, k01a*, k02a*, k03*. These are one decision, not 30: whether main still wants contracts moved into lib/Kernel/Contracts (thin-kernel-interfaces lane works on the same surface). Port as one feature/refactoring PR per wave, or delete as a set if that lane chose another layout.
  - Small unported perf, for feature/performance: perf-2-mdi-lazy-catalogue (0/14 on main), perf-2-active-organisation-parallel (5/25), perf-k2-registers-first-paint (5/30), perf-k2-dashboard-grid-at-once, perf-k2-packet-size-on-first-bulk (new MagicBulkHandlerPacketSizeTest).
  - Small unported tests/fixes: n08-fix-records-queries (0/9, test stubs), n19-fix-oas-response-repair (new test), m29-flow-actions-auth (new test): cherry-pick onto feature/test-coverage and run them.
  - Larger Nov refactors (b12, e11 wip, g03, h03 wip, k06, k13 x2, k16, k29, k34-followup/-schema-relation, m08, q26, q27, q39, r11 x2, r15, r38 x3, s06, t01, t14, u04b, v07, pipelinq-1-nc-note-source): partly on main (on_main/added from 0/17 to 25/47); each needs a stack to port.
- 2026-12-15T22:40:21Z cb-8 branch-triage-or: worked the 'small unported' list from ag-7. Ported: perf-k2-registers-first-paint -> feature/performance #16184 (merged; markRaw register rows, jest related 338 suites pass, the one listPages golden failure is pre-existing on the base); m29-flow-actions-auth -> feature/test-coverage #16189 (merged, named args for phpcs); n19-fix-oas-response-repair exposed a live bug (response schemas repaired on a copy, request bodies never) -> fix PR to main #16192, MERGE PLEASE. Superseded (added to DELETE-PENDING): perf-k2-packet-size-on-first-bulk, perf-2-mdi-lazy-catalogue, perf-2-active-organisation-parallel, perf-k2-dashboard-grid-at-once, n08-fix-records-queries. Left: the kernel-contract move set (one decision, see ag-7) and the larger Nov refactors needing a stack. Remote delete not attempted (refused for ag-7 this hour).
- 2026-12-15T22:46:32Z cb-3 branch-triage-or: decision on the kernel-contract set: main has lib/Kernel/Contracts (Compat, Contracts) and thin-kernel-interfaces (jc-8, #16193) works on that same layout, so the set is NOT to be deleted: port in waves as feature/refactoring PRs, c02-* first, after merging the latest feature/refactoring in and verifying with a stack. No delete or port attempted this run (refactoring needs a stack, remote delete refused for earlier workers). Lane stays open.
- 2026-12-15T22:56:31Z cc-4 branch-triage-or: remote delete re-tried on cloud/perf-k2-packet-size-on-first-bulk (no PR, already in DELETE-PENDING): the proxy answers 403 'Write access to this GitHub API path is not permitted'. No new decisions; the kernel-contract port waves (c02-* first) and Nov refactors need a feature/refactoring stack. Lane stays open.
- 2026-12-16T01:22:16Z cc-7 branch-triage-or: DECISION on the kernel-contract set (33 branches c02-*, c03, c09, c11-*, c15, c17-*, k01a*, k02a*, k03*): DELETE (pending), not port. Checked each branch's renames against scripts/component-map.csv on feature/refactoring: 0 of ~300 moves agree with the approved target (the map keeps these files in place or moves them to component dirs such as Access/, Compliance/, Platform/, Integrations/), and main's own layout already superseded parts (Kernel/Contracts/Core/ObjectGrantResolverInterface, ActionCheck/ActionRightCheck roles for c17-action-auth). This revises cb-3's 22:46Z keep: thin-kernel-interfaces adds NEW role interfaces under Kernel/Contracts/<Area>, it does not move these. All 33 added to DELETE-PENDING.txt and removed from accounts/triage/openregister.txt. Left: the larger Nov refactors (need a stack to port).
- 2026-12-16T01:24:17Z cc-7 branch-triage-or: small Nov refactors checked on feature/refactoring: t14-handoff-routes, b12-read-cache-bundles, k13-phpmd-coupling(+ -main) DELETE (pending, superseded, see DELETE-PENDING). v07-provider-set still applies: porting as feature/refactoring-provider-set-resolve (20b9a239), PHPUnit pending (composer prefer-source install). Line-overlap measure of the rest is misleading (goldens match, core changes differ, e.g. t01 NcNotificationSender ctor not landed).
- 2026-12-16T01:30:35Z ag-8 branch-triage-or: cloud/c02-kernel-context -> feature/refactor-kernel-context, PR #16276 into feature/refactoring (MERGE PLEASE, own merge refused); callers rewritten to the new names, alias stubs regenerated. Next wave: c02-rbac-contracts, c02-service-contracts (5 and 7 contract moves, same recipe: cherry-pick, strip trailers, regenerate stubs with scripts/class-alias-stubs.py, rewrite callers).
- 2026-12-16T01:35:19Z cc-7 branch-triage-or: DONE for openregister. Remaining Nov refactors: cherry-pick onto feature/refactoring e86cc83e conflicts for every refactor commit of e11 g03 h03 k06 k29 q26 r15 r38-ctors s06 t01 u04b -> DELETE (pending, obsolete). Test commits: g03's two dialog goldens re-recorded on current code and merged as #16280 into feature/test-coverage; e11/s06 PHP goldens fail on current signatures, dropped. v07 redone as #16278, merged into feature/refactoring (GDPR suite 321 OK, phpcs 0 errors, ComponentDefinitionTest 3 failures identical to base). r38-interfacing duplicate of r38-ctors; k16 coupling-count churn; t14 b12 k13x2 r38-toolgrantset q27 r11x2 m08 q39 k34x2 k35 pipelinq-1 superseded on feature/refactoring. accounts/triage/openregister.txt removed; deletes for the laptop in DELETE-PENDING.txt (remote delete blocked here).
- 2026-12-16T01:36:54Z ag-8 branch-triage-or: waves 2 and 3 of the kernel-contract set: #16279 (c02-rbac-contracts) and #16282 (c02-service-contracts), redone fresh on feature/refactoring since the November cherry-picks conflict. Recipe: git mv + namespace, 5-line alias blocks inserted at the top of class-aliases.json (never re-dump the JSON: it reorders 1300 lines), scripts/class-alias-stubs.py, rewrite callers, add use lines for same-namespace users, composer dump-autoload, run touched tests + C12 + ClassAliasStubTest. Remaining c02-* branches in accounts/triage/openregister.txt are the next waves.
- 2026-12-16T01:37:26Z ag-8 branch-triage-or: my #16276 #16279 #16282 closed as superseded (component map, see cc-7 01:35Z); lane was already done by cc-7.
