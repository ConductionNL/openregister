# Open openspec task triage, 7 Dec 2026

Source: every unticked task (`- [ ]`) in every open change (archive skipped) of 20 fleet apps, read from fresh sparse clones (openregister on main, the rest on development), plus `BLOCKED-EXTERNAL.md` of the il3 state branch. 319 tasks. Groups: 1 CLOUD (a sandbox lane can finish it), 2 LOCALHOST (laptop demo host), 3 RUBEN (a person), 4 EXTERNAL (outside party or credential).

Read-only triage: nothing was committed. Classification calls on borderline rows are noted under "Judgement calls" at the end.

## Summary

| app | CLOUD | LOCALHOST | RUBEN | EXTERNAL | total |
|---|---:|---:|---:|---:|---:|
| decidiq | 0 | 0 | 5 | 0 | 5 |
| dossiq | 9 | 19 | 18 | 10 | 56 |
| filinq | 1 | 0 | 1 | 6 | 8 |
| hermiq | 3 | 1 | 3 | 9 | 16 |
| humaniq | 0 | 0 | 0 | 7 | 7 |
| integriq | 6 | 4 | 7 | 28 | 45 |
| keepiq | 0 | 0 | 19 | 5 | 24 |
| launchpad | 0 | 1 | 0 | 0 | 1 |
| learniq | 0 | 0 | 1 | 0 | 1 |
| opencatalogi | 5 | 7 | 5 | 0 | 17 |
| openregister | 26 | 17 | 45 | 1 | 89 |
| pipelinq | 0 | 3 | 1 | 0 | 4 |
| portaliq | 0 | 4 | 0 | 0 | 4 |
| shillinq | 2 | 5 | 2 | 1 | 10 |
| stackiq | 0 | 1 | 0 | 1 | 2 |
| thematiq | 1 | 6 | 23 | 0 | 30 |
| **total** | **53** | **68** | **130** | **68** | **319** |
| apps with no open task | buildiq, larpinq, planninq, versioniq |||||

## 1. CLOUD (53 tasks)

Clusters, largest first:

- **build the dependency first (Ruben rule: do not park)** (11): each waits on fleet code a lane can build: integriq property sources and filinq LibreSign (T05), decidiq mandate registry (T12), nc-vue template slots (7.2), schema-edit audit trail (2.2), sharedWith migration for keepiq dashboards and OR credentials/flows (8.3), ADR-091 app-authority reads in dossiq and integriq before the RBAC flip, keepiq credential share UI, nc-vue flow share panel (draw its board first)
- **parity and citation bookkeeping** (7): doc/spec edits across market-intelligence and the change files; close as rows land and changes archive
- **openregister legacy quality burn-down** (6): whole-tree phpmd/phpstan/hydra-gate debt, code only; multi-PR sweep
- **openregister unit-test coverage** (6): tests plus pcov measurement, runs in a sandbox
- **opencatalogi SPARQL endpoint** (5): code, docs, parity row; the live query runs on the lane's own NC 34 stack
- **integriq retires its flow schema** (5): descriptor edits, version bump, hydra-gates contract regen; relocation of the old openconnector flow schema is integriq code
- **single follow-ups** (5): filinq 3.4 re-check once openregister#13627 is on OR main; GO source with empty credential placeholders (ADR-003, allowed now); port to branch test/anonimiseren-bij-de-bron-or; fix the 68 failing buildiq e2e tests; kvk header: add three boards to kvk-demo compdiff tsv and fix dossiq Meer/Weigeren variant
- **shared organisation adoption in leaf apps** (3): each consuming app migrates off its own organization schema in its own repo; live anonymous read on a sandbox stack
- **hermiq hydra console leaves** (3): lands once the hydra repo ships the `hydra` register and `stage` schema; then the skipped Playwright case runs on a sandbox
- **dossiq DMN stack retirement** (2): premise re-read 5 Dec: OpenRegister stores named tables now, so the retire is code; T08 follows it

| app | change | task | what | why this group / what unblocks it |
|---|---|---|---|---|
| dossiq | competitor-parity-2026-09 | 14 | Re-run the re-read when the register's batch 7 and 9 rows land | parity and citation bookkeeping |
| dossiq | competitor-parity-2026-09 | 21 | Ask the corpus lane for the missing priority row, in D14's own words, and rate every driven column for it | parity and citation bookkeeping |
| dossiq | competitor-parity-2026-09 | 22 | Carry the two rating corrections above back to the discovery lanes: C-intake-23 and C-search-6 | parity and citation bookkeeping |
| dossiq | dossiq-decisions-to-decidiq | L37 | Waiting on Q-dossiq-L6-4 (open, 10 Oct): OpenRegister's step carries the table inline and has no store for named tables,… | dossiq DMN stack retirement |
| dossiq | e2e-citation-integrity | 6.3 | The 58 citations into changes that are still open stay as they are until their change is archived; the archive step of t… | parity and citation bookkeeping |
| dossiq | procedures-are-configuration-dossiq | T05 | R2 BRP, KvK and BAG through integriq property sources; LibreSign to filinq | build the dependency first (Ruben rule: do not park) |
| dossiq | procedures-are-configuration-dossiq | T08 | R5 decision document, frozen record, numbered series, reference guard | dossiq DMN stack retirement |
| dossiq | procedures-are-configuration-dossiq | T12 | R9 mandate registry in decidiq | build the dependency first (Ruben rule: do not park) |
| dossiq | starter-content-and-templates | 7.2 | (the three surfaces live in nextcloud-vue and openregister; lane L1 builds them per decision 156) Offer the template whe… | build the dependency first (Ruben rule: do not park) |
| filinq | image-redaction | 3.4 | Burn orchestration in the anonymise commit before the `outputFormat` conversion gate, composing with OR text replacement… | single follow-ups |
| hermiq | hydra-console-agent-leaves | L22 | Test : blocked on the merge, and acceptance is a LIVE leaf render, not a clean merge. | hermiq hydra console leaves |
| hermiq | hydra-console-agent-leaves | L121 | NOTE: on an instance today the command grant will be ABSENT, because neither the app config nor hydra's `stage` schema e… | hermiq hydra console leaves |
| hermiq | hydra-console-agent-leaves | L172 | Test : NOT RUN. | hermiq hydra console leaves |
| integriq | decidesk-ris-import-go-investigation | 2.1 | Add a GO Source under `configurations/decidesk-ris-import/` with empty credential placeholders (ADR-003). | single follow-ups |
| integriq | objecten-api-facade | L193 | Re-point register row 12.3 at this change; the openregister lane already moved the owner | parity and citation bookkeeping |
| integriq | retire-integriq-flow-schema | L56 | Remove `flow` from `register.d/visual-flow-orchestration.json` and from the register's schema list | integriq retires its flow schema |
| integriq | retire-integriq-flow-schema | L57 | Keep `flow_run` and `flow_run_log`, retired but present, so run history stays readable. | integriq retires its flow schema |
| integriq | retire-integriq-flow-schema | L58 | Bump `info.version`, or the descriptor change never reaches an existing install | integriq retires its flow schema |
| integriq | retire-integriq-flow-schema | L60 | Regenerate `contracts/fleet-schema-slugs.json` in hydra-gates so gate-106's baseline stops recording `flow` as shared | integriq retires its flow schema |
| opencatalogi | dcat-sparql-endpoint | 1.1 | (moved from `dcat-catalogue-completion` 3.2) Delegate to OpenRegister's query endpoint, or add the qualifying SPARQL lib… | opencatalogi SPARQL endpoint |
| opencatalogi | dcat-sparql-endpoint | 1.2 | (moved from `dcat-catalogue-completion` 3.3) Live: run the scenario query against the dev instance and paste the answer … | opencatalogi SPARQL endpoint |
| opencatalogi | dcat-sparql-endpoint | 2.1 | Replace the "SPARQL" paragraph of `docs/features/dcat-linked-data-and-donl.md` with the endpoint's address, its limits a… | opencatalogi SPARQL endpoint |
| opencatalogi | dcat-sparql-endpoint | 2.2 | Set parity row 8.8 to built in `openspec/parity/capabilities.json` once 1.1 is merged. | opencatalogi SPARQL endpoint |
| opencatalogi | dcat-sparql-endpoint | 3.1 | Once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`, then `npm run lint`, `format`, `check:l10n`, `chec… | opencatalogi SPARQL endpoint |
| openregister | anonymisation-placeholder-id-scope | 8.1 | Note: no migration to port (deterministic recompute, no table). | single follow-ups |
| openregister | consolidate-organisation-on-or | 5.2 | Point the leaf apps at the OR organisation, then retire their schemas. | shared organisation adoption in leaf apps |
| openregister | fix-object-read-visibility-gate | 2.2 | Full openbuild e2e suite green. | single follow-ups |
| openregister | flow-engine-unification | 7.2 | Hydra gates green (spec-coverage, route-auth, no-admin-idor, modal-isolation, redundant-controller). | openregister legacy quality burn-down |
| openregister | local-changes-to-app-shipped-configuration | 2.2 | 🔴 BLOCKED, and not by this change. A schema is an ENTITY, not an object, and entity edits do not reach the object au… | build the dependency first (Ruben rule: do not park) |
| openregister | object-level-sharing-and-private-scope | 8.3 | Migrate the bespoke `sharedWith[]` to the primitive. | build the dependency first (Ruben rule: do not park) |
| openregister | openregister-legacy-quality-cleanup | 3.2 | Categories : ExcessiveMethodLength (24→6) partial; StaticAccess (19→3) partial; LongVariable (17→1) partial; UndefinedVa… | openregister legacy quality burn-down |
| openregister | openregister-legacy-quality-cleanup | 3.3 | After each category: confirm violation count drops. | openregister legacy quality burn-down |
| openregister | openregister-legacy-quality-cleanup | 4.2 | Burn down per-bucket targeting the common patterns: missing return/param-type declarations; mixed types (specify generic… | openregister legacy quality burn-down |
| openregister | openregister-legacy-quality-cleanup | 4.3 | Once `phpstan-baseline.neon` reaches 0 lines: delete the file. | openregister legacy quality burn-down |
| openregister | openregister-legacy-quality-cleanup | 5.2 | Once all baselines are empty: delete `phpmd.baseline.xml` (N/A : never existed) + `phpstan-baseline.neon`, drop the lega… | openregister legacy quality burn-down |
| openregister | or-flow-engine | 4.2 | Relocate openconnector's `flow` schema + `FlowRunnerService`; resolve `order`-as-identity before a canvas can drive it B… | integriq retires its flow schema |
| openregister | organisation-public-read | 2.2 | Live: an anonymous read of a published organisation through a consumer's public page on Nextcloud 34 + PostgreSQL 16 (on… | shared organisation adoption in leaf apps |
| openregister | rbac-default-authenticated | L43 | Implement | build the dependency first (Ruben rule: do not park) |
| openregister | rbac-default-authenticated | L44 | Test | build the dependency first (Ruben rule: do not park) |
| openregister | rbac-default-authenticated | L57 | Implement | build the dependency first (Ruben rule: do not park) |
| openregister | rbac-default-authenticated | L58 | Test | build the dependency first (Ruben rule: do not park) |
| openregister | shared-credentials-and-flows | 10.1 | doriath : credential share UI and "shared with me" | build the dependency first (Ruben rule: do not park) |
| openregister | shared-credentials-and-flows | 10.2 | hermiq : flow share UI plus the owner-only `credentialIdentity` control | build the dependency first (Ruben rule: do not park) |
| openregister | the-organisation-projection-is-writable | 5.1 | Each app's own migration off its `organization` schema. | shared organisation adoption in leaf apps |
| openregister | unit-test-coverage | L7 | Implement: Test All Code Paths Including Error Branches and Edge Cases | openregister unit-test coverage |
| openregister | unit-test-coverage | L113 | Implement: Test All Service Classes with Full Branch Coverage (~175 source files) | openregister unit-test coverage |
| openregister | unit-test-coverage | L274 | Implement: Test All Db Entities and Mapper Handlers with Full Field Coverage (~65 source files) | openregister unit-test coverage |
| openregister | unit-test-coverage | L334 | Implement: Test All BackgroundJob, Command, Cron, and Listener Classes | openregister unit-test coverage |
| openregister | unit-test-coverage | L379 | Implement: CI Integration with composer check:strict | openregister unit-test coverage |
| openregister | unit-test-coverage | L384 | Implement: Test Naming Convention and File Organization | openregister unit-test coverage |
| shillinq | competitor-parity-2026-09 | 3.1 | Keep the already-covered table current: C-deadlines-10 on `compliance-deadline-calendar`, C-intake-38 on `payment-run-se… | parity and citation bookkeeping |
| shillinq | competitor-parity-2026-09 | 3.2 | Add any later shillinq change that cites the gap register or the discovery sweep to the index above, in the same PR that… | parity and citation bookkeeping |
| thematiq | kvk-detail-header-card | L3 | measured by the kvk-demo compdiff job (lane PX): no high header flag on DqCaseSoleProprietorship, DqCaseAnnualAccounts, … | single follow-ups |

## 2. LOCALHOST (68 tasks)

Clusters, largest first:

- **drains and repair counts on demo/release hosts** (37): a removal waits until a drain or repair step reports zero on the real instances; a sandbox's empty queue proves nothing. Dossiq R-sequence rows T06/T07/T10/T11 are chained behind these drains
- **data operations on the shared dev instance** (14): rows live on the shared dev instance (14 flows, agentflow duplicates, register 6 relink, duplicate skills); a lane cannot reach it
- **laptop network or toolchain** (5): cloud proxy refuses api.notubiz.nl; OECD returns 403 to scripts (laptop browser); psalm needs PHP 8.3.16+ which the cloud image lacks
- **hours cutover side-by-side on real data** (4): `occ shillinq:hours:*` on the shared dev instance and reachable installs; sandbox had nothing to migrate
- **frankendesk seed measurements** (3): pins and external systems come from the workspace-demo frankendesk seed, not the example set
- **ministry demo seed lines** (2): workspace-demo ministry seed edits; measuring them also needs the rijkshuisstijl licence (RUBEN group)
- **zuiddrecht with OpenProject snapshot** (1): Team work packages card reads the demo's OpenProject
- **kvk demo measurement** (1): kvk demo image measurement on a workspace-demo stack
- **:8090 demo host Apache workaround** (1): drop `Listen 8090` on the :8090 host, check /portal/api/tasks 200

### What the localhost host needs, by setup

One laptop stack per letter; setup A covers 41 of the 68 tasks.

- **A. Released fleet on a demo host** (NC 34 + PG 16; openregister, dossiq, portaliq, pipelinq, opencatalogi, integriq, shillinq, stackiq at the release the removal follows; zuiddrecht example set plus any demo data that holds rows of the retiring schemas). Run and record each count, then hand zero-count rows back to a cloud lane for the removal PR:
  - dossiq: `portaalVerzoek` drain (a-request-form 3.3); template-resolution count per open case (case-status 1.2); soft-deleted cases (cases-are-archival 4.1); `CopyEmbeddedObjectionAuditTrail` dry run; tenancy repair step `unmigrated` (6.4, gate-23 2.3); inspection carry-over (`CarryInspectionRunsOntoTasks` and two siblings) after a beta past v0.4.77; casePlanState group-2 drain report; committee fallback reachability; one-term 4.3 repair (unbound rows) then 4.4/6.2. The R-sequence rows T06, T07, T10, T11 and dossiq-duplication 3.2/4.3 ride on these.
  - portaliq: intake queue and draft drains (4.3, 5.5), portal cosign queue empty (T05). pipelinq: landing and enquiry drains (2.3, 4.2b), article repair step zero failures (4.2).
  - integriq: `occ integriq:openformulieren:drain`; opt-out copy ran; `occ openregister:schemas:prune-retired --app integriq --slug flow --apply` then the not-found check.
  - opencatalogi: `occ openregister:organisations:adopt` then `schemas:prune-retired`; `woo_requests_unmigrated` read (gates 6.1 to 6.3 and screens 4.1); attachments migration done fleet-wide (4.3).
  - stackiq: `occ stackiq:organisations:profiles --apply`, `organisations:adopt --register stackiq --apply`, `schemas:prune-retired --app stackiq --slug organization --apply`.
  - shillinq: `occ shillinq:hours:compare-period` and `compare-urencriterium` side by side; hours migration count on the dev instance and every reachable install.
  - openregister 8.5: derived sharing lists unread, then data migration.
- **B. The shared dev instance** (not a fresh stack; it holds the data): export, convert by graph dual, validate and write back the 14 flows in `oc_openregister_flows` (10 tasks, by hand, unscoped read, back up first); `occ openregister:schemas:dedup` on agentflow 5012/5020; `occ openregister:registers:relink-schemas` dry run then `--write` on register 6; hermiq duplicate skill pairs export and delete.
- **C. frankendesk demo** (workspace-demo frankendesk seed with its thematiq lines): seed the Keycloak and Personeelsportaal line icons, measure Header and AppMenu (pin-link-tiles, external-app-line-icons).
- **D. zuiddrecht demo with the OpenProject snapshot** (workspace-demo demos/zuiddrecht/snapshot/openproject): compdiff LpDepartment `--ds baarn --login teamlead` for the Team work packages card.
- **E. ministry demo** (workspace-demo ministry seed): add `menu.folded` and the AppMenu seed lines; the 17 rijkshuisstijl measurements in the RUBEN group run here once the licence is confirmed.
- **F. kvk demo**: DqCase square-surfaces measurement (8 boards).
- **G. the :8090 host**: drop Apache `Listen 8090`, `/portal/api/tasks` answers 200.
- **H. laptop network and toolchain**: live Notubiz harvest (api.notubiz.nl is refused by the cloud proxy); OECD CbC/GIR XSD download in a browser; `composer check:strict` with psalm on PHP 8.3.16+ for openregister (apphost 4.2, flow-engine 7.1, shared-credentials 9.1).

| app | change | task | what | why this group / what unblocks it |
|---|---|---|---|---|
| dossiq | a-request-form-opens-the-case-at-once | 3.3 | Remove `portaalVerzoek` from register.d/50-zaakportaal.json, SchemaSlugMap and ConfigKeys when the drain reports zero | when the drain reports zero ·drains and repair counts on demo/release hosts |
| dossiq | case-status-on-the-openregister-edges-lifecycle | 1.2 | Measure on the live instances: every open case resolves to exactly one template (its pin when set, else one active defin… | when set, else one active definition on its case type and route), and no case pins a template that cannot be read ·drains and repair counts on demo/release hosts |
| dossiq | cases-are-archival-no-delete | 4.1 | Remove the restore and destroy endpoints of `CaseRecycleController` and the deleted lens endpoint once no instance holds… | once no instance holds a soft-deleted case (needs a measurement on the live instances) ·drains and repair counts on demo/release hosts |
| dossiq | dossiq-duplication-to-abstractions | 3.2 | Inspection checklists (7 schemas, 57 properties): `inspectieChecklist`, `inspectionChecklist`, `inspectionChecklistT… | Needs 1 ·drains and repair counts on demo/release hosts |
| dossiq | dossiq-duplication-to-abstractions | 4.3 | Workflow / case plan onto `Flow` + `CaseItem` (2 schemas). | drains and repair counts on demo/release hosts |
| dossiq | gate-23-exceptions-retired | 2.2 | `CopyEmbeddedObjectionAuditTrail`: delete it once its dry run reports zero embedded arrays on every instance. | once its dry run reports zero embedded arrays on every instance ·drains and repair counts on demo/release hosts |
| dossiq | gate-23-exceptions-retired | 2.3 | `TenantMigrationService`: deleted by `tenancy-onto-openregister-organisation` task 6.4. | waits on that task (a person records `unmigrated = 0`) ·drains and repair counts on demo/release hosts |
| dossiq | inspection-checklists-onto-task | 5 | Remove. One release after step 4. | when the schemas are undeclared, so the carry-over (`CarryInspectionRunsOntoTasks`, `FoldInspectionChecklistTempla ·drains and repair counts on demo/release hosts |
| dossiq | migrate-committees-to-decidiq | L88 | Implement | drains and repair counts on demo/release hosts |
| dossiq | migrate-committees-to-decidiq | L89 | Test | drains and repair counts on demo/release hosts |
| dossiq | one-term-capability | 4.4 | When 4.3 reports zero unbound rows on the live instances: remove `bezwaarTrigger`, `ObjectionPeriodArchiveTimer`, `Objec… | When 4 ·drains and repair counts on demo/release hosts |
| dossiq | one-term-capability | 6.2 | Sync the delta into `openspec/specs/termijn-binding/spec.md`; tick T09 in the parent change; archive. | Waits on 4 ·drains and repair counts on demo/release hosts |
| dossiq | procedures-are-configuration-dossiq | T06 | R3 LHS onto OpenRegister DMN; dwangsom and notice of default onto C16; inspection checklist onto C18 | drains and repair counts on demo/release hosts |
| dossiq | procedures-are-configuration-dossiq | T07 | R4 subsidie package | drains and repair counts on demo/release hosts |
| dossiq | procedures-are-configuration-dossiq | T09 | R6 one term capability and notice templates | when that change archives ·drains and repair counts on demo/release hosts |
| dossiq | procedures-are-configuration-dossiq | T10 | R7 bezwaar and beroep package on C11 to C14 and C24 | waits on `migrate-committees-to-decidiq` (lane dossiq-3), the decision on R5 (T08) ·drains and repair counts on demo/release hosts |
| dossiq | procedures-are-configuration-dossiq | T11 | R8 woo-verzoek package on C06 to C10, C22, C23 | drains and repair counts on demo/release hosts |
| dossiq | retire-cmmn-caseplanstate | 3.2 | Remove `casePlanState` from `dossiq_register.json` and `dossiq_mock_register.json` and rewrite the `handlingModel` `cmmn… | Gated on the group 2 exit report: openregister strips undeclared properties on save, so this lands last ·drains and repair counts on demo/release hosts |
| dossiq | tenancy-onto-openregister-organisation | 6.4 | Held for the release after this one. | Once a person records in the issue that the repair step reports `unmigrated = 0`, delete `TenantMigrationService`, ·drains and repair counts on demo/release hosts |
| hermiq | skill-install-idempotency | L44 | Export both duplicate pairs to a file, SELECT and eyeball their content, then delete the `quarantined` Meeting Summarise… | Blocked (app lane hermiq, 5 Dec 2026): the two pairs are rows on the shared dev instance, which a cloud sandbox canno ·data operations on the shared dev instance |
| integriq | open-formulieren-submits-into-its-case | 1.4 | `occ integriq:openformulieren:drain`; remove the staging schema and `handoff()` path at zero pending | waits for a drain that reports zero pending on the live instances ·drains and repair counts on demo/release hosts |
| integriq | opt-outs-in-an-app-table-and-routing-rules-read-as-config | 4.1 | Retire `recipient_opt_out` once the copy has run on every instance (follow-up) | once the copy has run on every instance (follow-up) ·drains and repair counts on demo/release hosts |
| integriq | retire-integriq-flow-schema | L59 | `occ openregister:schemas:prune-retired --app integriq --slug flow --apply` on each instance, because the import unions … | drains and repair counts on demo/release hosts |
| integriq | retire-integriq-flow-schema | L70 | `occ openregister:schemas:prune-retired --app integriq --slug flow` reports not-found afterwards, which is the proof the… | drains and repair counts on demo/release hosts |
| launchpad | seed-work-packages-project | L5 | Measure LpDepartment on zuiddrecht-baarn | zuiddrecht with OpenProject snapshot |
| opencatalogi | attachments-are-files | 4.3 | NOT DONE, deliberately. | once the schema is gone ·drains and repair counts on demo/release hosts |
| opencatalogi | council-documents-from-notubiz-and-ibabs | 4.2 | Live: point the Notubiz source at a municipality with a public feed, run the harvest once, and paste the run counts and … | once, and paste the run counts and one publication in the PR body ·laptop network or toolchain |
| opencatalogi | publications-reference-the-shared-organisation | 4.1 | Run on the fleet. | drains and repair counts on demo/release hosts |
| opencatalogi | woo-request-intake-hands-over-to-dossiq | 6.1 | Remove `WooRequestController`, its routes, `WooRequestIntake`, `StatutoryTerm`, `WooRequestService::receive()` and the t… | drains and repair counts on demo/release hosts |
| opencatalogi | woo-request-intake-hands-over-to-dossiq | 6.2 | State in the PR body the `woo_requests_unmigrated` value read on the organisation's instances; do not open the PR while … | drains and repair counts on demo/release hosts |
| opencatalogi | woo-request-intake-hands-over-to-dossiq | 6.3 | Verification as in 5.4. | drains and repair counts on demo/release hosts |
| opencatalogi | woo-request-screens-move-to-dossiq | 4.1 | When `woo-request-intake-hands-over-to-dossiq` group 6 ships, move the parity row `wr-request-record` to `built.owner` `… | When `woo-request-intake-hands-over-to-dossiq` group 6 ships, move the parity row `wr-request-record` to `built ·drains and repair counts on demo/release hosts |
| openregister | apphost-settings-plane | 4.2 | `composer check:strict` green | laptop network or toolchain |
| openregister | flow-engine-unification | 7.1 | `composer check:strict` green in openregister and hermiq. | once, red on whole-tree findings none of which is a flow-engine file: modularity, phpcs 37 errors, phpmd above bas ·laptop network or toolchain |
| openregister | object-level-sharing-and-private-scope | 8.5 | Remove the per-schema derived lists once nothing reads them, with a data migration : not before | once nothing reads them, with a data migration : not before ·drains and repair counts on demo/release hosts |
| openregister | or-flow-migrate-definitions | L7 | Export all 14 flows from `oc_openregister_flows` with an UNSCOPED read. | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L11 | Convert each flow by the graph dual: each old edge becomes a node carrying its type/config; nodes connect wherever their… | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L14 | Preserve `initial` by mapping named places to the edges leaving them. | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L15 | Mark any non-terminal sink node `exit: true`, so no migrated flow is refused as a dead end. | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L17 | Validate every converted flow through `POST /api/flow/validate` and record the verdict per flow. | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L19 | Diff each converted flow against its original: same step types, same count, same order along every path, same splits and… | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L21 | Confirm no run is `running` or `suspended` before writing anything : markings reference place names this conversion chan… | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L23 | Back up the 14 original documents before the first write, so any conversion can be reverted individually. | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L25 | Write the converted flows back, one at a time, re-reading each after write. | data operations on the shared dev instance |
| openregister | or-flow-migrate-definitions | L26 | Run the Hydra sequencer end-to-end after migration and compare its trace to a pre-migration run : it is the flow with sp… | data operations on the shared dev instance |
| openregister | or-silent-field-loss | L11 | Operator: run `occ openregister:schemas:dedup` against the live `agentflow` duplicate (5012 / 5020). | data operations on the shared dev instance |
| openregister | register-scoped-slug-resolution | L52 | Run the dry run against the development instance and confirm it reports 17 registers, register `6` gaining `9173`/`9174`… | Blocked (5 Dec 2026, or-05): needs the shared development instance, which a cloud lane cannot reach ·data operations on the shared dev instance |
| openregister | register-scoped-slug-resolution | L54 | Apply `--write` to register `6` only, then confirm the slug read returns the 4 rows | Blocked (5 Dec 2026, or-05): needs the shared development instance, which a cloud lane cannot reach ·data operations on the shared dev instance |
| openregister | shared-credentials-and-flows | 9.1 | `composer check:strict` clean (run in the container : host PHP is too old) | blocked, `composer check:strict` is red on main for reasons outside this change (NC 34 + PG 16 sandbox: modularity ba ·laptop network or toolchain |
| pipelinq | marketing-articles-move-to-portaliq | 4.2 | Remove `ArticleController` and the `/api/articles` routes; drop the `article` schema fragment only after the repair step… | waits for the repair step to report zero failures on the release instances, which needs a live run ·drains and repair counts on demo/release hosts |
| pipelinq | website-forms-submit-into-tickets | 2.3 | Remove `LandingPageFormSubmittedEvent` and its listener once portaliq stops relaying (after portaliq#1497 lands and its … | once portaliq stops relaying (after portaliq#1497 lands and its landing drain reports zero) ·drains and repair counts on demo/release hosts |
| pipelinq | website-forms-submit-into-tickets | 4.2b | Run the drain on each instance and remove `enquiry` (26-website-enquiry.json and its `SCHEMA_SLUGS` entry) at zero pendi… | drains and repair counts on demo/release hosts |
| portaliq | cosign-waits-on-the-case | T05 | : When no request waits in the portal queue on the demo hosts (`submit-creates-the-case-directly` 4.3): remove the porta… | When no request waits in the portal queue on the demo hosts (`submit-creates-the-case-directly` 4 ·drains and repair counts on demo/release hosts |
| portaliq | instance-loopback-self-calls | T5 | : live: on :8090 remove the Apache `Listen 8090` workaround and check `/portal/api/tasks` answers 200 (coordinator, afte… | needs a live instance (coordinator, after merge) - 2 Dec 2026 (pq-live, local instance on PHP's built-in server at  ·:8090 demo host Apache workaround |
| portaliq | submit-creates-the-case-directly | 4.3 | (live pass, decision 139) When the drain reports zero: remove `PortalIntakeQueue`, `PortalIntakeDeliveryJob` (and its `i… | When the drain reports zero: remove `PortalIntakeQueue`, `PortalIntakeDeliveryJob` (and its `info ·drains and repair counts on demo/release hosts |
| portaliq | submit-creates-the-case-directly | 5.5 | (live pass, decision 139) When the drain reports zero drafts waiting: remove `portalDraft`, `PortalDraftStore`, `PortalD… | When the drain reports zero drafts waiting: remove `portalDraft`, `PortalDraftStore`, `PortalDraftPurgeJob` (and i ·drains and repair counts on demo/release hosts |
| shillinq | hours-to-humaniq | 2.2 | Run it on the dev instance and on every reachable install. | not reachable from the cloud lanes, so 2 ·hours cutover side-by-side on real data |
| shillinq | hours-to-humaniq | 2.3 | Only when every count is zero: proceed. | Only when every count is zero: proceed ·hours cutover side-by-side on real data |
| shillinq | hours-to-humaniq | 4.4 | `WBSOExportValidationGuard` (5 references). | when every side is equal, 1 when one differs, 2 when humaniq did not answer (nothing proven, never a zero) ·hours cutover side-by-side on real data |
| shillinq | hours-to-humaniq | 4.5 | `UrencriteriumGuard` (2 references). | when every count is equal, 1 when one differs, 2 when humaniq did not answer (nothing proven, never a zero) ·hours cutover side-by-side on real data |
| shillinq | tax-cbcr-and-pillar2-returns | 2.1 | Fetch the OECD CbC XML Schema v2.0 package (`CbcXML_v2.0.xsd`, `oecdcbctypes_v5.0.xsd`, `isocbctypes_v1.1.xsd`) and the … | laptop network or toolchain |
| stackiq | stackiq-uses-the-shared-organisation | 4.4 | `occ stackiq:organisations:profiles --apply` first (REQ-SSO-103), then `occ openregister:organisations:adopt --register … | drains and repair counts on demo/release hosts |
| thematiq | apps-menu-folded-apps | L7 | workspace-demo ministry seed sets `menu.folded` (separate PR) | ministry demo seed lines |
| thematiq | external-app-line-icons | L3 | workspace-demo frankendesk seed: Keycloak shield-line, Personeelsportaal person-line | frankendesk seed measurements |
| thematiq | external-app-line-icons | L4 | Measure frankendesk AppMenu Blocked (live-1, 6 Dec 2026): the pins (Docs as a link tile) and the external systems (Keycl… | Blocked (live-1, 6 Dec 2026): the pins (Docs as a link tile) and the external systems (Keycloak, Personeelsportaal, E ·frankendesk seed measurements |
| thematiq | kvk-square-surfaces | L3 | measured on a GitHub runner (workspace-demo image.yml, demo=kvk): DqCase cards square, 8 boards at their exit | kvk demo measurement |
| thematiq | pin-link-tiles | L5 | Measure frankendesk Header and AppMenu on a workspace-demo runner Blocked (live-1, 6 Dec 2026): the pins (Docs as a link… | Blocked (live-1, 6 Dec 2026): the pins (Docs as a link tile) and the external systems (Keycloak, Personeelsportaal, E ·frankendesk seed measurements |
| thematiq | rijkshuisstijl-app-menu-board | 4 | workspace-demo ministry seed: title, hint beside it, external_open, count, settings label, icons. | ministry demo seed lines |

## 3. RUBEN (130 tasks)

Clusters, largest first:

- **decisions and ADR acceptance** (49): Ruben (or the architect) decides: ADR-119 acceptance gates the 19-step functional-area migration; ADR-076 and ADR-085 amendments; D10 keep/strike 14.1/14.2; tenancy 2a-2d; Office/Outlook pane; course-marketplace form; flow-native page removal; connector-set transport questions; stackiq org data model; DMN driver; restate federated-grant and remote-content requirements; dossiq 1.0 timing
- **house-style licence confirmation** (24): an administrator confirms the restricted rijkshuisstijl/baarn token-set licences in Thematiq admin; afterwards a laptop lane measures on the ministry/zuiddrecht-baarn demo
- **manual tests, devices and assistive tech** (22): real iPhone/Android/Mac, TalkBack/VoiceOver/NVDA/Orca, a Windows test machine, the contributor's manual test, store accounts, tilburg-woo-ui run
- **releases, main merges and CI-running pushes** (16): a beta/stable release or a CI-running push to main (decidiq wcag report, OR -dev release, learniq route removal, dossiq one-release-later removals); workflow changes lanes may not make; a brokered credential to publish the configset
- **org-owner actions and repo merges** (12): create repos (openregister-client-ts/-python, terraform-provider-keepiq), npm/PyPI accounts, merge into frankendesk main, delete test repos
- **upstream posts and production data calls** (7): post the Nextcloud Mail issue, the openbuild#76 correction, the F-Droid MR; broker the hermiq forge credential and pick the egress-fence host; approve purging 46k CloudEvents on production

| app | change | task | what | why this group / what unblocks it |
|---|---|---|---|---|
| decidiq | approval-routes-on-flow-user-tasks | L62 | Delete the old engine (separate PR) | decisions and ADR acceptance |
| decidiq | configurable-types-domain-model | 3.4 | (left: no stored schedule carries these dates any more, but there is no exported schedule artifact yet to move them onto… | waits on a schedule export) Move `publicationDate`/`depublicationDate` onto the export artifact ·decisions and ADR acceptance |
| decidiq | decision-types-as-configuration | 4.1 | Move per-type behavioural configuration (kind grouping, lifecycle domain defaults) onto DecisionTemplate entries when th… | when the ADR-037 consumer rewrite lands ·decisions and ADR acceptance |
| decidiq | platform-accessibility-audit-report | L52 | Test (waits: the first Code Quality run of a caller on a tag or main; .github#1027 is merged. | waits: the first Code Quality run of a caller on a tag or main ·releases, main merges and CI-running pushes |
| decidiq | platform-accessibility-audit-report | L62 | Test (waits: read the wcag-audit-report artefact of the next push to decidiq main (a release promotion); .github#1027 an… | waits: read the wcag-audit-report artefact of the next push to decidiq main (a release promotion) ·releases, main merges and CI-running pushes |
| dossiq | advice-onto-task | 5.1 | After one release with `task` as default: `adviceRequest`, `adviceResponse`, `adviesAanvraag` and `consultation` leave t… | releases, main merges and CI-running pushes |
| dossiq | advice-onto-task | 5.2 | The eight request fields leave `bacAdviceRequest` (D5). | releases, main merges and CI-running pushes |
| dossiq | advice-onto-task | 5.3 | Re-run umbrella 0.3: no sibling app reads a removed slug. | releases, main merges and CI-running pushes |
| dossiq | ask-person-onto-the-user-task-node | 4.2 | One release later: remove `DossiqAskPersonNode`, `AskPerson*`, the `flow:DossiqAskPersonNode` origin in `EngineTaskSourc… | releases, main merges and CI-running pushes |
| dossiq | capability-rows-say-the-whole-capability | 1.13 | Row `1.9` (REQ-CRS-25): A case can be started from a Word or Excel document. | Waits on it ·decisions and ADR acceptance |
| dossiq | case-mail-through-the-mail-account-with-rfc-8058 | 1.1 | Record the upstream issue number here and in the proposal once Ruben posts it. | once Ruben posts it ·upstream posts and production data calls |
| dossiq | dossiq-duplication-to-abstractions | 3.1 | Advice (6 schemas, 58 properties): `adviceRequest`, `adviceResponse`, `adviesAanvraag`, `bacAdviceRequest`, `advisor… | Needs 1 ·releases, main merges and CI-running pushes |
| dossiq | dossiq-duplication-to-abstractions | 4.1 | Tenancy onto `Organisation`. | once renames are allowed, but five of its six satellites have nowhere to go: OpenRegister has no configuration sto ·decisions and ADR acceptance |
| dossiq | dossiq-duplication-to-abstractions | 4.2 | Documents onto `File` + the files leaf (7 schemas, including `usageRights`, which is ZGW `gebruiksrechten` and belon… | blocked on 1 ·decisions and ADR acceptance |
| dossiq | dossiq-duplication-to-abstractions | 5.1 | Every cluster graded `field-verified`, `owned elsewhere` or `mechanics only` in the proposal has reached its own done st… | decisions and ADR acceptance |
| dossiq | dossiq-duplication-to-abstractions | 5.2 | Every retired slug is gone from every place that RESOLVES it : including seed data, demo data, e2e fixtures and `ci-seed… | decisions and ADR acceptance |
| dossiq | dossiq-duplication-to-abstractions | 5.3 | No sibling app's duck-typed lookup points at a removed slug (the table from 0.3, re-run). | when 5 ·decisions and ADR acceptance |
| dossiq | frankendesk-case-list-rows | L6 | frankendesk seed installs `werkplek-beheer` before the set (frankendesk PR, lane FD) | org-owner actions and repo merges |
| dossiq | frankendesk-my-cases-list | 2.1 | frankendesk seed drops its own `menu_overlay` line and pins this commit (lane FD) | org-owner actions and repo merges |
| dossiq | frankendesk-onboarding-case-data | 2.1 | frankendesk pins this commit (lane FD) | org-owner actions and repo merges |
| dossiq | tenancy-onto-openregister-organisation | 6.14 | One PR, `--base development`. | releases, main merges and CI-running pushes |
| dossiq | ui-facing-names-are-generic | 7b | The deprecated alias routes (not the payment callback's). | wait for dossiq 1 ·decisions and ADR acceptance |
| dossiq | zuiddrecht-team-lead-cases | L5 | Measure LpDepartment (zuiddrecht, style baarn) on a pinned dossiq ref | house-style licence confirmation |
| filinq | migrate-signing-to-or-tasks | 5.1 | When the deferred write path provisions a signing sequence, its template declares `approvingOutcomes: ["approved"]` (Ope… | When the deferred write path provisions a signing sequence, its template declares `approvingOutcomes: ["approved"] ·decisions and ADR acceptance |
| hermiq | exapp-stage-workload | 10 | The forge credential for a PRIVATE clone. | needs ·upstream posts and production data calls |
| hermiq | exapp-stage-workload | 11 | The egress fence : the CONTROL IS DECIDED, the deployment is not. | when the sidecar is DEPLOYED behind it with the forge host allowed : a deployment act, with no open design questio ·upstream posts and production data calls |
| hermiq | tools-browser-and-computer-use | L91 | One approved click on a test Windows machine through an integriq source | Blocked: needs a test Windows machine behind an integriq source (BLOCKED-EXTERNAL) ·manual tests, devices and assistive tech |
| integriq | connectors-course-marketplace | L68 | Implement | needs a decision: the selection is the synchronizations' `conditions` (design, "Selection and retirement"), not a s ·decisions and ADR acceptance |
| integriq | connectors-course-marketplace | L72 | Test (`tests/e2e/course-marketplace.spec.ts`) | Blocked (5 Dec 2026, lane integriq-1, TESTING): the form half it would drive is not built (build decision 57, `platfo ·decisions and ADR acceptance |
| integriq | flow-native-synchronization | 3.4 | Page removal : LAST, after every live synchronization has a reviewed generated flow and 2.2 holds; `synchronization-run`… | GATED ON A HUMAN DECISION, now with the number it was waiting for ·decisions and ADR acceptance |
| integriq | harden-scim-consumer-authorization | L56 | Manual testing against acceptance criteria : for the contributor, on a live instance; an agent's test run is not a subst… | manual tests, devices and assistive tech |
| integriq | messaging-intake-routing-rules | L65 | Implement | decisions and ADR acceptance |
| integriq | platform-connector-set-sharing | L36 | Implement | decisions and ADR acceptance |
| integriq | platform-connector-set-sharing | L37 | Test (PHPUnit and integration) | decisions and ADR acceptance |
| keepiq | apps-terraform-provider-publish | 1.1 | An organisation admin creates `ConductionNL/terraform-provider-keepiq` with the deploy key and the GPG signing key that … | org-owner actions and repo merges |
| keepiq | clients-extension-firefox-and-safari-builds | 1.2 | Add a Safari conversion step and notes for a macOS runner. | blocked ·manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 2.3 | Biometric unlock (Keychain with `.biometryCurrentSet`, AndroidKeyStore with invalidation on enrolment) and PIN unlock wi… | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 2.3.1 | Manual: biometric unlock on one iPhone and one Android phone, and that a new enrolment invalidates it. | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 2.5.1 | Manual: the device-lock check on an iPhone. | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 3.1.1 | Manual: a TalkBack pass and a VoiceOver pass on the item detail. | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 3.2.3 | Manual: edit a login with a team-folder copy and a partner share on a phone, and read the new value as the copy's holder… | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 3.3.1 | Manual: the clipboard preview stays hidden on a real Android phone and iPhone. | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 3.6 | Send create, list and delete, the share sheet, and opening a Send link in the app. | needs its simulator run ·manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 4.1.1 | Manual: autofill in Chrome and Firefox on a phone, and inline suggestions with Gboard or another inline keyboard. | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 4.4.1 | Manual, with the signed build: enable the provider in Settings, fill from the QuickType bar in Safari and in an app with… | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 5.1.1 | Manual: a passkey ceremony in a browser on Android 14 (the privileged allowlist path). | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 5.2.1 | Manual, with the signed build: enable the provider in Settings and run a passkey ceremony in Safari or an app with an as… | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 5.3.1 | Manual: a passkey made with the browser extension signs in on a phone, and one made on a phone signs in with the extensi… | manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 6.5 | Merge request to `fdroiddata` with `metadata/nl.conduction.keepiq.yml`. | upstream posts and production data calls |
| keepiq | clients-mobile-apps | 6.6 | Register the app ids and the store listings under the Conduction developer accounts. | needs the product owner ·manual tests, devices and assistive tech |
| keepiq | clients-mobile-apps | 7.5 | Set `clients-10` to `built` when every task is done, or `building` naming the open tasks, and archive the change. | when every task is done, or `building` naming the open tasks, and archive the change ·manual tests, devices and assistive tech |
| keepiq | extension-passkey-enrolment | 4.2 | Manual test on a live instance by the human contributor in Chrome and Firefox: enrol, unlock, revoke the app password in… | once the server answers ·manual tests, devices and assistive tech |
| keepiq | mobile-login-totp-passkeys | 5.1 | Archive only after `clients-mobile-apps` is archived. | manual tests, devices and assistive tech |
| learniq | publish-and-sign-as-object-actions | 5.2 | Mark `POST /api/store/publish` and `POST /api/external-training/{recordId}/credential` deprecated (a `Deprecation` heade… | waits for the next release ·releases, main merges and CI-running pushes |
| opencatalogi | officer-flow-accessibility | 1.3 | Confirm the spec runs in CI: it sits under `tests/e2e`, which the shared workflow runs; name the CI job and the spec's l… | once a run gets past that step ·releases, main merges and CI-running pushes |
| opencatalogi | officer-flow-accessibility | 4.3 | Needs a person: ask in the PR body for an NVDA and a VoiceOver pass on the officer and citizen flows. | Needs a person: ask in the PR body for an NVDA and a VoiceOver pass on the officer and citizen flows ·manual tests, devices and assistive tech |
| opencatalogi | publications-work-with-tilburg-woo-ui | 1.1 | Start a local OpenCatalogi, point tilburg-woo-ui at it, and confirm: the publication list loads with pagination and face… | needs a person, BLOCKED-EXTERNAL ·manual tests, devices and assistive tech |
| opencatalogi | woo-metadata-suggestions | 6.4 | Gated (14.1): queue the Hermiq path on attach, once per file (REQ-WMS-005). | Gated (14 ·decisions and ADR acceptance |
| opencatalogi | woo-metadata-suggestions | 6.5 | Gated (14.2): the B1 summary suggestion with its AI label (REQ-WMS-006). | Gated (14 ·decisions and ADR acceptance |
| openregister | api-client-libraries | 1.3 | Add the contract-suite step to `.github/workflows/api-test-coverage.yml` that installs the latest published release of e… | releases, main merges and CI-running pushes |
| openregister | api-client-libraries | 2.1 | Create `ConductionNL/openregister-client-ts` with the client over the surface in design D-2, the version handling in D-3… | Blocked (5 Dec, or-11): sections 2 and 3 need two new organisation repositories and the npm and PyPI publishing accou ·org-owner actions and repo merges |
| openregister | api-client-libraries | 2.2 | Add the `generate` command writing register types with `openapi-typescript`. | org-owner actions and repo merges |
| openregister | api-client-libraries | 2.3 | Add the `contract-test` command, the daily run against Open Register `development`, and the tagged publish to npm with p… | org-owner actions and repo merges |
| openregister | api-client-libraries | 3.1 | Create `ConductionNL/openregister-client-python` with the same surface, version and credential handling. | org-owner actions and repo merges |
| openregister | api-client-libraries | 3.2 | Add `generate` writing pydantic models with `datamodel-code-generator`, `contract-test`, the daily run and trusted publi… | org-owner actions and repo merges |
| openregister | api-client-libraries | 4.1 | Add `docs/api/client-libraries.md`: install, authenticate, the version rule in design D-3, typed generation, and the `op… | wait on the first release (2 ·org-owner actions and repo merges |
| openregister | api-test-coverage | L32 | Implement: CI integration with automated Newman runs and PCOV coverage (live pass, decision 139) | Blocked by the fleet's [skip ci] policy: a workflow change cannot be verified without running the workflow ·releases, main merges and CI-running pushes |
| openregister | apphost-settings-plane | 4.4 | Update ADR-066 status Proposed→Accepted + ADR-022 abstraction table row | Blocked (or-x1, 5 Dec): hydra's org-wide ADRs are written by humans (hydra CLAUDE ·decisions and ADR acceptance |
| openregister | example-set-frankendesk | L10 | frankendesk: install the set with `--adopt ines` (frankendesk PR) Built (or-x4, 5 Dec): ConductionNL/frankendesk#36 adds… | waits on its owner's merge ·org-owner actions and repo merges |
| openregister | federated-config-sharing | L96 | Two test repos (`fedtest-store-*`, `hermiq-skill-test-*`) need manual deletion : the broker correctly refuses `DELETE /r… | org-owner actions and repo merges |
| openregister | federated-config-sharing | L98 | OpenBuild full generate→install→run e2e (a CI/build step; live push is gated by OpenBuild's per-app owners-role RBAC, or… | gated by OpenBuild's per-app owners-role RBAC, orthogonal to the convergence) ·releases, main merges and CI-running pushes |
| openregister | fix-object-read-visibility-gate | 3.3 | Post the correction to Conduction/openbuild#76, which currently carries the superseded diagnosis. | Blocked (or-02, 5 Dec): Conduction/openbuild, outside this lane's repositories ·upstream posts and production data calls |
| openregister | flow-code-step-in-a-sidecar | 1.2 | Pinned image built in CI with a published digest. | Blocked 5 Dec: lanes may not trigger or add GitHub workflows (NO CI AT ALL, 2 Dec) ·releases, main merges and CI-running pushes |
| openregister | functional-areas-depend-in-one-direction | 0.1 | hydra ADR-119 (revised 2026-11-18) accepted | blocked (or-04, 5 Dec): accepting ADR-119 is Ruben's call in hydra ·decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 1.1 | Bindings of other areas out of `Db/DbRegistrar.php` into each area's own registrar | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 1.2 | The other registrars that bind classes of another area (183 references in total) | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 2.1 | `Db/Schema`, `Db/Register`, `Db/ObjectEntity`: references to Core, Processes and Configuration replaced by Kernel types … | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 2.2 | Events naming Integrations and Platform classes (`RegisterLeafProvidersEvent`, `ToolRegistrationEvent`, `CircularReferen… | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 3.1 | Core to Processes (317): schema declaration validators and task references through contracts Core defines | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 3.2 | Core to Compliance (244): audit and transfer through Core events | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 3.3 | Core to Integrations (236): webhooks and sources through Core events and contracts | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 3.4 | Core to Configuration (143), Search (92), Files (60), Platform (57), Notifications (27) | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 4.1 | Integrations to Processes (82), and the other pairs inside one level | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 4.2 | The remaining references to Platform and Configuration from lower areas | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 4.3 | Milestone: violation degree at most 0.0375 (entanglement 4.5) | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 5.1 | Contract set per area in `lib/Kernel/Contracts/<Area>/`, callers outside the area typed against it, starting with Core a… | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 5.2 | Entities that cross an area passed as ids or Kernel value objects | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 5.3 | Milestone: exposed code at most 4.1% (independence 4.0) | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 5.4 | Milestone: exposed code at most 2.75% (independence 4.5), modularity at least 4.5 | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 6.1 | `docs/sig/component-analysis.md` updated with the numbers after each milestone | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 6.2 | The scripts and the deptrac recipe in the hydra-gates package (ConductionNL/.github) | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 7.2 | Decide the promotion of `Kernel\Contracts\Value\*`: the published `ObjectServiceInterface` names them, and fleet apps ho… | decisions and ADR acceptance |
| openregister | functional-areas-depend-in-one-direction | 7.3 | Fleet apps type against the published contract instead of `Service\ObjectService` (1,143 references) and `Db\ObjectEntit… | decisions and ADR acceptance |
| openregister | instance-hardening-controls | 4.2 | Remote references in an inbound message are held until the reader allows them, per message, recorded. | Blocked (5 Dec, or-11): no fleet surface renders an inbound message's HTML ·decisions and ADR acceptance |
| openregister | local-changes-to-app-shipped-configuration | 5.3 | e2e: needs the surface from 2.3 to read. | needs the surface from 2 ·decisions and ADR acceptance |
| openregister | notification-links-in-releases-and-case-insensitive-order | 6.4 | After ConductionNL/.github#832 is merged and a pipelinq beta is released: `GET /apps/openregister/api/manifest/pipelinq`… | blocked (or-12, 5 Dec): needs ConductionNL/ ·releases, main merges and CI-running pushes |
| openregister | object-level-sharing-and-private-scope | 7.2 | A federated grant yields the same verdict as a local grant : NOT PROVEN, and cannot be on one instance. | Needs a SECOND Nextcloud and an OCM handshake ·decisions and ADR acceptance |
| openregister | object-write-at-instance-floor | L401 | Task 17 : purge the accumulated CloudEvents. ~46,000 rows, 99.3 % of them generated *from other events* by the recur… | blocked (or-x1, 5 Dec): the same rows as `object-write-sub-500ms` task 13 ·upstream posts and production data calls |
| openregister | object-write-sub-500ms | L419 | Task 13 : purge the 46,227 accumulated CloudEvents. 99.3 % of them were generated *from other events* by the recursi… | BLOCKED (5 Dec, or-10): the 46,227 rows live in openconnector's event store on the instance the measurement was taken ·upstream posts and production data calls |
| openregister | or-flow-engine | 4.4 | DMN/CMMN interchange (openregister#466) : driver unconfirmed Blocked (or-02, 5 Dec): no driver confirmed (openregister#4… | Blocked (or-02, 5 Dec): no driver confirmed (openregister#466) ·decisions and ADR acceptance |
| openregister | organisations-are-objects | 5.2 | The same for stackiq, which additionally needs a home for the nine properties Organisation has no column for (`xml`, `co… | needs a home for the nine properties Organisation has no column for (`xml`, `contactsUid`, `contactpersonen`, `deel ·decisions and ADR acceptance |
| openregister | production-observability | L24 | Implement: Nextcloud Dashboard Integration | Blocked (5 Dec, or-11): the widget is built ·decisions and ADR acceptance |
| openregister | store-over-federated-config | 5.3 | A default gemeente configuration set is published and installs onto a clean instance | needs an instance with a brokered GitHub credential, which a lane sandbox does not have ·releases, main merges and CI-running pushes |
| openregister | virtual-schema-semantic-providers | 5.2 | Physical dedup of leaf `organization`/`Payee` copies behind the stable URIs (deferred; needs data migration + go-ahead). | needs data migration + go-ahead) ·decisions and ADR acceptance |
| pipelinq | platform-accessibility-statement | 2.1 | Run a WCAG-EM audit of the sample with NVDA and Orca and record it in `docs/compliance/wcag-audit-<date>.md`: per criter… | needs a desktop session the cloud sandbox does not have ·manual tests, devices and assistive tech |
| shillinq | competitor-parity-2026-09 | 1.2 | Build `leges-at-intake` (ledger row 1.11, depends on 1.1). | decisions and ADR acceptance |
| shillinq | leges-at-intake | 2.2 | Amend ADR-085 to name a `payment` step kind, then register the decision as that step's renderer for provider `shillinq` … | Blocked and not startable ·decisions and ADR acceptance |
| thematiq | baarn-app-menu | 3.2 | Measure: zuiddrecht demo with `STYLE=baarn` against the AppMenu board. | blocked: the restricted baarn token set must be licence-confirmed by an administrator in Thematiq admin settings befo ·house-style licence confirmation |
| thematiq | baarn-people-picture-frame | L5 | Measure zuiddrecht style=baarn LpToday (New colleagues tile 48px, read as a picture) | blocked: the restricted baarn token set must be licence-confirmed by an administrator before a sandbox can apply it ( ·house-style licence confirmation |
| thematiq | baarn-square-dossiq | 3.3 | Re-record the Baarn movie and look at the Dossiq scenes. | house-style licence confirmation |
| thematiq | baarn-workplace-bar | 3.3 | Measure: zuiddrecht demo with `STYLE=baarn` against the DqHeader, DqSidebar and NcLogin boards (coordinator). | blocked: the restricted baarn token set must be licence-confirmed by an administrator in Thematiq admin settings befo ·house-style licence confirmation |
| thematiq | login-brand-caption | 3.3 | Measure `rijkshuisstijl-SignIn` and `-SignInDark` on the ministry demo (coordinator). | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-app-menu-board | 5 | Measure rijkshuisstijl-AppMenu and -Header on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-case-head-card | 4 | Measure rijkshuisstijl-DqNota on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-case-page-ground-and-card-rules | 4 | Measure rijkshuisstijl-DqNota on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-case-page-without-list-pager | 4 | Measure rijkshuisstijl-DqNota on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-case-section-cards | 4 | Measure rijkshuisstijl-DqNota on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-data-table-board | 4 | Measure rijkshuisstijl-LpTeamLead and -DqKamervragen on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-header-board-parts | 4 | Measure rijkshuisstijl-Header on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-header-icons-lintblauw | 4 | Measure rijkshuisstijl-Header on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-index-page-head | 4 | Measure rijkshuisstijl-DqKamervragen on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-one-bar-header | 5 | Measure `rijkshuisstijl-Header` on the ministry demo (coordinator). | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-sidebar-board | 4 | Measure `rijkshuisstijl-Sidebar`, `-Header` and `-SignIn` on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-sidebar-parts | 4 | Measure `rijkshuisstijl-Sidebar` on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-square-containers | 4 | Measure rijkshuisstijl-DqNota and -DqDossier on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-start-page-band | 4 | Measure rijkshuisstijl-LpToday and -LpTeamLead on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-start-page-cards | 4 | Measure rijkshuisstijl-LpToday and -LpTeamLead on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-start-page-lists-and-link-cards | 4 | Measure rijkshuisstijl-LpToday on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | rijkshuisstijl-today-greeting-and-case-rows | 4 | Measure rijkshuisstijl-LpToday on the ministry demo. | blocked: the restricted rijkshuisstijl token set must be licence-confirmed by an administrator in Thematiq admin sett ·house-style licence confirmation |
| thematiq | square-surfaces-zuiddrecht-baarn | L4 | Measure zuiddrecht and zuiddrecht style=baarn (DqCase, LpToday, LpStart) Zuiddrecht measured by live-1 (6 Dec 2026, sand… | house-style licence confirmation |

## 4. EXTERNAL (68 tasks)

Clusters, largest first:

- **third-party specifications and vendor interfaces** (19): IPTO spec (OCW/DUO), SIVI UPA and APG formats, i-Navigator export, GO RIS API, CORV/GGK endpoints, CXP test vectors (FIDO)
- **service keys and tenants** (10): Haal Centraal + KvK test credentials, Digipoort cert, M365 tenant/mailbox, Power BI Desktop, Mollie and OpenRouteService keys, ServiceNow instance
- **language model provider** (9): Claude Max token, Anthropic and OpenAI API accounts, a test Claude subscription
- **Logius, DigiD, eHerkenning** (9): Logius consultant answers, preproductie access, test DigiD accounts, PKIoverheid cert, eHerkenning contract
- **other outside environments** (7): customer WOO environment, national publication endpoint, cross-municipality ZGW, DSO-LV production auth, Magister/Somtoday onboarding
- **OpenAnonymiser team** (6): anonymiq image-region detector and entity-types endpoint
- **Nextcloud Mail upstream** (5): Mail ships the List-Unsubscribe header option (RFC 8058)
- **app stores and registries** (3): Terraform/OpenTofu Registry listing, published Chrome/Edge/Firefox store listings

| app | change | task | what | why this group / what unblocks it |
|---|---|---|---|---|
| dossiq | advice-onto-task | 4.5b | The portal path of D7, option A: the handler names a portal party reference per external advisor at the request; the adv… | GATED on integriq's eHerkenning IdP adapter (an organisation cannot identify at the portal before it) ·Logius, DigiD, eHerkenning |
| dossiq | case-mail-through-the-mail-account-with-rfc-8058 | 1.2 | `NextcloudMailGateway::sendMessage()` passes `List-Unsubscribe` and `List-Unsubscribe-Post` through the header option Ma… | Nextcloud Mail upstream |
| dossiq | case-mail-through-the-mail-account-with-rfc-8058 | 1.3b | Flip the default for `notice` and `service` to `mail-account` once 1.2 ships, so term notices are filed in the account's… | once 1 ·Nextcloud Mail upstream |
| dossiq | case-mail-through-the-mail-account-with-rfc-8058 | 1.4 | Case mail through the Mail account carries the RFC 8058 headers as well as the body link. | Nextcloud Mail upstream |
| dossiq | case-mail-through-the-mail-account-with-rfc-8058 | 1.5 | Live: a term notice and a case mail both land in the sent folder with both headers (live pass, decision 139). | Nextcloud Mail upstream |
| dossiq | dossiq-delivers-nothing | L150 | When a real MijnOverheid transport is commissioned: build it as an integriq provider quintet (controller + provider seam… | When a real MijnOverheid transport is commissioned: build it as an integriq provider quintet (controller + provide ·Logius, DigiD, eHerkenning |
| dossiq | dossiq-delivers-nothing | L163 | When cross-municipality ZGW push activates: bind `ZgwExternalAdapterInterface` to an integriq source (`zgw-external`) in… | When cross-municipality ZGW push activates: bind `ZgwExternalAdapterInterface` to an integriq source (`zgw-externa ·other outside environments |
| dossiq | dossiq-delivers-nothing | L165 | DSO-LV: land production auth (OAuth2 + PKIoverheid mTLS) on integriq's `dso-omgevingsloket` source config; `DsoLvAuthSer… | other outside environments |
| dossiq | dossiq-duplication-to-abstractions | 4.6 | Contacts (existing change at 12/16) and email (at 8/20) are already in flight against the contacts and email lea… | Nextcloud Mail upstream |
| dossiq | procedures-are-configuration-dossiq | T04 | R2 StUF, DigiD, eHerkenning and external ZGW and ZTC clients out to integriq | Logius, DigiD, eHerkenning |
| filinq | image-redaction | 3.1 | New `ImageRedactionService`: image submission (image MIME as-is; scanned-PDF pages via the existing Imagick raster path … | waits with that change on its OpenRegister preconditions ·OpenAnonymiser team |
| filinq | image-redaction | 5.1 | PHPUnit for submission plumbing, degradation flags, burn verification, count derivation and additive response shape : 75… | waits on the same detector as 3 ·OpenAnonymiser team |
| filinq | image-redaction | 5.4 | Docs: `docs/features/image-redaction.md` with Playwright screenshots (overlays, SIGNATURE badge, degradation warnings, b… | Blocked 5 Dec 2026 (app lane filinq): the text and the division of labour are written ·OpenAnonymiser team |
| filinq | propose-grondslag-per-entity-type | 7.1 | OpenAnonymiser team: add a read-only supported-types endpoint (e.g. | OpenAnonymiser team |
| filinq | propose-grondslag-per-entity-type | 7.2 | OpenRegister: thin passthrough exposing that list to apps (reuses backend selection + ExApp auth). | OpenAnonymiser team |
| filinq | propose-grondslag-per-entity-type | 7.3 | Filinq: swap the curated-list seam (2.3) for the live backend list, cached with fallback to the curated list. | Blocked 5 Dec 2026 (app lane filinq): 7 ·OpenAnonymiser team |
| hermiq | cli-runner-text-turn-dispatch | L142 | Test : live verification OUTSTANDING, deliberately not claimed | language model provider |
| hermiq | llm-cli-runner-exapp | 3.3 | `composer check:strict` + PHPUnit green (hermiq); ExApp container tests green. | language model provider |
| hermiq | models-prompt-and-answer-cache | L33 | Test (PHPUnit on parsing; one live Anthropic check) | needs an account and stays open ·language model provider |
| hermiq | models-prompt-and-answer-cache | L94 | One live Anthropic session shows cache read tokens on its second turn | language model provider |
| hermiq | models-provider-connections | L40 | Test (PHPUnit on mapping both ways and the tool loop; one live OpenAI check) | needs an account and is left open ·language model provider |
| hermiq | models-provider-connections | L84 | One live walk-through of the Claude sign-in on a test subscription, recorded in the PR | language model provider |
| hermiq | persistent-llm-process | L33 | Prove no conversation state crosses turns, using a distinctive token | needs the real `claude` binary and a Claude subscription token, so it stays open for a live run ·language model provider |
| hermiq | persistent-llm-process | L49 | Measure request-start → first MCP packet, before and after, same instance, same prompt | language model provider |
| hermiq | persistent-llm-process | L52 | Report the result even if it disappoints | language model provider |
| humaniq | education-staff-deployment-and-count | 3.1 | Obtain the current IPTO file specification from OCW and DUO and record its version. | wait on it ·third-party specifications and vendor interfaces |
| humaniq | education-staff-deployment-and-count | 3.2 | Add `brinNummer` to `hrAdministration` and `IptoExportService`. | waits for 3 ·third-party specifications and vendor interfaces |
| humaniq | education-staff-deployment-and-count | 3.3 | Add `POST /api/deployment/ipto-export` (admin or HR) and the action. | third-party specifications and vendor interfaces |
| humaniq | filings-pension-upa-message | 2.1 | Ship the UPA and APG format schemas for 2026 under `lib/Standards/pension/`. | Blocked 2026-11-27: the schemas are third-party files (SIVI's UPA XSD, APG's delivery format for ABP) ·third-party specifications and vendor interfaces |
| humaniq | filings-pension-upa-message | 2.3 | Add `UpaMessageBuilder` and `ApgMessageBuilder`. | third-party specifications and vendor interfaces |
| humaniq | filings-pension-upa-message | 2.4 | Add `PensionMessageGuard` on `controleren`. | waits for the builders of 2 ·third-party specifications and vendor interfaces |
| humaniq | filings-pension-upa-message | 3.1 | e2e or reason-bearing `@e2e exclude` per scenario (gate 19), `@spec` tags (gate 16), and a live check of an ABP filing p… | third-party specifications and vendor interfaces |
| integriq | berichtenbox-client | 0.2 | The questions Q1 to Q9 go to Logius (through the Logius business consultant), with the answers recorded in design.md. | Logius, DigiD, eHerkenning |
| integriq | berichtenbox-client | 6.1 | Run checklist "Testen Berichtenbox MijnOverheid" 1.4 against preproductie with two test DigiD accounts. | Logius, DigiD, eHerkenning |
| integriq | berichtenbox-client | 6.2 | Write the test report for Logius. | Logius, DigiD, eHerkenning |
| integriq | berichtenbox-digital-post-adapter | L64 | Implement (only once all three blockers clear) | once all three blockers clear) - Blocked (5 Dec 2026): Logius BBK credentials and a PKIoverheid certificate (procu ·Logius, DigiD, eHerkenning |
| integriq | berichtenbox-digital-post-adapter | L66 | Test (against the Logius preproduction environment, not a fixture) | Blocked: as above, plus access to the Logius preproduction environment ·Logius, DigiD, eHerkenning |
| integriq | berichtenbox-digital-post-adapter | L92 | Tell dossiq when a real transport binds, so it can register `BerichtenboxReadStatusJob`, which is deliberately unschedul… | when a real transport binds, so it can register `BerichtenboxReadStatusJob`, which is deliberately unscheduled unt ·Logius, DigiD, eHerkenning |
| integriq | brp-relations-read | L7 | Live pass against the Haal Centraal proefomgeving, with `relationFields` on a source whose authorisation covers the thre… | Blocked (5 Dec 2026, lane integriq-1): needs the Haal Centraal proefomgeving with a source authorised for the three r ·service keys and tenants |
| integriq | class-roster-import-target | 3b | Magister's and Somtoday's own APIs, for a school whose administration serves no OneRoster endpoint, and a recurring run … | needs that vendor's institution-level onboarding (see the roster client's "Out of Scope") ·other outside environments |
| integriq | connectors-digipoort-sbr-filing | L35 | Test (PHPUnit with a scripted log provider; one preproduction delivery with a test certificate when one is available, re… | when one is available, recorded in the PR) - Done: `SbrFilingServiceTest ·service keys and tenants |
| integriq | connectors-graph-document-search | L32 | Test (PHPUnit with the real event classes: done in `tests/Unit/EventListener/DocumentSearchAndFetchListenerTest.php`; th… | Blocked (5 Dec 2026, lane integriq-1): the live search needs a Microsoft 365 developer tenant and its app registratio ·service keys and tenants |
| integriq | connectors-inavigator-case-types | L22 | Implement (blocked on Task 1: no i-Navigator interface to build against) | blocked on Task 1: no i-Navigator interface to build against) ·third-party specifications and vendor interfaces |
| integriq | connectors-inavigator-case-types | L23 | Test (PHPUnit on the mapping against the fixture; `tests/e2e/inavigator-case-types.spec.ts`) | third-party specifications and vendor interfaces |
| integriq | decidesk-ris-import-go-investigation | 1.1 | Confirm which GO product exposes RIS data and whether the GO RIS API is distinct from the iBabs API (GO acquired iBabs);… | third-party specifications and vendor interfaces |
| integriq | decidesk-ris-import-go-investigation | 1.2 | Determine the auth model (public read vs keyed/OAuth2) and the per-municipality identifiers required. | third-party specifications and vendor interfaces |
| integriq | decidesk-ris-import-go-investigation | 1.3 | Document the read endpoints for vergaderingen, agendapunten, besluiten/moties and stemmen, with their pagination/results… | third-party specifications and vendor interfaces |
| integriq | decidesk-ris-import-go-investigation | 1.4 | Capture sample payloads and the source field names per object type so Twig mappings can be written. | third-party specifications and vendor interfaces |
| integriq | decidesk-ris-import-go-investigation | 1.5 | Determine whether GO exposes individual votes (stemmen) or only aggregate tallies. | third-party specifications and vendor interfaces |
| integriq | decidesk-ris-import-go-investigation | 2.2 | Add GO mappings → decidesk Meeting/AgendaItem/Decision/Vote. | third-party specifications and vendor interfaces |
| integriq | decidesk-ris-import-go-investigation | 2.3 | Add GO synchronizations with `targetType: register/schema` → `decidesk/<schema>`. | third-party specifications and vendor interfaces |
| integriq | fetch-file-skip-empty-document-id | L10 | After the release on a WOO environment: a sync over the case with the empty document id leaves one object and no 500 in … | Blocked (5 Dec 2026, lane integriq-1): needs a store release carrying the fix and access to the WOO environment whose ·other outside environments |
| integriq | gateway-declared-data-feeds | L58 | Power BI Desktop (or its OData connector) pulls `ledger-lines` from a dev instance, noted in the PR | needs Power BI Desktop (Windows, Microsoft account) ·service keys and tenants |
| integriq | messaging-intake-routing-rules | L67 | Test (PHPUnit on the controller and the CSP it sets; a manual check in Outlook on the web recorded in the PR body) | service keys and tenants |
| integriq | messaging-payment-command-settlements-and-point-of-sale | L14 | Test (PHPUnit with the real event class and `LogPaymentProvider`; one dispatch against a Mollie test key on a dev instan… | service keys and tenants |
| integriq | publication-regime-mappings-from-decidiq | 2.3 | The live delivery against the national endpoint. | Waits for an environment with that endpoint and its credentials (external, split out of 2 ·other outside environments |
| integriq | registry-bindings-speak-the-registry-api | L5 | Live pass against the Haal Centraal proefomgeving and the KvK test API, with credentials on the sources. | service keys and tenants |
| integriq | sources-route-distance-and-rdw-lookup | L24 | Test (PHPUnit; one live run with an OpenRouteService key on a dev instance) | needs an OpenRouteService API key, which the cloud sandbox does not hold ·service keys and tenants |
| integriq | statutory-gateways-and-frameworks | L27 | Seeded mock-mode sources per `source-management`, once the statutory endpoints are known. | once the statutory endpoints are known ·third-party specifications and vendor interfaces |
| integriq | statutory-gateways-and-frameworks | L47 | Routing the ZGW reads and writes through the binding. | once the external adapter lands ·other outside environments |
| keepiq | apps-terraform-provider-publish | 1.2 | Register the mirror in the Terraform Registry and the OpenTofu Registry as `conductionnl/keepiq`, then push the first `t… | app stores and registries |
| keepiq | apps-terraform-provider-publish | 2.1 | Replace the local-build install steps in `integrations/terraform-provider-keepiq/README.md` with the registry source. | app stores and registries |
| keepiq | extension-passkey-enrolment | 0.2 | Read the Chrome Web Store and Edge Add-ons ids of the published Keepiq listings, and record the Firefox origin of `keepi… | once the listings are published ·app stores and registries |
| keepiq | portability-cxp-cross-provider-transfer | 1.1 | Verify `createImportRequest`, `sealForRequest` and `openEnvelope` against the published CXP test vectors and fix drift. | once CXP reaches Proposed Standard or publishes vectors ·third-party specifications and vendor interfaces |
| keepiq | portability-cxp-cross-provider-transfer | 3.2 | Set row `portability-08` to built and archive the change. | third-party specifications and vendor interfaces |
| openregister | remove-file-ownership-storage-rename | L10 | After the 2.x release on a WOO environment: a sync with attachments leaves the log reader empty on `ownFile`. | other outside environments |
| shillinq | receivables-payment-links | 4.1 | Live check with integriq's Mollie test source: portal Pay now, a case leges request and an invoice pay link each reach a… | service keys and tenants |
| stackiq | sharing-itsm-exchange | L61 | Run against Ruben's ServiceNow developer instance (comes from Ruben later) | service keys and tenants |

## Judgement calls

- Tasks gated on a fleet-internal change a lane can build went to CLOUD (Ruben rule: build the dependency, do not park). Tasks gated on a release passing went to RUBEN when only a release is needed, to LOCALHOST when the release must then drain on real instances.
- Umbrella roll-up rows (dossiq-duplication 5.1-5.3, procedures T06-T11) were placed with the blocker of their slowest child.
- Licence-gated measurements are RUBEN (confirm the licence), though the measuring itself is then a LOCALHOST job on the ministry or zuiddrecht-baarn demo.
- Notubiz and the OECD download are LOCALHOST, not EXTERNAL: both are public, only the cloud network refuses them.
- The CloudEvents purge (46k rows) is RUBEN: lanes recorded it as his call on production data.
- A Windows test machine (hermiq) and Power BI Desktop (integriq) differ: the first is a device Ruben provides, the second is listed as an outside tool by the brief.
- decidiq approval-routes L62 (delete the old engine) is RUBEN because the open question on porting grant staleness to flow user tasks is unanswered.
