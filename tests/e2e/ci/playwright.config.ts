/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CI PLAYWRIGHT CONFIG — a deliberately small, always-green spec set.
 *
 * WHY A SECOND CONFIG EXISTS
 * --------------------------
 * The root config points `testDir` at the whole of `tests/e2e`, which is 64
 * spec files / 383 tests (measured 2026-08-16 with `playwright test --list`
 * from `git archive HEAD`; the prose said 58 and had gone stale, which is why
 * this line now names the command that produced it). Several of them write
 * fixtures, shell out to `occ`, or capture
 * documentation screenshots. Turning `enable-playwright` on against that set
 * would have produced a red job on the first run, and a gate that is red on
 * arrival is a gate nobody turns on — which is how this repo ended up with an
 * E2E job that had never succeeded.
 *
 * So the job starts from a floor that CAN be green, and the floor grows. The
 * shared workflow resolves `<playwright-test-path>/playwright.config.ts` first
 * and only falls back to the root one, so pointing `playwright-test-path` at
 * `tests/e2e/ci` selects THIS config and therefore this `testDir`.
 *
 * WHAT BELONGS HERE
 * -----------------
 * A spec belongs here when it is hermetic against a freshly-installed
 * Nextcloud: it creates whatever it needs, cleans up after itself, needs no
 * `occ`, no docker, and no pre-seeded data. Anything else stays in the root
 * suite and is run deliberately.
 *
 * HOW THE SET GROWS — `testDir: '..'` + AN EXPLICIT `testMatch` ALLOW-LIST
 * -----------------------------------------------------------------------
 * The floor used to be "whatever file sits in `tests/e2e/ci/`", which meant
 * growing it required MOVING files and rewriting their relative imports. It is
 * now an explicit allow-list rooted at `tests/e2e`, so a spec is admitted by
 * naming it here — a one-line, reviewable diff that says exactly which file
 * started running and can be reverted just as precisely.
 *
 * The shared workflow runs `npx playwright test --config="$CONFIG"` with NO
 * positional path filter (quality.yml, "Run Playwright tests"), so this
 * config's `testDir` + `testMatch` are the only things deciding what executes.
 * `playwright-test-path` selects the config and asserts the directory is
 * non-empty; it does not scope the run.
 *
 * ⚠️ ADMISSION CRITERIA — all four, checked per file, and the last two are the
 * ones that matter most because a suite can be GREEN and still assert nothing:
 *
 *   1. Hermetic: no `occ`, no docker, no pre-seeded fixtures.
 *   2. Non-mutating, or self-cleaning: no `.fill()`/save/delete path that
 *      leaves rows behind. All four files admitted below only navigate, open a
 *      modal, and read — they write nothing.
 *   3. NO UNCONDITIONAL-PASS DEGRADATION. A spec that wraps its assertions in
 *      `if (await x.isVisible().catch(() => false)) { … }` with no `else`
 *      PASSES WITHOUT ASSERTING when the data is absent. That is worse than a
 *      skip, because gate-19 counts its `@e2e` refs as live coverage and the
 *      run list shows a ✓. `tests/e2e/workflows/dsar-cases.spec.ts` (21 refs)
 *      is built that way and is deliberately NOT admitted.
 *   4. NO SEED-DEPENDENT `test.skip()`. The `spec-coverage/mdm-*.spec.ts` files
 *      state in their own headers that they "degrade to test.skip()" without a
 *      seed, and CI's own log confirms it every run:
 *        `pipelinq/masterEntity not found — MDM fixture skipped; MDM specs
 *         will self-skip.`
 *      Admitting them would raise the executed count while covering nothing.
 *
 * ⚠️ CRITERION 2 HAS TWO BRANCHES AND ONLY ONE HAD EVER BEEN USED.
 * ---------------------------------------------------------------
 * "Non-mutating, OR self-cleaning" — every file admitted before 2026-08-16 took
 * the first branch, and the sentence that followed it ("All four files admitted
 * below only navigate, open a modal, and read — they write nothing") described
 * that accident as though it were the rule. It is not the rule: a spec that
 * seeds what it needs and removes it again satisfies criterion 2 by its second
 * branch, and refusing those made the whole write path unmeasurable.
 *
 * That mattered, because it is not a small corner. Measured on `development`
 * `cbb0c813` with `playwright test --list` run from `git archive HEAD` (which
 * reproduces CI's `Running N tests` exactly): the repo holds **64 spec files /
 * 383 tests**, and this allow-list ran **9 files / 44 tests — 14 % of the files
 * and 11 % of the tests**. openregister is the foundation repo for 18 apps, and
 * a green E2E column that speaks for an eighth of the suite is worth less than
 * it looks. Every remaining create/update/delete assertion in the repo sat on
 * the far side of a criterion that had been read one branch too narrowly.
 *
 * ⚠️ AND THE INSTANCE IS DISPOSABLE, WHICH IS THE OTHER HALF.
 * The objection to admitting a fixture-writing spec is that it corrupts the
 * instance for whatever runs next. That is true of the SHARED dev container on
 * :8080 — which is why these specs cannot be rehearsed there — and it is not
 * true here: `quality.yml`'s `playwright` job runs on its own `ubuntu-latest`
 * runner with its own `postgres:16` service container and its own Nextcloud
 * checkout, created and destroyed per run. Nothing outside the job can see what
 * a spec writes. The constraint that kept these files out was a constraint on
 * REHEARSING them locally, not on running them in CI, and the two were being
 * treated as one.
 *
 * `tests/e2e/_fixtures.ts` already implements the discipline criterion 2's
 * second branch asks for: every entity is namespaced `e2e-<Date.now()>` so two
 * runs cannot collide, and `afterAll` deletes exactly what `beforeAll` seeded.
 *
 * ⚠️ `baseURL` comes from the shared resolver, which accepts CI's `BASE_URL`
 * and has NO localhost default — a default would silently target the shared dev
 * container. See tests/e2e/base-url.ts.
 */

import { defineConfig, devices } from '@playwright/test'
import * as path from 'path'
import { resolveBaseUrl } from '../base-url.ts'

export default defineConfig({
	// Rooted at `tests/e2e` so the allow-list below can admit a spec without
	// moving it (and without rewriting its `../.auth` / `../base-url` imports).
	testDir: '..',
	// EXPLICIT ALLOW-LIST — nothing runs unless it is named here. This is what
	// keeps `testDir: '..'` from silently pulling in the other 52 spec files,
	// including `api-direct/**` (25 files / 199 tests — Newman's job, not
	// Playwright's), `visual/**` (5 files, opt-in project, host-font-specific
	// baselines) and `docs-screenshots` (journeydoc capture).
	testMatch: [
		// The original floor.
		'ci/*.spec.ts',
		// Admitted 2026-08-10. Genuine behavioural UI specs that assert named
		// items — a page heading by text, a primary action button by
		// accessible name — not just "a container rendered". Each was checked
		// against all four criteria above: zero `test.skip`, zero
		// conditional-assert guards, and zero write paths.
		'manifest-shell.spec.ts',
		'spec-coverage/core-list-pages.spec.ts',
		'spec-coverage/admin-settings-pages.spec.ts',
		'spec-coverage/feature-pages.spec.ts',
		// Admitted 2026-08-11. Behavioural (not render-only) specs for the
		// Features & Roadmap surface. Checked against all four criteria: no
		// `test.skip`, no conditional-assert guards, and its ONE write (the
		// `features_roadmap_enabled` app-config key) is made and removed inside
		// a single test's `finally`. Its outbound GitHub call is stubbed with
		// `page.route()`, so admitting it adds no external network dependency.
		'spec-coverage/features-roadmap-surface.spec.ts',
		// Admitted 2026-12-07. The modal host builds no modal on a page load
		// (entity-management-modals), with an open/close control on the same
		// page. Read-only: Add source is opened and cancelled, nothing saved.
		'spec-coverage/modal-host-on-demand.spec.ts',
		// Admitted 2026-12-07. Delete dialogs that decide before they delete
		// (entity-management-modals): the delete-schema usage check with an
		// unused-schema control, and a refused application delete retried.
		// Seeds and removes its own register, schemas, object and application
		// in try/finally; one stubbed 500 on the first DELETE only.
		'spec-coverage/entity-modals-delete-checks.spec.ts',
		// Admitted 2026-12-07. A source's edit and delete modals
		// (entity-management-modals). Each test seeds its own source over the
		// API and afterAll removes them; the one refused save is a stubbed 500
		// on that single PUT. No `test.skip`, no conditional-assert guards.
		'spec-coverage/entity-modals-source.spec.ts',
		// Admitted 2026-12-07. What the Roadmap tab draws from the issues the
		// proxy returns (order, markdown, sanitiser, label blocklist and
		// colours). Read-only: no writes at all, and the proxy is stubbed with
		// `page.route()`, so no external network call. No `test.skip`, no
		// conditional-assert guards. 6/6 green against NC34 + PostgreSQL 16.
		'spec-coverage/features-roadmap-items.spec.ts',
		// Admitted 2026-12-07. The admin opt-out for Features & roadmap: the
		// entry, the route and the proxy with `features_roadmap_enabled` off,
		// against the default as its control. Its only write is that key,
		// deleted again in `finally`; the proxy is stubbed with `page.route()`.
		'spec-coverage/features-roadmap-opt-out.spec.ts',
		// Admitted 2026-12-07. Where the Features & roadmap entry sits (above
		// the settings rows) and what its panels are called in English, with
		// Dutch as the control. Its only write is the admin's own language,
		// put back in `finally`; the proxy is stubbed with `page.route()`.
		'spec-coverage/features-roadmap-chrome.spec.ts',
		// Admitted 2026-12-07. The route without its features initial state:
		// the test strips that state from the intercepted HTML itself, so it
		// does not depend on what the server carries. Read-only; the proxy is
		// stubbed with `page.route()`.
		'spec-coverage/features-roadmap-missing-state.spec.ts',
		// Admitted 2026-12-08. The Features panel's order and docsUrl links,
		// fed by swapping the route's features initial state in the
		// intercepted HTML, and the route's chrome in Dutch. Its only write is
		// the admin's own language, put back in `finally`; the proxy is
		// stubbed with `page.route()`.
		'spec-coverage/features-roadmap-features-tab.spec.ts',
		// Admitted 2026-12-07. The data quality (MDM) pages: navigation group,
		// register/schema selector, KPI cards and histogram, the lowest-quality,
		// duplicate and master-entity listings with paging, the golden-record
		// panel and queue health. Every MDM read is answered by `page.route()`
		// with a fixed envelope, so it needs no pipelinq seed; read-only, and
		// each test fails if a page sends anything but GET.
		'spec-coverage/mdm-frontend-views.spec.ts',
		// Admitted 2026-12-07. The MDM merge wizard (preview, mandatory reason,
		// execute, refused preview), the Merge operations page with its reverse
		// window, and the register/schema selection in the address. Every MDM
		// request, writes included, is answered by `page.route()` and its body
		// asserted; nothing reaches the database.
		'spec-coverage/mdm-merge-ui-views.spec.ts',
		// Admitted 2026-12-07. The MDM conflict-resolution modal: only the
		// disagreeing attributes, save enabled by a choice, a persistent choice
		// (trust rule + recompute), a one-off override, a refused save and the
		// empty state. Every request is answered by `page.route()` and the
		// write bodies are asserted; nothing reaches the database.
		'spec-coverage/mdm-conflict-resolution-views.spec.ts',
		// Admitted 2026-12-07. The DSAR case detail on the GDPR page: deadline
		// and pack tier display, lifecycle controls per state, a transition, and
		// the regulator-reference guard on finalising. Case, pack and writes are
		// answered by `page.route()` and the write bodies asserted; nothing
		// reaches the database.
		'spec-coverage/dsar-case-detail-views.spec.ts',
		// Admitted 2026-12-07. The DSAR case list on the GDPR page: the Cases
		// tab, pack-supplied labels (two packs), the overdue, status and handler
		// filters and the empty state. List and pack answered by `page.route()`;
		// read-only.
		'spec-coverage/dsar-case-list-views.spec.ts',
		// Admitted 2026-12-07. The dashboard sidebar starts closed and opens
		// with Nextcloud's toggle on a fresh page load, the registers overview
		// keeps its open sidebar, and the register filter scopes the totals.
		// Seeds one schema and two registers and removes them in afterAll; no
		// `test.skip`, no conditional-assert guards.
		'spec-coverage/dashboard-sidebar-default-state.spec.ts',
		// Admitted 2026-12-07. The platform administration dialogs on the
		// admin page: the LLM dialog fills from the stored settings and stays
		// open on a refused save; clear cache reports, closes and reopens idle.
		// Every settings read and write is answered by `page.route()`, so the
		// instance's settings and caches are never touched.
		'spec-coverage/platform-administration-views.spec.ts',
		// Admitted 2026-12-07. Mass validate dialog (platform-administration-modals):
		// the mass-validate request is answered by `page.route()`, no object is re-saved.
		'spec-coverage/mass-validate-dialog.spec.ts',
		// Admitted 2026-12-07. Copy-object and upload modals (entity-management-modals),
		// driven from the Tables page; seeds one register, schema and object, removed in afterAll.
		'spec-coverage/entity-modals-copy-upload.spec.ts',
		// Admitted 2026-12-07. Purge dialog selection on the Deleted page; list and purge
		// answered by `page.route()`, nothing is purged.
		'spec-coverage/deleted-purge-selection.spec.ts',
		// Admitted 2026-12-07. Mass delete on the Tables page reports both counts
		// and stays open when some deletes are refused (refusals made with
		// `page.route()`), and closes by itself when none are. Seeds one register,
		// schema and five objects per test, removed in afterAll.
		'spec-coverage/mass-delete-partial.spec.ts',
		'spec-coverage/register-languages-editor.spec.ts',
		// Admitted 2026-12-07. Saved views in the /tables sidebar (save, load,
		// delete, favorite, list filter, default view). Seeds its own schema,
		// register, objects and views, removed in afterAll.
		'spec-coverage/saved-search-views-sidebar.spec.ts',
		// Admitted 2026-12-12. The save form's "Show as" choices (saved-search-views):
		// calendar refused without a date field, Board and Calendar field pickers.
		// Seeds two schemas, a register and two objects, removed in afterAll;
		// saves nothing. No `test.skip`, no conditional asserts.
		'spec-coverage/saved-search-views-save-form.spec.ts',
		// Admitted 2026-12-07. Action menus mounted on demand (admin-list-views):
		// register and schema cards, and an Audit trails row. Writes one
		// register, three schemas and one object in beforeAll, removed in
		// afterAll. No `test.skip`, no conditional-assert guards (the only
		// branch steps the list pager until the seeded card is on screen).
		'spec-coverage/admin-list-views-actions.spec.ts',
		// Admitted 2026-12-12. Header filter and sort on the schemas and registers
		// tables (admin-list-views). Writes three schemas and three registers in
		// beforeAll, removed in afterAll. No `test.skip`, no conditional asserts.
		'spec-coverage/admin-list-views-header-filter.spec.ts',
		// Admitted 2026-12-15. document-store-status (file-actions) reads the
		// settings API and checks the page shows it; field-access-editor adds
		// two properties through the form and checks the server enforces them
		// (row-field-level-security). Both hermetic, no skips, run 3/3 green on
		// NC34 sqlite and red under mutation. schema-rename stays out: red on the sandbox.
		'document-store-status.spec.ts',
		'field-access-editor.spec.ts',
		// Admitted 2026-12-15. Filter-sidebar toggle on the Webhooks page
		// (admin-list-views). Read-only, no `test.skip`, no conditional asserts.
		'spec-coverage/admin-list-views-sidebar-toggle.spec.ts',
		// Admitted 2026-08-16. The first specs here to take criterion 2's SECOND
		// branch — they write, and they clean up after themselves. Until now the
		// CI floor could not fail on a create, an update or a delete at all: the
		// nine files above navigate and read, so persistence was the one thing
		// the E2E column never spoke about. These three assert it end to end
		// (POST → fresh GET returns the submitted values → the row renders →
		// DELETE → GET is >=400 and the row is gone), which is the guarantee the
		// shell specs cannot reach.
		//
		// Checked per file against all four criteria:
		//   1. Hermetic — each seeds its own register/schema/object through the
		//      documented REST controllers. No `occ`, no docker, no pre-seeded
		//      data. (`core-crud.spec.ts` is NOT admitted for exactly this
		//      reason: it hard-codes "the larpingapp register (id=8, schema=18)".)
		//   2. Self-cleaning — `_fixtures.ts` namespacing plus an `afterAll` that
		//      re-resolves by slug when a mid-run failure lost the id, so an
		//      aborted run still tears its fixtures down.
		//   3. No conditional-assert guards — zero `isVisible().catch(() => false)`
		//      in all three files.
		//   4. Their `test.skip()`s are NOT seed-dependent. Each is
		//      `test.skip(<id> === null)` inside a `mode: 'serial'` describe: a
		//      cascade guard that can only fire when the CREATE step in the same
		//      file already failed, which is a red run, not a quiet one. No skip
		//      here is reachable on a healthy instance.
		//
		// 📌 `object-crud.spec.ts` carries one pre-existing `test.fixme` — the
		// Add Object modal's CodeMirror form is not deterministically fillable
		// headlessly. It is admitted WITH that fixme visible in the skip column
		// rather than deleted: a declared gap that reports as a non-pass is the
		// honest shape, and hiding the file to keep the skip count at zero would
		// be the invisible pass this config exists to refuse.
		'crud/register-crud.spec.ts',
		'crud/schema-crud.spec.ts',
		'crud/object-crud.spec.ts',
		// Admitted 2026-08-16, in a SEPARATE commit so the three files above keep
		// an isolated CI verdict.
		//
		// ⚠️ THIS FILE WAS FIRST REFUSED ON THE STRENGTH OF ITS OWN HEADER, AND
		// THE HEADER IS STALE. The refusal read: "it carries `test.fixme` blocks
		// for real defects — see its BUG LIST". The file contains **zero**
		// `test.fixme` calls (`grep -cE '^\s*test\.fixme\(' -> 0`). Its BUG LIST
		// describes three defects — soft-deleted objects never appearing in
		// GET /api/deleted, restore returning 200 while restoring nothing, and
		// `_includeDeleted=true` returning 500 — that are each annotated
		// `// BUG-N (FIXED)` in the code beside the test, with the root cause
		// (DeletedController.index() searching without a register/schema context,
		// so it never reached the per-register/schema magic tables). The three
		// tests are LIVE REGRESSION LOCKS on that fix, not disabled reports of it.
		//
		// Reading the prose instead of the code is the failure mode this repo has
		// paid for repeatedly: an explanation of a pattern matches the pattern.
		// The correction is recorded here rather than quietly applied.
		//
		// Against the four criteria: hermetic and self-seeding through
		// `_fixtures.ts` (register + schema + object per describe block);
		// self-cleaning, including a hard `DELETE /api/deleted/{uuid}` in
		// `afterAll` so a soft-deleted fixture cannot survive the run; zero
		// conditional-assert guards. Its single `test.skip` —
		// `test.skip(trails.length === 0, 'no audit trail entries to render')` —
		// sits downstream of two tests in the same file that assert the "create"
		// and "update" audit entries EXIST unconditionally, so a broken audit
		// trail fails loudly before this skip is ever reachable.
		'workflows/object-lifecycle-workflows.spec.ts',

		// Admitted 2026-09-11 with the change it covers (#3601, declarative
		// lifecycle conditions). It is the only proof that a refused condition
		// refuses on the REAL save path: every unit test drives the listener
		// with a mocked schema mapper, and the defect this change found (a
		// broken condition stored anyway, then evaluated as a truthy literal)
		// was invisible to all of them.
		//
		// Checked per criterion:
		//   1. Hermetic: seeds through `_fixtures.ts`. The one file it reads
		//      from disk is lib/Settings/openregister_mock_register.json, which
		//      ships in the repo; it needs no pre-seeded rows, occ or docker.
		//   2. Self-cleaning: records every object it creates and, in afterAll,
		//      soft-deletes then hard-deletes each via /api/deleted/{uuid}
		//      before dropping its schema and register, the same shape as the
		//      spec above.
		//   3. No conditional asserts: every assertion is unconditional, and
		//      each refusal is re-read so a 422 that wrote anyway still fails.
		//   4. No test.skip at all.
		'workflows/lifecycle-conditions.spec.ts',

		// Admitted 2026-09-11 with the change it covers (lifecycle-auto-
		// transitions, `autoWhen` / `executionMode`). It is the only proof that
		// an automatic move is applied through the REAL write path before a
		// response is produced: every PHPUnit test in this change drives
		// `AutoTransitionPass`/`AutoTransitionRunner` directly or through a
		// mocked schema mapper, so none of them can catch a regression in the
		// HTTP round trip itself — e.g. a controller that stopped returning the
		// pass-drained entity and started returning the pre-drain one instead.
		//
		// Checked per criterion:
		//   1. Hermetic: seeds one register/schema through `_fixtures.ts`, with
		//      the whole `x-openregister-lifecycle` annotation declared inline
		//      in the file. No `occ`, no docker, no pre-seeded rows.
		//   2. Self-cleaning: records every object it creates and, in afterAll,
		//      soft-deletes then hard-deletes each via /api/deleted/{uuid}
		//      before dropping its schema and register — the same shape as the
		//      spec above.
		//   3. No conditional asserts: every assertion is unconditional, and
		//      each automatic move is re-read after the triggering response so
		//      a response that lied about the state cannot pass.
		//   4. No test.skip at all.
		'workflows/lifecycle-auto-transitions.spec.ts',

		// Admitted 2026-09-11 with the change it covers: the object detail
		// view's Metadata tab, which is the only place openregister's own UI
		// draws an object's resolved archival decision. It is the only proof
		// that the decision reaches a screen: the API specs read `_retention`
		// over HTTP, which was never the part that was missing.
		//
		// Checked per criterion:
		//   1. Hermetic: seeds its own register, schema (with the
		//      `x-openregister-archival` annotation inline) and object through
		//      `_fixtures.ts`, and its own Dutch-language user through the OCS
		//      provisioning API. No occ, no docker, no pre-seeded rows, and it
		//      does not lean on seed.sh's accounts.
		//   2. Self-cleaning, by the second branch. An archival object refuses
		//      DELETE with 403, and that refusal is decided from the schema's
		//      CURRENT annotation, so `afterAll` strips the annotation first and
		//      then removes the object (soft, then hard via /api/deleted/{uuid}),
		//      the schema, the register and the user. Verified on an isolated
		//      instance: no row, schema, register or user survives a run.
		//   3. No conditional asserts: every assertion is unconditional, and the
		//      expected values come from the fixture and the row's `created`,
		//      never from the `_retention` block under test.
		//   4. No test.skip at all.
		'object-metadata-archival.spec.ts',
		// Admitted 2026-09-11 with the fix it covers: `@self._retention` now
		// reads the same on create, update, patch and GET. Every unit test
		// drives the resolver or the read path's strip on its own, and only an
		// HTTP round trip can show two verbs answering in different shapes.
		//
		// Checked per criterion:
		//   1. Hermetic: seeds its own register and annotated schema through
		//      the REST controllers. No occ, no docker, no pre-seeded rows.
		//   2. Self-cleaning, even though its rows are archival. `afterAll`
		//      first drops `x-openregister-archival` from the schema, which is
		//      the way out the refusal's own hint names, then deletes each
		//      object (soft, then hard via /api/deleted/{uuid}), the schema
		//      and the register. Nothing is left in the registers list.
		//   3. No conditional asserts: every assertion is unconditional.
		//   4. No test.skip at all.
		'workflows/archival-retention-shape.spec.ts',

		// Admitted 2026-08-29. The ADR-111 demo-data step, which had no coverage
		// here at all: this file shipped to development with the setup wizard and
		// never ran, because nothing runs unless it is named in this list. It is
		// the only check that the wizard's install WRITES something — the defect
		// this programme already shipped once was an import that reported success
		// and seeded zero objects, which every mocked unit test passed.
		//
		// Checked per criterion:
		//   1. Hermetic — it seeds nothing beforehand and depends on no
		//      pre-seeded data. It drives the app's own documented setup
		//      contract (`/api/setup/status`, `/api/setup/action/{id}`) from
		//      inside the authenticated admin page, which is also the only
		//      vantage point that can show the AuthorizedAdminSetting middleware
		//      admitting a real session.
		//   2. Self-cleaning — it takes this criterion's SECOND branch. The
		//      install is real and creates the eight demo registers, so its
		//      `afterAll` deletes them, resolved by SLUG so an aborted run still
		//      tears down. Without that they would land in the lists the specs
		//      above assert on, which is precisely why the CI seed settles the
		//      demo-data decision as *skipped* rather than installing it.
		//   3. No conditional-assert guards — zero `.catch(() => false)` in the
		//      assertions. The only `.catch()` calls are in the teardown, where
		//      a failed cleanup must not fail a passing run.
		//   4. No `test.skip` at all, so nothing here is skippable on a healthy
		//      instance.
		//
		// ⚠️ It carries `test.slow()` on the install arm deliberately: that arm
		// is a REAL import, measured at 42.8s on dossiq and 49.6s on shillinq,
		// and it exceeded the 30s default on one run before the annotation.
		'spec-coverage/demo-data-setup-step.spec.ts',

		// Admitted 2026-09-11 with the archival e2e coverage it carries. Nothing
		// here touched archival or retention: the resolved `@self._retention`
		// decision, the record-state vocabulary and the Retention settings section
		// were unit-tested only, and the one archival spec on disk
		// (`workflows/archival-transfer-hardening.spec.ts`) skips all three of its
		// tests unless `OR_EDEPOT_*_FIXTURE` names pre-existing rows, so it
		// executes nothing on a fresh instance and is correctly NOT admitted.
		//
		// Checked per criterion:
		//   1. Hermetic — seeds its own register, schemas and objects through the
		//      documented REST controllers. No occ, no docker, no pre-seeded data.
		//   3. No conditional-assert guards — zero `.catch(() => false)` in any
		//      assertion. The only `.catch()` calls are inside `_fixtures.ts`
		//      teardown helpers.
		//   4. No `test.skip` at all, conditional or otherwise.
		//
		// ⚠️ CRITERION 2 IS THE ONE THAT NEEDS SAYING OUT LOUD, because this file
		// CANNOT fully satisfy it and that is the behaviour under test, not an
		// oversight. `DELETE /api/objects/...` on a schema declaring
		// `x-openregister-archival` is refused with 403 for every HTTP caller —
		// the sanctioned removal path is `occ openregister:objects:purge --apply
		// --force`, which criterion 1 rightly forbids — so the seeded archival
		// rows, and the schema and register holding them, stay behind. A spec that
		// tore them down would be a spec proving the archival gate does not hold.
		//
		// This is admissible on the reasoning this config already sets out above:
		// the CI instance is created and destroyed per run on its own runner with
		// its own postgres service, so nothing outside the job can see what is
		// left. Every entity carries the `e2e-<timestamp>` prefix, and the ONE
		// piece of instance state the file writes — the `objectArchiveRetention`
		// setting — is read first and written back at the end of the same test.
		'archival-retention.spec.ts',

		// Admitted 2026-10-05. The first executed browser test for seven manifest
		// pages: EntitiesIndex, OperationsConsoleIndex and the five data quality
		// pages. Their only screenshots sit under visual/**, which this config
		// does not collect, so CI had never opened them.
		//
		// Checked per criterion:
		//   1. Hermetic: it seeds nothing and needs no occ, docker or seed data.
		//      Each page is asserted in the state it draws on a fresh instance.
		//   2. Non-mutating: it navigates and reads, and writes nothing.
		//   3. No conditional asserts: every assertion is unconditional.
		//   4. No test.skip at all.
		'spec-coverage/quality-and-operations-pages.spec.ts',
		// Admitted 2026-11-25 with the task that wrote it (modelling-composite-
		// identity 4.3), at the path the task names rather than under ci/.
		//
		// Checked per criterion:
		//   1. Hermetic: it creates its own register, schema and case through
		//      the REST controllers; the reader without access is the seeded
		//      e2e-other. No occ, no docker, no pre-seeded data.
		//   2. Self-cleaning: the case, the schemas and the register go in
		//      afterAll, including a schema a failed refusal let through.
		//   3. No conditional asserts: every assertion is unconditional.
		//   4. No test.skip at all.
		'object-by-key.spec.ts',
		// Admitted 2026-12-10 (app-connections), with integriq installed by
		// tests/e2e/ci/seed.sh. Each scenario is read off the Connections page:
		// titles in declared order, the status and message cells, the Open
		// settings links followed into the admin settings, Add integration, and a
		// GitHub token saved through the API tokens section.
		//
		// Checked per criterion:
		//   1. Hermetic: it seeds one row of another app in integriq's registry
		//      and needs nothing else beyond integriq's own sync.
		//   2. Self-cleaning: that row is deleted in a `finally`; the GitHub
		//      token is put back, unmasked, through the provisioning API.
		//   3. No conditional asserts: every assertion is unconditional.
		//   4. No test.skip at all.
		'connections-page.spec.ts',
		// Admitted 2026-12-12 (saved-search-views tree, schema-catalogue-metadata).
		// tree-view: a department tree is browsed with the mouse and by keyboard,
		// a record opens from it and closing it returns to the tree as it was left.
		// schema-catalogue-metadata: a classification chosen on the Catalogue tab
		// is saved, and the table's Classification header filter keeps only it.
		//
		// Checked per criterion:
		//   1. Hermetic: each makes its own register, schemas, objects and view.
		//   2. Self-cleaning: all of it is deleted in afterAll.
		//   3. No conditional asserts: every assertion is unconditional.
		//   4. No test.skip: the tree view's save is asserted, not skipped on.
		'tree-view.spec.ts',
		'schema-catalogue-metadata.spec.ts',
	],
	globalSetup: path.resolve(__dirname, '../global-setup.ts'),
	timeout: 45_000,
	expect: { timeout: 15_000 },
	fullyParallel: false,
	// One retry in CI absorbs a genuinely slow first paint on a cold runner
	// without hiding a real failure — a broken assertion fails twice.
	retries: process.env.CI ? 1 : 0,
	workers: 1,
	// This is the config the shared workflow actually loads (it resolves
	// `${playwright-test-path}/playwright.config.ts` — here `tests/e2e/ci` —
	// before falling back to the app-root one), so the timeout belongs here.
	// The job is `timeout-minutes: 45`, and a job cancelled by that cap
	// produces NO verdict: Playwright never prints its tally, the
	// `if: failure()` trace upload never fires, and the `if: always()` report
	// upload does not run on a cancelled job either — which would undo the
	// reporter and outputDir fixes noted just below, since a cancelled job
	// uploads nothing however correct the paths are. Measured overhead before
	// `Run Playwright tests` starts is 2.0-2.4 min and the uploads after it
	// take seconds, so 38m keeps ~7 min of margin.
	globalTimeout: 38 * 60_000,
	reporter: [
		['list'],
		// The shared workflow uploads `tests/e2e/playwright-report/` as the
		// `playwright-report` artifact. With `list` as the only reporter that
		// directory was never created, so the artifact was empty on every run.
		[
			'html',
			{
				open: 'never',
				outputFolder: path.resolve(__dirname, '../playwright-report'),
			},
		],
	],
	// ⚠️ MUST stay `tests/e2e/test-results`. This was `../test-results-ci`, and
	// the shared workflow's "Upload Playwright traces" step globs exactly
	// `tests/e2e/test-results/` — so Playwright wrote trace.zip, the failure
	// screenshot and error-context.md on every red run, and the upload matched
	// nothing and said so quietly (`if-no-files-found: ignore`). Six flaky and
	// two hard-failing runs of flow-controls.spec.ts were diagnosed from job
	// logs alone because the traces that existed on the runner were discarded.
	outputDir: path.resolve(__dirname, '../test-results'),

	use: {
		baseURL: resolveBaseUrl(),
		extraHTTPHeaders: {
			'OCS-APIRequest': 'true',
			Authorization: `Basic ${Buffer.from(
				`${process.env.ADMIN_USER || process.env.OR_USER || 'admin'}:${
					process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
				}`,
			).toString('base64')}`,
			// How a basic-auth client tells Nextcloud it is an API client and
			// not a browser form. Without it every route that does not carry
			// #[NoCSRFRequired] (the settings declarations, the destruction
			// lists, the calculation trial, every write the app guards) answers
			// 412 before the controller runs, and the spec fails on the
			// framework rather than on the behaviour it is about.
			'OCS-APIRequest': 'true',
		},
		// `retain-on-failure`, not `on-first-retry`. With `retries: 1` a FLAKE is
		// exactly the case where attempt 1 fails and attempt 2 passes — and
		// `on-first-retry` traces the RETRY, so the only attempt it ever
		// captured was the one that worked. flow-controls.spec.ts failed its
		// first attempt on 6 of 8 runs and every trace on disk was of a green
		// run. This keeps the trace of whichever attempt actually failed.
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},

	projects: [
		{
			name: 'chromium',
			use: { ...devices['Desktop Chrome'] },
		},
	],
})
