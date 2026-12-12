# Ruben decisions and actions, 10 Dec 2026

Source: `TASK-TRIAGE.md` (7 Dec, group 3 RUBEN and group 4 EXTERNAL) checked against fresh sparse clones of `openspec/` in 21 repos, taken 10 Dec (openregister, thematiq, launchpad on `main`; the rest on `development`). Given decisions come from `COORDINATOR-QUEUE.md` (cited as CQ plus the line number on the state branch at the time of writing).

Read-only: no app repo was changed.

## Summary

| what | count |
|---|---:|
| RUBEN rows in the 7 Dec triage | 130 |
| done since (ticked: 14, change archived or gone: 33) | 47 |
| **still open RUBEN tasks** | **83** |
| of those: need a decision (13 questions below) | 16 |
| of those: need an action only Ruben can do | 48 |
| of those: already answered, lanes can build | 19 |
| EXTERNAL rows in the triage, all still open | 68 |
| of those: unblocked by a decision below (anonymiq, Nextcloud Mail) | 11 |
| **new unticked tasks not in the triage** | **79** |
| new: CLOUD | 48 |
| new: LOCALHOST | 22 |
| new: RUBEN (5 decision, 4 action) | 9 |
| new: EXTERNAL | 0 |

Where the 33 archived RUBEN rows went: all 23 house-style licence measurements in thematiq (answered by CQ 8862, then built), the shillinq leges/ADR-085 pair, opencatalogi 14.1/14.2, the integriq flow page removal, the OR DMN driver and inbound-message rows, and four dossiq rows.

New tasks by class:

- CLOUD (48): nextcloud-vue `vue-3-migration` (24), `flow-editor-fleet-completion` (6), `dialog-shell` code (5), `shared-widget-gallery` code (3), `screens-index-query-presets` (2), `manifest-delta-merge-and-flex-columns` 7.2 and 7.3, `cn-flow-runs-widget` Vue-2 backport; pipelinq `score-criteria-admin` 4.1 and `task-templates-admin` 4.1, 4.2; dossiq `registry-backed-fields-take-over-the-fixed-slots` 6.2; integriq `stuf-zds-1-2-case-updates` 4.1.
- LOCALHOST (22): nextcloud-vue live and pixel checks after a release (18: ai-chat x2, audit-card, chart-bar, detail-breadcrumb, detail-header, detail-page-object-widgets, dialog-shell 3.5 and 5.2, header-figure, journey x2, screens-dashboard, screens-index-toolbar x2, screens-relation-pages, screens-stage-dates, time-capture); dossiq registry-backed 7.1; integriq `intake-delivery-is-routed-once` 2.2; openregister `object-files-move-on-any-storage` 2.1 (MinIO) and `object-page-shares-its-context-reads` 2.2.
- RUBEN (9): dossiq `mandate-matrix-asks-decidiq` 3.1 to 3.4 (decision 3); nextcloud-vue `manifest-delta-merge-and-flex-columns` 7.1 (decision 9); integriq `office-document-intake-pane` Task 4 (action A14); nextcloud-vue `brand-motif-token` 5 and `shared-widget-gallery` publish (action A4); nextcloud-vue `vue-3-migration` 6.4 publish under dist-tag `vue3` (action A4, later).

## Decisions

Ordered by tasks unblocked. Recommended option first.

### 1. Who builds the anonymiq endpoints filinq waits on? (6 tasks)

- **App, tasks:** filinq `image-redaction` 3.1, 5.1, 5.4; filinq `propose-grondslag-per-entity-type` 7.1, 7.2, 7.3 (triage group EXTERNAL, "OpenAnonymiser team").
- **Question:** anonymiq needs an image-region detector and a read-only supported-entity-types endpoint. Do we build them ourselves?
- **Options:**
  - (a) **(Recommended)** A cloud lane builds both endpoints in `ConductionNL/anonymiq` (Python, `make check-strict`), then the OR passthrough and the filinq swap. Reason: your rule "blocked on another repo, build the dependency there".
  - (b) Wait for the OpenAnonymiser team; the six rows stay EXTERNAL.
- **Lanes then build:** anonymiq endpoints, OpenRegister passthrough (7.2), filinq `ImageRedactionService` and live entity list.

### 2. Nextcloud Mail List-Unsubscribe header: post only, or post and contribute? (6 tasks)

- **App, tasks:** dossiq `case-mail-through-the-mail-account-with-rfc-8058` 1.1 (RUBEN), 1.2, 1.3b, 1.4, 1.5; dossiq `dossiq-duplication-to-abstractions` 4.6 (EXTERNAL).
- **Question:** dossiq needs Nextcloud Mail to accept `List-Unsubscribe` and `List-Unsubscribe-Post` headers when sending.
- **Options:**
  - (a) **(Recommended)** You post the upstream issue (text is in the change), and a lane prepares the upstream patch to nextcloud/mail for you to review and submit yourself. Reason: build the dependency; the AI policy only forbids the agent submitting it.
  - (b) You post the issue only and we wait for the Mail team.
  - (c) Drop RFC 8058 headers for Mail-account sending; keep only the body link.
- **Lanes then build:** the patch, then `NextcloudMailGateway` header pass-through and the default flip.

### 3. dossiq mandates: does the local matrix stay as a fallback without decidiq? (4 tasks, new)

- **App, tasks:** dossiq `mandate-matrix-asks-decidiq` 3.1, 3.2, 3.3, 3.4 (and through 3.4, `procedures-are-configuration-dossiq` T12).
- **Question:** group 3 deletes dossiq's own mandate services, UI and five schemas once mandates live in decidiq. On 8 Dec you ruled for committees that decidiq stays optional and dossiq keeps a local fallback (CQ 11071). Same rule for mandates?
- **Options:**
  - (a) **(Recommended)** Same rule as committees: decidiq stays optional, the local matrix stays as the fallback when decidiq is absent; 3.1 to 3.3 close as "fallback stays" and the adapter falls back instead of failing closed. Reason: consistent with your 8 Dec ruling; installs without decidiq keep working.
  - (b) Mandates require decidiq: retire the local matrix after `dossiq:mandates:copy-to-decidiq` reports zero on the reference instances.
- **Lanes then build:** (a) the fallback in `DecidiqMandates`; (b) the deletions in group 3.

### 4. dossiq documents: grow the shared list widget or keep DossierTab? (4 tasks)

- **App, tasks:** dossiq `dossiq-duplication-to-abstractions` 4.2, and the umbrella 5.1, 5.2, 5.3 that wait on it.
- **Question:** `DossierTab` groups by document type, multi-selects, sorts, facets on keywords and has its own upload. `CnObjectListWidget` does not. Retiring DossierTab now would remove shipped capability.
- **Options:**
  - (a) **(Recommended)** Grow `CnObjectListWidget` in nextcloud-vue with grouping, multi-select, sort, keyword facets and upload, then replace DossierTab with manifest config. Reason: your rules "shared components grow" and "pages are manifest config over abstract widgets".
  - (b) Keep DossierTab as dossiq's own component; 4.2 closes as "owned by dossiq".
- **Lanes then build:** (a) the widget features in nextcloud-vue, then the dossiq manifest swap.

### 5. Connector-set sharing over federation: accept the default answers to open questions 1 to 6? (2 tasks)

- **App, tasks:** integriq `platform-connector-set-sharing` Task 3 Implement and Test (blocked on openregister `store-over-federated-config`).
- **Question:** the six open questions in the proposal (section "open questions"): who signs the federation directory; raise OpenRegister's minimum Nextcloud from 32 to 33 for the OCM catalogue; GitHub stays as optional transport or is retired; store items public or trusted servers only; publisher key per instance or per organisation; register in the IETF OCM registries or stay Conduction-specific.
- **Options:**
  - (a) **(Recommended)** Accept this set: Conduction signs one directory for now (others later); raise the minimum to Nextcloud 33 (the fleet already runs 34); GitHub stays as an optional adapter for open publication; store items go to trusted servers only; publisher key stays per instance; stay Conduction-specific, register later. Reason: the smallest step that lets a set travel, nothing irreversible.
  - (b) Answer the six one by one in a separate round.
- **Lanes then build:** the OCM transport in OpenRegister, then the integriq share test with a peer.

### 6. Course marketplace selection: where do the filter fields live? (2 tasks)

- **App, tasks:** integriq `connectors-course-marketplace` Task 6 Implement (form half) and Test (`tests/e2e/course-marketplace.spec.ts`); this is open question 7 of `platform-connector-set-sharing`.
- **Question:** the selection (collection, language, text filter) is the synchronization's `conditions`, not a source setting.
- **Options:**
  - (a) **(Recommended)** The fields go on the synchronization form and write `conditions`; `conditions` are receiver-local when a set is shared. Reason: matches the design and the research report; a receiver picks its own courses.
  - (b) The fields go on the source form (needs a source setting that the engine then reads).
  - (c) Synchronization form, but `conditions` travel with a shared set.
- **Lanes then build:** the form half and the e2e test.

### 7. decidiq: build the two missing dependencies now? (2 tasks)

- **App, tasks:** decidiq `configurable-types-domain-model` 3.4 (waits on a schedule export artifact); decidiq `decision-types-as-configuration` 4.1 (waits on the ADR-037 consumer rewrite). No open change builds either.
- **Options:**
  - (a) **(Recommended)** Lanes write and build two small decidiq changes: a schedule export artifact that carries `publicationDate`/`depublicationDate`, and the ADR-037 consumer rewrite. Reason: do not park.
  - (b) Drop 3.4 (the dates leave the model) and defer 4.1.
  - (c) Defer both.

### 8. filinq signing sequences: build the provisioning path now? (1 task)

- **App, tasks:** filinq `migrate-signing-to-or-tasks` 5.1.
- **Question:** filinq has no path that provisions a signing sequence yet (design: deferred), so `approvingOutcomes: ["approved"]` has nowhere to go.
- **Options:**
  - (a) **(Recommended)** Build the provisioning path now with the key and the two-signer test. Reason: do not park.
  - (b) Keep it deferred; move 5.1 to a later change and archive this one.

### 9. Accept the ADR-036 amendment for manifest deltas? (1 task, new)

- **App, tasks:** nextcloud-vue `manifest-delta-merge-and-flex-columns` 7.1 (hydra ADR, written by a human).
- **Options:**
  - (a) **(Recommended)** Accept both: Decision 2 (per-page `slotColumns` override) and Decision 8 (delta mode as a peer of replace); a lane drafts the hydra text, you merge it. Reason: already built and tested in nextcloud-vue.
  - (b) Accept the `slotColumns` override only; delta mode stays experimental.
  - (c) Reject; revert the delta mode.

### 10. OpenRegister monitoring dashboard: what replaces the serverinfo section? (1 task)

- **App, tasks:** openregister `production-observability` "Implement: Nextcloud Dashboard Integration".
- **Question:** the widget is built, but Nextcloud 34's serverinfo has no hook for an app section, and the monitoring tab has no board.
- **Options:**
  - (a) **(Recommended)** Drop the serverinfo scenario, draw a monitoring tab board on /screens, build the tab to it. Reason: boards are the UI canon.
  - (b) Drop the serverinfo scenario and close the task with the widget only.
  - (c) Keep it open and post a serverinfo feature request upstream.

### 11. OpenRegister local changes: accept integration tests instead of an e2e? (1 task)

- **App, tasks:** openregister `local-changes-to-app-shipped-configuration` 5.3.
- **Question:** the surface is API only and an app import has no HTTP route, so an e2e cannot set up an app-shipped schema. 5.2b covers the flow against a real database.
- **Options:**
  - (a) **(Recommended)** Accept 5.2b; mark the scenario `@e2e exclude` with that reason. Reason: an e2e would need a test-only route.
  - (b) Add an admin import route so the e2e can run.

### 12. Flow code sidecar image: who builds and publishes it? (1 task)

- **App, tasks:** openregister `flow-code-step-in-a-sidecar` 1.2.
- **Question:** lanes may not add or trigger workflows, so no image with a published digest exists.
- **Options:**
  - (a) **(Recommended)** A lane writes a release workflow that builds `flow-code-runner`, pushes it and prints the digest; it runs in the next release window. Reason: repeatable and pinned.
  - (b) You build and push the image once by hand (`make flow-code-runner`) and paste the digest.
  - (c) Defer the sidecar.

### 13. dossiq 1.0: set a date? (1 task)

- **App, tasks:** dossiq `ui-facing-names-are-generic` 7b (deprecated alias routes stay until the next major).
- **Options:**
  - (a) **(Recommended)** No date now; 7b stays open and is re-checked at 1.0. Reason: the aliases cost nothing and offline clients still replay to them.
  - (b) Name a 1.0 target (for example Q1 2027) so the removal is scheduled.
  - (c) Remove the aliases in the next minor after one more deprecation release.

## Actions for Ruben

Ordered by tasks unblocked.

- **A1. keepiq phone session (14 tasks).** With one iPhone and one Android phone (signed builds), run `clients-mobile-apps` 2.3, 2.3.1, 2.5.1, 3.1.1 (TalkBack, VoiceOver), 3.2.3, 3.3.1, 3.6, 4.1.1, 4.4.1, 5.1.1, 5.2.1, 5.3.1 and note the result in a PR; 7.5 and `mobile-login-totp-passkeys` 5.1 then close.
- **A2. Release approvals (11 tasks, plus 2 new).** In a release window (CQ 8879): promote decidiq development to main when you are ready (`platform-accessibility-audit-report` Task 5 and 6 Test; you reverted #2770 on 7 Dec, CQ 8911); cut a dossiq release with `task` as advice default (`advice-onto-task` 5.1 to 5.3, `ask-person-onto-the-user-task-node` 4.2, `dossiq-duplication-to-abstractions` 3.1); a learniq release (`publish-and-sign-as-object-actions` 5.2); a pipelinq beta (openregister `notification-links-in-releases-and-case-insensitive-order` 6.4; .github#832 is merged); one CI-running push of opencatalogi (`officer-flow-accessibility` 1.3) and of openregister (`api-test-coverage` Newman with PCOV).
- **A3. Create the two OpenRegister client repos (7 tasks).** Create `ConductionNL/openregister-client-ts` and `ConductionNL/openregister-client-python`, and set up npm and PyPI trusted publishing for them (`api-client-libraries` 1.3, 2.1, 2.2, 2.3, 3.1, 3.2, 4.1).
- **A4. Release nextcloud-vue to beta and main (2 new tasks, later 1 more).** Unblocks `brand-motif-token` 5 and the `shared-widget-gallery` npm publish; the `vue-3-migration` 6.4 publish under dist-tag `vue3` follows once 6.1 to 6.3 are done.
- **A5. keepiq accounts and keys (4 tasks).** Create `ConductionNL/terraform-provider-keepiq` with the deploy key and GPG signing key (`apps-terraform-provider-publish` 1.1); register the app ids and store listings under the Conduction developer accounts (`clients-mobile-apps` 6.6); review and post the F-Droid merge request text (6.5); provide a macOS runner and an Apple identity for the Safari build (`clients-extension-firefox-and-safari-builds` 1.2).
- **A6. hermiq (3 tasks).** Run one stage against a private test repository through the broker `github` credential (`exapp-stage-workload` 10); pick the host and deploy the sidecar behind the governed CONNECT proxy with the forge host allowed (11); provide a test Windows machine behind an integriq source (`tools-browser-and-computer-use` L91).
- **A7. Screen reader passes (2 tasks).** NVDA and VoiceOver on the opencatalogi officer and citizen flows (`officer-flow-accessibility` 4.3); a WCAG-EM audit with NVDA and Orca for pipelinq (`platform-accessibility-statement` 2.1).
- **A8. keepiq extension passkey test (1 task).** In Chrome and Firefox: enrol, unlock, revoke the app password, remove an admin origin (`extension-passkey-enrolment` 4.2).
- **A9. integriq SCIM manual test (1 task).** Run the acceptance criteria of `harden-scim-consumer-authorization` on a live instance.
- **A10. tilburg-woo-ui check (1 task).** Point tilburg-woo-ui at a local OpenCatalogi and run the checks in `publications-work-with-tilburg-woo-ui` 1.1.
- **A11. Delete two test repos (1 task).** Delete `fedtest-store-*` and `hermiq-skill-test-*` (the broker refuses deletes on purpose) (`federated-config-sharing` L96).
- **A12. OpenBuild e2e (1 task).** Grant the owners role on OpenBuild for the generate, install, run e2e, or run it once yourself (`federated-config-sharing` L98).
- **A13. Post the openbuild#76 correction (1 task).** Post the corrected diagnosis on Conduction/openbuild#76 (`fix-object-read-visibility-gate` 3.3).
- **A14. Publish the default gemeente configuration set (1 task).** From an instance with the brokered GitHub credential, publish decidiq's `profiles/municipality.json` as a repo with topic `openregister-configset` (`store-over-federated-config` 5.3).
- **A15. Microsoft 365 developer tenant (1 new task, plus 3 EXTERNAL).** Provide a tenant: Word and Excel on the web check for `office-document-intake-pane` Task 4 (new); it also unblocks the Outlook check (`messaging-intake-routing-rules` L67) and Graph document search (L32).

### Outside parties where you are the contact (EXTERNAL, 57 tasks after decisions 1 and 2)

These stay EXTERNAL, but each starts with a request only you (or Conduction) can make:

- **Language model accounts (9, hermiq):** a test Claude subscription token, an Anthropic API key and an OpenAI API key on a dev instance.
- **Logius, DigiD, eHerkenning (9, integriq and dossiq):** send Q1 to Q9 to the Logius business consultant; procure BBK credentials, a PKIoverheid certificate, two test DigiD accounts and preproductie access; the eHerkenning contract.
- **Vendor specifications (16, humaniq and integriq):** the IPTO file spec from OCW/DUO (3), SIVI UPA and APG formats (4), the GO RIS API contact (7), the i-Navigator interface (2).
- **Service keys (8, integriq, shillinq, stackiq):** Haal Centraal proefomgeving and KvK test credentials (2), Mollie test key (2), OpenRouteService key (1), Digipoort test certificate (1), Power BI Desktop (1), your ServiceNow developer instance (1).
- **Outside environments (8):** a customer WOO environment (2), the national publication endpoint, cross-municipality ZGW, DSO-LV production auth, statutory gateway endpoints (2), Magister/Somtoday onboarding.
- **Follow-ons (7):** Terraform and OpenTofu registry listing after A5 (2); Chrome/Edge/Firefox store ids after A5 (1); CXP test vectors (2, wait for FIDO); the M365 tenant rows in A15 (2).

## Already answered (lanes can build)

| tasks | answer | source |
|---|---|---|
| openregister `functional-areas-depend-in-one-direction` 2.1, 3.1, 3.2, 3.4, 5.1, 5.2, 5.3, 5.4, 6.1, 6.2, 7.3 (11) | ADR-119 accepted, hydra#820; staged migration in small PRs, both architecture checks green on every step | CQ 8861 |
| openregister `object-write-at-instance-floor` Task 17 and `object-write-sub-500ms` Task 13 (2) | CloudEvents purge approved: command with dry-run count, local demo first, production after the count is logged | CQ 8863 |
| openregister `virtual-schema-semantic-providers` 5.2 (1) | organisation data migrations GO, with dry run and rollback; real-data runs follow the CloudEvents rule | CQ 8889 |
| thematiq `baarn-square-dossiq` 3.3 (1) | house-style licences may be confirmed on the local demo stack only; this is now a LOCALHOST row | CQ 8862 |
| openregister `example-set-frankendesk` L10 (1) | frankendesk#36 is merged; tick the task | CQ 8882 |
| dossiq `frankendesk-case-list-rows` L6, `frankendesk-my-cases-list` 2.1, `frankendesk-onboarding-case-data` 2.1 (3) | the coordinator merges lane FD's frankendesk PRs into frankendesk main; lane FD opens them and writes MERGE PLEASE | CQ 8882 |

## Ruben's answers, 2026-12-10T13:49:14Z (all 13 questions)

1. anonymiq endpoints (filinq image-redaction 3.1/5.1/5.4, propose-grondslag 7.1-7.3): a lane BUILDS them in ConductionNL/anonymiq.
2. Nextcloud Mail List-Unsubscribe (dossiq case-mail 1.1-1.5, duplication 4.6): a lane PREPARES the upstream issue text and the Nextcloud Mail patch; Ruben posts and submits them (write a RELAY line with the branch when ready).
3. dossiq mandate-matrix-asks-decidiq 3.1-3.4: decidiq stays OPTIONAL; keep the local matrix as fallback.
4. dossiq duplication 4.2 + umbrella 5.1-5.3: EXTEND nextcloud-vue CnObjectListWidget (grouping, facets, upload), then retire DossierTab.
5. integriq platform-connector-set-sharing Task 3: ACCEPT the default answers to questions 1-6.
6. integriq course-marketplace Task 6 / Q7: selection fields on the synchronization form; conditions stay with the receiver.
7. decidiq configurable-types 3.4 + decision-types 4.1: BUILD NOW.
8. filinq migrate-signing-to-or-tasks 5.1: BUILD NOW.
9. nextcloud-vue manifest-delta 7.1: ACCEPT the ADR-036 amendment (slotColumns override and delta mode).
10. openregister production-observability: drop serverinfo; DRAW a monitoring tab board, then build it.
11. openregister local-changes 5.3: REQUIRE an e2e (Playwright) test; the integration test is not enough.
12. flow-code sidecar image: a lane WRITES its release workflow.
13. dossiq 1.0: no date now.

- 2026-12-12T08:38:43Z Ruben (12 Dec, via the laptop coordinator): **Dependabot PRs: merge patch and minor bumps on local green** (build + unit tests of that repo), one repo at a time, each merge with [skip ci], into the integration branch (main for openregister, thematiq, launchpad, pipelinq, dossiq; development elsewhere; nextcloud-vue development only). Major bumps are parked for Ruben. openregister keeps mail-mime-parser on 3.x. Only app/dependabot authored PRs; never another developer's.
- 2026-12-12T08:38:43Z Ruben (12 Dec): **two merge lanes on cody**: refresh-c1 (merges the base branch into our own conflicting lane PRs, resolves, re-verifies, pushes) and merge-c1 (merges ready PRs and the Dependabot rule above on local green). Neither touches cloud/mod-* (the or-mod lander owns those).

- 2026-12-12T11:03:25Z Ruben (12 Dec, performance programme, via the laptop coordinator): goal widened to every Conduction app faster than Open Klant and Open Zaak on every operation and on req/s. Decisions: (1) **build a lean OpenRegister API entry point** (ADR + prototype: a front controller that boots only OpenRegister, the database, cache and JWT auth, same permissions and responses; lane perf-lean-n1); (2) **shillinq, keepiq and versioniq get an openapi.json** so the benchmark measures them (lane openapi-n1); (3) **four per-app performance lanes** perf-dossiq-n1, perf-stackiq-n1, perf-portaliq-n1, perf-opencatalogi-n1; the shared OpenRegister read and create work moved from the laptop agents to cloud lanes perf-read-n1 and perf-create-n1 after a laptop reboot.

- 2026-12-12T11:34:39Z Ruben (12 Dec, coverage, via the laptop coordinator): (1) Playwright coverage lanes get fixed apps so all 20 apps move (cov-pw-n1..n10, two apps each); (2) a fleet-wide audit of every @e2e exclusion (audit-excl-n1/n2): an exclusion stays only with a concrete reason a browser cannot test it; (3) five more Playwright lanes; (4) rebuild the Newman measurement (the generated route files were lost). Baseline: cov/DELTA-2026-12-12.md (Playwright 15.0% covered, 58.9% excluded, 26.1% uncovered).

- 2026-12-12T12:20:23Z Ruben (12 Dec): everything OpenRegister has that Nextcloud Tables lacks goes to the Tables project as its backlog. Goals for Tables: extremely fast, with a high-performance backend daemon, and able to run our own applications. For now the apps stay on OpenRegister and the performance programme continues on the lean OpenRegister API entry point (perf-lean-n1). Handover: ~/tables-lanes/OPENREGISTER-PARITY-AND-HPB-2026-12-12.md (laptop) and research/HPB-TABLES-2026-12-12.md on this branch.

- 2026-12-12T15:07:25Z Ruben (12 Dec): **all remaining fleet apps switch to main development (ADR-122)**, in three batches of five: (1) versioniq, keepiq, larpinq, planninq, buildiq; (2) hermiq, learniq, shillinq, stackiq, humaniq; (3) opencatalogi, integriq, filinq, portaliq, decidiq. nextcloud-vue stays on development (its own plan later). Other developers' PRs to development are retargeted to main with a comment, never merged or closed. zaakafhandelapp is out of scope.

- 2026-12-12T15:09:05Z Ruben (12 Dec, via the checker coordinator): the benchmark shows the documented lean entry as a clearly labelled second result; the OFFICIAL GRADE stays on the default setup (index.php, full boot). The performance lanes keep making the default path faster.

- 2026-12-12T21:21:51Z Ruben (12 Dec, going to bed): the laptop coordinator works through the night and makes ALL decisions itself, until Ruben is back. Rule for those decisions: the lane's recommendation if it gives one, otherwise the most conservative reversible option (no data exposure widened, nothing of another developer touched, nothing published, no stable release). Every decision is logged as a coordinator DECISION line in COORDINATOR-QUEUE.md for Ruben's morning review.
