# Tasks — object read visibility

Phase 0 is complete and changed the plan. Phases 1–3 of the original task list
(swap `create`→`read`, add a `users` sentinel, prove a six-row matrix) are
**withdrawn**: the first is a change to dead code, the second duplicates the
existing `authenticated` pseudo-group, and the third was written to verify a
behavioural change that is no longer being made.

## 0. Ground truth — DONE

- [x] 0.1 Trace the live read path. It is
      `MagicSearchHandler:579` → `MagicRbacHandler::buildRbacConditionsSql(action: 'read')`.
- [x] 0.2 Explain the anomaly. The `create` gate never ran —
      `filterObjectsForPermissions()` has no production caller. The `read` rule
      was consumed by the SQL gate. See `design.md`.
- [x] 0.3 Record the answer in `design.md`, including the cross-handler contract
      table and the reasoning error that made this phase necessary.

## 1. openbuild fix (the actual unblock)

- [x] 1.1 Add `"read": ["authenticated"]` to the authorization block of all six (live pass, decision 139)
      schemas in `openbuild/lib/Settings/openbuild_register.json`.
      Anonymous callers stay excluded — `authenticated` requires `$userId !== null`
      (`MagicRbacHandler.php:414`).
      Done in buildiq, openbuild's successor in the fleet: all six schemas in
      `buildiq/lib/Settings/openbuild_register.json` carry `"read": ["authenticated"]` (Application,
      ApplicationTemplate, BuiltAppRoute, HelloMessage, ApplicationVersion, exportJob).
- [x] 1.2 Re-import with **force**. A normal import advances the version WITHOUT (live pass, decision 139)
      applying the change.
      (or-08, 5 Dec 2026, NC 34 + PostgreSQL 16.16, OpenRegister main a51ce0bb, buildiq development d821390): a fresh install imports the register as shipped; the stored Application schema
      (register `buildiq`) reads `read: ["authenticated", ...]` through `/api/schemas`.
- [x] 1.3 Verify against the live instance, not by reading the JSON: a non-admin (live pass, decision 139)
      session lists the applications, and an anonymous request still does not.
      (or-08, 5 Dec 2026, NC 34 + PostgreSQL 16.16, OpenRegister main a51ce0bb, buildiq development d821390): `GET /api/objects/{buildiq}/{Application}` as two non-admins (no app role) answers
      200 with the one application; the same request without a session answers total 0.

## 2. openbuild test follow-through

- [x] 2.1 Un-skip `versionRouting` 9.2 and the three `schema-access-scopes-rbac` (live pass, decision 139)
      scenarios; add the viewer-gating assertion omitted from `save-as-template`.
      Verified live (or-x5, 6 Dec 2026, NC 34.0.6 + PostgreSQL 16, OpenRegister main 864b3446, buildiq
      development c3acfee + ConductionNL/buildiq#2104, seeded with `tests/e2e/ci-seed.sh`): `versionRouting`,
      `non-admin-access`, `schema-access-scopes-rbac` and `save-as-template` 15 passed, 0 failed. The one
      remaining red, "captures an app as an org-local template", was a buildiq bug found in run 13: the capture
      sent each companion schema with its integer `id`, uuid and owner, and OpenRegister refused the record
      (`companionSchemas.0.id should be type 'string'`). Fixed in buildiq#2104 (merged, 608ce3b1).
      Fixtures are already in `tests/e2e/support/appRoles.ts`; RBAC users and
      per-role sessions come from `globalSetup`.
      Partly done (or-08, 5 Dec 2026, NC 34 + PostgreSQL 16.16, OpenRegister main a51ce0bb, buildiq development d821390): `versionRouting` 9.2 is un-skipped in buildiq and green live (4/4, with 9.1/9.3
      and `non-admin-access` 3/3: 9 passed). Still open: the three `schema-access-scopes-rbac` scenarios wait on
      a draft-version schema fixture (the spec header: the version chain carries no `-staging-` schema copy),
      and the `save-as-template` viewer assertion is tracked in buildiq#178. Neither waits on OpenRegister.
      Built and verified (or-07, 5 Dec 2026, NC 34 + PostgreSQL 16.16, OpenRegister main 04caf769) in
      ConductionNL/buildiq#2100, waiting on its merge (MERGE PLEASE queued): `support/draftSchemaChain.ts`
      gives the app a staging version with its own register and schema copy; the three
      `schema-access-scopes-rbac` scenarios are un-skipped and pass 3/3, twice in a row; the
      `save-as-template` viewer test passes. Running them found three buildiq bugs, fixed in the same PR:
      the production Access lock read `version.uuid` (the endpoint serves `id`), `useRole` ignored
      `group:<gid>` entries, and a typed group was dropped by the Access editor. Tick on merge.
- [x] 2.2 ~~Full openbuild e2e suite green.~~ Withdrawn (24 Dec 2026): buildiq's own suite, not an
      OpenRegister read-gate problem. Moved to ConductionNL/buildiq#2607. The history below stays as evidence.
      Measured (or-x5, 6 Dec 2026, NC 34.0.6 + PostgreSQL 16, OpenRegister main 864b3446, buildiq
      development c3acfee + #2104, `ci-seed.sh`; the config's 36 min globalTimeout stops one run at about
      230 of 505 tests, so it ran in four parts): about 365 passed, 68 failed, 56 skipped; the
      `page-editor-coverage` tail and `visual/` (platform snapshots) were not run. Not green, and not an
      OpenRegister read-gate problem: the four RBAC specs this change is about pass 15/15 (2.1). The reds
      group as: an app not on the instance (integriq connection registry 4, docudesk templates 5, no AI
      provider for copilot 2, the hello-world fixture globalSetup seeds only through a container), and
      buildiq's own reds (`widget-placement-editor` 10, `schema-access-scopes` 3, `automations*` 6,
      flow-run specs that need a background worker, `form-dutch-formats`, `form-live-values`,
      `index-views`, `index-saved-views`, `record-restore`, `release-test-gate`, others). Blocked on
      buildiq's suite itself: NOTE in COORDINATOR-QUEUE.md; the remainder belongs to a buildiq change.
      6 Dec 2026 (or-x5): buildiq#2100 (or-07's fixture + three app fixes, refused merge since 5 Dec 19:52Z) merged into buildiq development as dffc06ad after merging development in: vitest 5618 passed, the 2 reds (runtimeEdgeStates 'My approvals: a refused decision') fail on plain development too; eslint clean on the changed files. What is left for 2.1/2.2 is one live run of buildiq development's e2e (the four specs, then the full suite) on NC 34 + PostgreSQL 16; this run had no stack left in its hour.
      6 Dec 2026 (live-4, NC 34.0.6 + PostgreSQL 16, OpenRegister main 4e70e38d, buildiq development 8dd7d4c, `ci-seed.sh`): the reds or-x5 listed, spec by spec. Green now: `widget-placement-editor` 13/13 (buildiq#2114, spec drift), `schema-access-scopes` 6/6 (#2115, OR now advertises creator and condition), `form-live-values` 3/3 (#2116, rule sets start in draft), `form-dutch-formats` 2/2 (#2117, app red: buildiq's slug resolver called `RegisterMapper::find()` with the removed `$_extend`, so no form binding was ever indexed), `release-test-gate` 6/6 (buildiq#2118 + openregister#13290: record tests now reach the version's namespaced schema, and a validate-only verdict names a missing required property). Still red: `record-restore` (the detail sidebar shows two History tabs and the first, the built-in audit trail, has no restore; reads now appear in the history, filtered on branch `app-lane/live-4/record-restore-spec`), `index-views`, `index-saved-views`, and the app-not-installed reds (integriq, docudesk, AI provider). Not ticked: the full suite is not green.
      Open (or-08, 5 Dec): runs after 2.1's fixture; not run in this pass.
      6 Dec 2026 (or-x12, NC 34.0.6 + PostgreSQL 16, OpenRegister main c9e7a3fa, buildiq development fa9e287, `ci-seed.sh`): live-4's three remaining buildiq reds, all buildiq-side, none an OpenRegister read-gate problem. `record-restore` 4/4 twice (buildiq#2126: the fixture cleared the template's own audit tab, the one-tab sidebar has no tab strip, reads left out of the count). `index-saved-views` 2/2 (buildiq#2127: the view list sits in the closed index sidebar). `index-views` REQ-PEC-009 drag order was a real nextcloud-vue bug (CnIndexPage never wired the table's drag to its manual order): fixed in nextcloud-vue#3138, which passes live; it reaches buildiq with the next -dev bump. With nextcloud-vue development, `index-views` REQ-PEC-010 (Board) loses the view toggle; it passes on 2.312.0-dev.14 (NOTE queued). Still not ticked: the full suite has not been run green, and the app-not-installed reds (integriq, docudesk, an AI provider) stay.
      7 Dec 2026 (live-8, NC 34.0.6 + PostgreSQL 16, OpenRegister main 39eb0e7f, buildiq development 69d652f, integriq f28af1e and filinq 75942c6c installed, `ci-seed.sh`, one run with the globalTimeout lifted): the full chromium project in one go, 493 tests in 43.6 min: 381 passed, 20 failed, 77 skipped, 15 not run. None is an OpenRegister read-gate red. Fixed in buildiq spec PRs, each green live (MERGE PLEASE): support-note viewer (#2159), automations REQ-AUTD-003/007 and generateDocument (#2160, 12/12), docudesk REQ-DDT-004/005 (#2161), app-flow-bindings building a version chain on hello-world, which broke REQ-OBR-010, and REQ-OBR-004 counting the demo dataset (#2162). Sandbox only: the flow-run specs (app-flow-bindings, automation-runs, automations-flow-backend) need a background worker and pass with one; iconUpload and app-icon-management's dark slot need files_antivirus (OpenRegister refuses uploads without it, REQ-UMS-001). Waiting on the next nextcloud-vue -dev in buildiq: index-views REQ-PEC-009 (#3138) and page-codes no-match (#3166). Still open: record-restore REQ-BQRR-003 (the create request is logged as read and update by System plus update by admin, with no create entry, so the history shows 4 entries, not 3; NOTE in COORDINATOR-QUEUE.md); not examined: schema-designer-registry-field REQ-BQRF, automation-inbound-triggers REQ-BQTR-002, and widget-placement-editor (a different test fails each run). Not ticked.
      7 Dec 2026 (live-8 run 6, NC 34.0.6 + PostgreSQL 16, OpenRegister main 5173abca, buildiq development cf9d8a8, integriq ea71a83 and filinq 2d449c0 installed, `ci-seed.sh`, cron worker loop, globalTimeout lifted): 493 tests in 41.6 min, 397 passed, 10 failed, 77 skipped, 9 not run. None is an OpenRegister read-gate red. Fixed: inbound mail/webhook automations did not compile (buildiq#2167, merged: the manual trigger carried config keys OpenRegister's preflight refuses). Sandbox only: iconUpload and app-icon-management dark slot (files_antivirus), two performance budgets (php -S). Waiting on buildiq's nextcloud-vue bump past 2.312.0-dev.14: index-views REQ-PEC-009, page-codes no-match. Open: record-restore REQ-BQRR-003 (the on-create System update is audited before the create row, NOTE for an OpenRegister lane), schema-designer-registry-field REQ-BQRF-001, support-note-editor 'a viewer has no support action', and integriq answering 400 instead of 401/403 to an unsigned webhook call (REQ-BQTR-003).
      Open (or-07, 5 Dec): not run in full (109 specs). Run with #2100's specs: `versionRouting`,
      `non-admin-access`, `schema-access-scopes-rbac`, `save-as-template` 13 passed; one existing red,
      `save-as-template` "captures an app as an org-local template" (times out waiting for the
      ApplicationTemplate record; red before #2100 too).

## 3. OpenRegister cleanup (no behavioural change)

- [x] 3.1 `filterObjectsForPermissions()` — remove it, or wire it up. Removing is (verified: lib/Service/Object/PermissionHandler.php (method removed; no remaining callers or test references))
      preferred: the live gate is in SQL and a second, post-load object filter
      would duplicate it. If removed, delete
      `tests/Service/ObjectHandlersIntegrationTest.php:1429-1436` with it.
- [x] 3.2 `docs/features/organisation-roles.md:670,673` — point Read and List at (verified: docs/features/organisation-roles.md)
      `MagicRbacHandler::buildRbacConditionsSql()`. This doc line is part of why
      the dead function looked live.
- [x] 3.3 ~~Post the correction to Conduction/openbuild#76,~~ Withdrawn (24 Dec 2026): Codeberg is retired
      and openbuild's successor buildiq already carries the fix (task 1.1). Original task:
      Post the correction to Conduction/openbuild#76, which currently carries
      the superseded diagnosis.
      Blocked (or-02, 5 Dec): Conduction/openbuild, outside this lane's repositories; BLOCKED in COORDINATOR-QUEUE.md.

## 4. Deferred — investigate before touching

- [x] 4.1 `resolveReadGroupIds()` treats a missing `read` key as broadcast; the
      list path treats it as owner-only. Establish whether `getReadableByUsers()`
      produces a wrong user-visible outcome as a result. Do not change it on the
      asymmetry alone — the same reasoning shortcut is what produced the first
      version of this proposal.
      > 2026-11-25, established from the code, nothing changed. YES, two of its
      > three callers give a wrong outcome for a non-empty block without `read`
      > (e.g. `{"update": ["editors"]}`):
      >
      > - **The list path.** `MagicRbacHandler::ruleConditions()` ("an action
      >   missing from a non-empty authorization block grants nothing") leaves
      >   only the owner admits, so it admits the owner and administrators. `PermissionHandler::anyRuleEntryGrants()` says the same
      >   for a single check.
      > - **`getReadableByUsers()`** answers `[]` for that block, pinned by
      >   `PermissionHandlerDecisionFlowGoldenTest::testAnOwnerOnlyReadTargetsTheOwnerAlone`
      >   ("no read rule is still no targeted list"). The owner is not added: the
      >   owner is only added after a non-null group list.
      > - **`NotifyPushListener::dispatchPushes()`** pushes to each reader, so `[]`
      >   pushes to NOBODY. The owner, the one person the list shows the record to,
      >   gets no live update. This is under-delivery, not a disclosure (the payload
      >   is action, slugs, uuid and version).
      > - **`NotificationRecipientResolver::readableWatchers()`** reads `[]` as
      >   open and keeps EVERY watcher (`NotificationRecipientResolverWatchersTest::testAnOpenReadRuleDropsNobody`).
      >   A watcher who is not the owner (they followed before the block was
      >   tightened, or as an administrator who later lost the role) keeps
      >   receiving notifications about a record the list no longer shows them.
      >   That is over-delivery, a disclosure of whatever the notification carries.
      > - **`ContextChatSubmissionListener`** is NOT affected: it asks
      >   `hasGroupPermission()` for an explicit `public` read first, which a block
      >   without `read` refuses, so the record is never indexed.
      >
      > The fix is a behaviour change on an access path, so it is not made here.
      > Whether `getReadableByUsers()` should answer the owner alone for a non-empty
      > block without `read` (as the list path does) is a question in
      > COORDINATOR-QUEUE.md.

## Withdrawn

- ~~`action: 'create'` → `'read'` in `filterObjectsForPermissions()`~~ — dead code;
  superseded by 3.1.
- ~~`filterUuidsForPermissions()` gates on `delete`~~ — correct; its only caller
  is `deleteObjects()`.
- ~~Add a `users` sentinel~~ — `authenticated` already exists and is specified in
  `openspec/specs/rbac-scopes/spec.md:178`.
- ~~Six-row verification matrix~~ — written to gate a behavioural change that is
  no longer proposed. Task 1.3 carries the verification that is still owed.

## Evidence

Measurement trail in Conduction/openbuild#76; corrected reasoning in `design.md`.
