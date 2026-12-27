# Build blockers (2026-12-19T10:42Z, lane build-blockers, pool rn-8)

What keeps the open openspec changes (openspec/changes on main minus archive) from being built. Every unchecked task in tasks.md is classified once: BUILDABLE (cloud sandbox can build it now), NEEDS-APP <repo> (code in another fleet repo first; a build-dep lane was added), NEEDS-DECISION (in accounts/archive/FOR-RUBEN-frozen-2026-12-24.md, Build decisions (19 Dec); open ones are needs-ruben issues in ConductionNL/hydra), NEEDS-LAPTOP (a MEASURE PLEASE line per app in the coordinator queue, archived 24 Dec 2026), EXTERNAL, OBSOLETE. Classified from proposal.md, tasks.md and the build lanes' last notes; a quick read, not a build, so a build lane that finds a task misfiled corrects it here.

filinq, larpinq, buildiq, versioniq and planninq have no open changes.

| app | open changes | open tasks | BUILDABLE | NEEDS-APP | NEEDS-DECISION | NEEDS-LAPTOP | EXTERNAL | OBSOLETE |
|---|---|---|---|---|---|---|---|---|
| openregister | 20 | 46 | 17 | 9 | 8 | 6 | 4 | 2 |
| opencatalogi | 3 | 8 | 0 | 5 | 1 | 2 | 0 | 0 |
| learniq | 1 | 1 | 0 | 0 | 1 | 0 | 0 | 0 |
| decidiq | 1 | 2 | 0 | 0 | 2 | 0 | 0 | 0 |
| portaliq | 20 | 58 | 12 | 20 | 11 | 14 | 0 | 1 |
| shillinq | 3 | 6 | 0 | 0 | 0 | 4 | 2 | 0 |
| keepiq | 14 | 60 | 9 | 16 | 4 | 22 | 9 | 0 |
| integriq | 21 | 35 | 1 | 1 | 1 | 5 | 27 | 0 |
| thematiq | 13 | 13 | 1 | 1 | 1 | 10 | 0 | 0 |
| humaniq | 2 | 7 | 0 | 0 | 0 | 0 | 7 | 0 |
| dossiq | 17 | 35 | 9 | 7 | 5 | 3 | 10 | 1 |
| launchpad | 10 | 13 | 2 | 1 | 0 | 10 | 0 | 0 |
| stackiq | 6 | 13 | 6 | 2 | 3 | 1 | 1 | 0 |
| pipelinq | 7 | 8 | 2 | 2 | 0 | 1 | 0 | 3 |
| hermiq | 8 | 15 | 0 | 2 | 0 | 7 | 6 | 0 |
| **all** | 146 | 320 | 59 | 66 | 37 | 85 | 66 | 7 |

## openregister

- **api-client-libraries**
  - NEEDS-APP · 1.3: openregister-client-ts / openregister-client-python: first published release of each library
  - NEEDS-DECISION · 2.1: Ruben: create ConductionNL/openregister-client-ts and -python repos plus npm/PyPI trusted-publishing accounts (create now / defer libraries)
  - NEEDS-DECISION · 2.2: Ruben: create ConductionNL/openregister-client-ts and -python repos plus npm/PyPI trusted-publishing accounts (create now / defer libraries)
  - NEEDS-DECISION · 2.3: Ruben: create ConductionNL/openregister-client-ts and -python repos plus npm/PyPI trusted-publishing accounts (create now / defer libraries)
  - NEEDS-DECISION · 3.1: Ruben: create ConductionNL/openregister-client-ts and -python repos plus npm/PyPI trusted-publishing accounts (create now / defer libraries)
  - NEEDS-DECISION · 3.2: Ruben: create ConductionNL/openregister-client-ts and -python repos plus npm/PyPI trusted-publishing accounts (create now / defer libraries)
  - NEEDS-APP · 4.1: openregister-client-ts: first release (install + typed-generation sections; Java recipe runs in that repo's CI)
- **api-test-coverage**
  - NEEDS-DECISION · Implement: CI integration Newman + PCOV: allow one CI run of api-test-coverage.yml on main to verify the PCOV step (lift [skip ci] once / wait for a release run)
- **apphost-settings-plane**
  - EXTERNAL · 4.2: psalm 7.16 taint-analysis crash (TaintFlowResolution.php:3026 'Undefined array key -2') plus whole-tree debt (modularity, phpcs, migration-version) outside the change
- **consolidate-organisation-on-or**
  - NEEDS-APP · 5.2: opencatalogi: repoint ~8 getCollection('organization') UI sites at the Organisation API; stackiq: own-schema change (235 sites) - its own change
- **example-set-month-dates**
  - OBSOLETE · 2.1: already done: shillinq lib/Settings/example-sets/conduction.json uses {{date:m-n+d}} / {{month:m-n}}; just tick
- **federated-config-sharing**
  - NEEDS-DECISION · Two test repos need manual deletion: a GitHub admin deletes fedtest-store-* and hermiq-skill-test-* repos (delete / keep)
  - NEEDS-LAPTOP · OpenBuild full generate-install-run e2e: run buildiq generate->install->run end to end on a live stack with an owners-role user
- **fix-object-read-visibility-gate**
  - NEEDS-APP · 2.2: buildiq: ~68 failing openbuild e2e tests (not OR); suite must go green on a live stack
  - OBSOLETE · 3.3: Conduction/openbuild is on retired Codeberg; post the correction on ConductionNL/buildiq instead or drop
- **flow-engine-unification**
  - EXTERNAL · 7.1: psalm 7.16 taint-analysis crash (TaintFlowResolution.php:3026 'Undefined array key -2') plus whole-tree debt (modularity, phpcs, migration-version) outside the change; hermiq check:strict not run yet
  - NEEDS-APP · 7.2: ConductionNL/.github hydra-gates: route-auth must follow the AppHost DI alias for the 3 store#* routes (only finding left)
- **functional-areas-depend-in-one-direction**
  - BUILDABLE · 2.1
  - BUILDABLE · 3.2
  - BUILDABLE · 3.4
  - BUILDABLE · 5.1
  - BUILDABLE · 5.2
  - BUILDABLE · 5.3
  - BUILDABLE · 5.4
  - BUILDABLE · 6.1
  - NEEDS-APP · 6.2: ConductionNL/.github: modularity scripts + deptrac recipe in the hydra-gates package
  - NEEDS-APP · 7.3: the 19 fleet apps: retype ObjectService/ObjectEntity references against the published contract
- **notification-links-in-releases-and-case-insensitive-order**
  - NEEDS-LAPTOP · 6.4: after .github#832 + a pipelinq beta: GET /api/manifest/pipelinq on cloud.conduction.nl = 200 and 'Client changed' notification opens the client
- **object-level-sharing-and-private-scope**
  - NEEDS-APP · 8.3: doriath: migrate dashboard sharedWith[] to grants; OR flows also need to become objects first
  - NEEDS-APP · 8.5: doriath: 8.3 first (nothing may still read the bespoke lists)
- **object-write-at-instance-floor**
  - NEEDS-LAPTOP · Task 17: purge ~46k junk CloudEvents on the dev instance DB (SELECT count first, scoped delete)
- **object-write-sub-500ms**
  - NEEDS-LAPTOP · Task 13: same purge as object-write-at-instance-floor task 17 (duplicate); run once on the dev instance
- **openregister-legacy-quality-cleanup**
  - BUILDABLE · 3.2
  - BUILDABLE · 3.3
  - BUILDABLE · 5.2
- **per-record-category-write**
  - NEEDS-LAPTOP · 1.3: live: archivist sets category on a classificationProperty schema, retention follows; non-archivist gets 403
- **remove-file-ownership-storage-rename**
  - EXTERNAL · WOO env after 2.x release: a WOO customer environment running the 2.x release: sync with attachments leaves no ownFile log lines
- **shared-credentials-and-flows**
  - EXTERNAL · 9.1: psalm 7.16 taint-analysis crash (TaintFlowResolution.php:3026 'Undefined array key -2') plus whole-tree debt (modularity, phpcs, migration-version) outside the change
- **store-over-federated-config**
  - NEEDS-DECISION · 5.3: publish the default gemeente config set: which repo gets the openregister-configset topic and a brokered GitHub credential (create now / defer)
- **unit-test-coverage**
  - BUILDABLE · Implement: Test All Code Paths
  - BUILDABLE · Implement: Test All Service Classes
  - BUILDABLE · Implement: Test All Db Entities
  - BUILDABLE · Implement: Test All BackgroundJob/Command/Cron/Listener
  - BUILDABLE · Implement: CI Integration with check:strict
  - BUILDABLE · Implement: Test Naming Convention
- **virtual-schema-semantic-providers**
  - NEEDS-LAPTOP · 5.2: run occ openregister:organisations:adopt dry run then --apply on production from a host that reaches it (localhost done)

## opencatalogi

- **dcat-sparql-endpoint**
  - NEEDS-APP · 1.1: openregister: a SPARQL/query endpoint (decision 28 Nov option c; alt: ARC2 SQLite store release = EXTERNAL)
  - NEEDS-APP · 1.2: openregister: a SPARQL/query endpoint (decision 28 Nov option c; alt: ARC2 SQLite store release = EXTERNAL)
  - NEEDS-APP · 2.1: openregister: a SPARQL/query endpoint (decision 28 Nov option c; alt: ARC2 SQLite store release = EXTERNAL)
  - NEEDS-APP · 2.2: openregister: a SPARQL/query endpoint (decision 28 Nov option c; alt: ARC2 SQLite store release = EXTERNAL)
  - NEEDS-APP · 3.1: openregister: a SPARQL/query endpoint (decision 28 Nov option c; alt: ARC2 SQLite store release = EXTERNAL)
- **officer-flow-accessibility**
  - NEEDS-DECISION · 1.3: cite a CI job running the a11y specs: allow one Code Quality run on development / wait for a release run (no-CI rule)
  - NEEDS-LAPTOP · 4.3: a person runs NVDA and VoiceOver passes on officer and citizen flows
- **publications-work-with-tilburg-woo-ui**
  - NEEDS-LAPTOP · 1.1: point tilburg-woo-ui at a local OpenCatalogi: list+facets, schemas[or], publication+files, /uses /used, no CORS errors

## learniq

- **publish-and-sign-as-object-actions**
  - NEEDS-DECISION · 5.2: remove the two deprecated routes: now (only unstable pre-releases carried the deprecation) / after the next stable release

## decidiq

- **platform-accessibility-audit-report**
  - NEEDS-DECISION · Task 5 Test: promote development to main so the first main Code Quality run produces the wcag-audit-report artefact (promote now / wait)
  - NEEDS-DECISION · Task 6 Test: same: read the wcag-audit-report artefact after development is promoted to main

## portaliq

- **action-draft-label**
  - NEEDS-LAPTOP · T3: live: learniq trainer form on esdoornveen portal shows 'Bewaren voor later'
- **aside-note-counts**
  - NEEDS-LAPTOP · 2.1: render check on conduction demo, mijn-conduction tickets page
  - NEEDS-APP · 2.2: pipelinq: projected measured values for Reactietijd and Tevredenheid
- **aside-note-planned-maintenance**
  - NEEDS-LAPTOP · 4: render check on conduction demo (Storingen en onderhoud)
- **aside-note-widget**
  - NEEDS-LAPTOP · Render check on mijn-commonground: render check of aside notes on mijn-commonground
- **client-account-invitation**
  - NEEDS-APP · 6: pipelinq: client-portal-account change still open; merge it after this one and note order in both PRs
- **client-documents-overview**
  - NEEDS-APP · 4: pipelinq: contract attachments collection scoped on clientId (not in PortalClientCollections)
  - NEEDS-LAPTOP · 5: render Documenten as fatima in nl and en on conduction demo
- **client-environment-status**
  - BUILDABLE · 2
  - BUILDABLE · 4
  - NEEDS-APP · 5: stackiq/pipelinq: a ticket per planned update to record the client's agreement on
  - NEEDS-APP · 6: stackiq: environment pages that fix the per-block absence wording
  - NEEDS-APP · 7: stackiq: client-side version report sender for self-hosted (stackiq Q5)
  - BUILDABLE · 8
  - BUILDABLE · 9
- **client-organisation-users**
  - NEEDS-DECISION · 0: Q1: how the portal reaches a client environment's users: platform API broker (Argo) / service account per environment / not at all (ticket only)
  - BUILDABLE · 1
  - BUILDABLE · 2
  - NEEDS-APP · 3: shillinq: seat limit on the client's subscription (now app setting clientSeatLimit)
  - NEEDS-DECISION · 5: Q2: client-org sign-in: pick per-org OIDC broker by e-mail domain in the operator's portal / not offered
  - NEEDS-DECISION · 6: Q1 (environment access path) plus a consent/visibility field per environment
  - BUILDABLE · 7
  - BUILDABLE · 8
- **client-plan-order**
  - NEEDS-DECISION · 0: Q1 package catalogue owner: shillinq products/price lists / operator register; Q3 prospect request: pipelinq lead + portal and/or platform admin account
  - NEEDS-DECISION · 1: Q1 catalogue owner (shillinq / operator register); nothing with a price starts before it
  - NEEDS-DECISION · 2: Q3: prospect request as pipelinq lead or ticket; admin account = portal / platform / both
  - NEEDS-APP · 3: shillinq: sales order create action from a portal account (Q4) and plans kind
  - NEEDS-APP · 4: shillinq: sales order create for waiting orders (rule built; storage/page follow order flow)
  - NEEDS-APP · 5: shillinq: sales order create to place the waiting order
  - NEEDS-DECISION · 6: Q1 catalogue owner: quote request hangs off calculator/order pages
  - BUILDABLE · 7
  - NEEDS-APP · 8: shillinq: order page (task 3) to link to
  - NEEDS-DECISION · 9: Q1: sum and proration tests need the catalogue/prices
- **client-portal-places-every-app-page**
  - NEEDS-LAPTOP · Live check on the Conduction demo: Fatima's menu reads Overzicht, Tickets, Documenten, Berichten, Omgeving, Team
- **client-portal-provisioned-accounts**
  - NEEDS-LAPTOP · 3: workspace-demo seed.sh provisions clients with `occ portaliq:account:provision --verified-email` since workspace-demo#320; left is the live sign-in check on mijn-conduction (cb-7, 24 Dec, from workspace-demo#383)
  - NEEDS-APP · 4: workspace-demo: archive after seed.sh task 3 lands
- **client-support-contract**
  - NEEDS-APP · 0: pipelinq: priority target, paused clock, followers, mark-as-solved on clientRequests; shillinq contract facts + UBL check
  - NEEDS-APP · 1: pipelinq: tabs, export and promise per row wait on task 0 fields
  - NEEDS-APP · 2: pipelinq: timeline, followers and mark-as-solved action on clientRequests
  - NEEDS-APP · 3: pipelinq: SLA clock reported on clientRequests
  - NEEDS-APP · 4: pipelinq: clientServiceLevels collection (targets + measured values)
  - BUILDABLE · 5
  - NEEDS-DECISION · 6: Q3: sign processing agreement via portal-document-signing on a pipelinq contract document, yes/no (plus Q2 shillinq contract facts)
  - NEEDS-APP · 7: shillinq: UBL file per sales invoice offered to portal; subscription contract facts (Q2)
  - NEEDS-APP · 8: pipelinq: contract attachments collection (same as client-documents-overview 4)
  - NEEDS-DECISION · 9: Q4: support hour budget owner: planninq time / shillinq bundle on subscription / drop
  - NEEDS-DECISION · 10: Q5: operator contact person = pipelinq owner of the client, or another source
  - BUILDABLE · 11
- **example-site-reinstall-completes-portal**
  - NEEDS-LAPTOP · 2.1: reinstall mijn-conduction on cloud instance and see emblem in signed-out header
- **example-site-reload**
  - BUILDABLE · 3.1
  - NEEDS-LAPTOP · 4.1: install a site, change its json, reload via route, show replaced and kept items
- **meter-term-words**
  - NEEDS-LAPTOP · 2.1: render waiting ticket meter on mijn-conduction
- **portal-action-form-steps**
  - NEEDS-LAPTOP · RENDER CHECK on the laptop: /tickets 'Nieuw ticket' on both client portals
- **portal-chrome-lockup-and-split-sign-in**
  - NEEDS-LAPTOP · 3: render both sign-in pages and headers against boards; then merge spec and archive
- **portal-declared-overview**
  - OBSOLETE · 4.1: built on main: src/site/components/mijn/GreetingBlock.vue; just tick it
  - NEEDS-LAPTOP · 5.3: render both portals in conduction demo and compare with boards
- **record-head-row-action**
  - NEEDS-LAPTOP · 2.1: render check of record head row action on both client portals
- **staff-only-app-menu-entry**
  - NEEDS-LAPTOP · Live check on the demo: noor no longer sees Portaliq in app menu; admin still does

## shillinq

- **hours-to-humaniq**
  - NEEDS-LAPTOP · 2.2: run subject-audit count on shared dev instance :8080 and reachable installs, record in design.md
  - NEEDS-LAPTOP · 2.3: proceed only after 2.2 counts are all zero on shared dev instance
  - NEEDS-LAPTOP · 4.4: side-by-side compare-period runs on dev instance/installs; hours also need copying into humaniq TimeEntry first
  - NEEDS-LAPTOP · 4.5: full-year compare-urencriterium on dev instance/installs before pointing guard at humaniq
- **receivables-payment-links**
  - EXTERNAL · 4.1: Mollie test API key (vendor) for integriq's Mollie test source
- **tax-cbcr-and-pillar2-returns**
  - EXTERNAL · 2.1: OECD CbC v2.0 and GIR XSD packages; site 403s scripts, a person must download and check terms

## keepiq

- **apps-terraform-provider-publish**
  - NEEDS-DECISION · 1.1: org admin must create ConductionNL/terraform-provider-keepiq with deploy+GPG keys: do it now / defer publishing
  - EXTERNAL · 1.2: Terraform Registry + OpenTofu Registry registration of conductionnl/keepiq
  - EXTERNAL · 2.1: needs the provider published on the registries (1.2) before README can point there
- **client-admin-handover**
  - NEEDS-APP · 1.2: portaliq: handover reveal screen passing itemType to SecretReveal
  - NEEDS-APP · 1.3: stackiq: machine client calling the environment-login-requests route
  - NEEDS-LAPTOP · 1.5: Playwright handover test on a dev stack (plus portal reveal passing itemType)
- **client-organisation-scope**
  - NEEDS-DECISION · 0.1: agree the three event classes + answer shapes with pipelinq/portaliq lanes: accept keepiq's draft shapes / revise
  - NEEDS-APP · 2.1: pipelinq: listener answering ClientOrganisationsRequestedEvent
  - NEEDS-APP · 2.2: portaliq: contact linking, clientOrganisation claim, ClientContactsRequestedEvent listener
  - NEEDS-APP · 2.3: stackiq: installation record with pipelinq client id + ClientEnvironmentsRequestedEvent listener
  - BUILDABLE · 3.1
- **client-rotation-request**
  - NEEDS-APP · 2.1: portaliq: Rotate page + request progress in list
  - NEEDS-DECISION · 2.2: Q1 who owns the support agreement/maintenance windows: pipelinq / portaliq / new app
  - BUILDABLE · 3.1
- **clients-extension-firefox-and-safari-builds**
  - EXTERNAL · 1.2: Apple: macOS runner + Apple developer identity for Safari conversion
- **clients-mobile-apps**
  - NEEDS-LAPTOP · 2.3: first emulator run of BiometricUnlockTest/BiometricEnrolmentTest (Mobile e2e workflow)
  - NEEDS-LAPTOP · 2.3.1: biometric unlock + re-enrolment invalidation on a real iPhone and Android phone
  - NEEDS-LAPTOP · 2.5.1: device-lock check on an iPhone
  - NEEDS-LAPTOP · 3.1.1: TalkBack + VoiceOver pass on item detail
  - NEEDS-LAPTOP · 3.2.3: edit login with team-folder copy and partner share on a phone
  - NEEDS-LAPTOP · 3.3.1: clipboard preview hidden on real Android + iPhone
  - NEEDS-LAPTOP · 3.6: iOS simulator run of VaultFlowsUITests password Send step; universal links need AASA per server
  - NEEDS-LAPTOP · 4.1.1: autofill in Chrome/Firefox on a phone + Gboard inline suggestions
  - NEEDS-LAPTOP · 4.4.1: signed iOS build: QuickType fill in Safari/app + Face ID
  - NEEDS-LAPTOP · 5.1.1: passkey ceremony in browser on Android 14
  - NEEDS-LAPTOP · 5.2.1: signed iOS build: passkey ceremony in Safari/app
  - NEEDS-LAPTOP · 5.3.1: cross passkey sign-in extension<->phone
  - EXTERNAL · 6.5: F-Droid fdroiddata merge request (PO approves text first)
  - EXTERNAL · 6.6: Apple App Store / Google Play developer accounts, needs PO
  - NEEDS-LAPTOP · 7.5: gated on the manual phone checks above before parity row + archive
- **extension-passkey-enrolment**
  - NEEDS-LAPTOP · 0.2: read published store ids and record Firefox origin from a real Firefox 150 ceremony
  - NEEDS-LAPTOP · 4.2: manual enrol/unlock/revoke/remove-origin in Chrome + Firefox on live instance
- **handover-hardening**
  - BUILDABLE · 1.1: - (needs a second-person review afterwards)
  - BUILDABLE · 1.3
  - NEEDS-LAPTOP · 2.6: log scan on a real test instance (REQ-HHD-008)
  - NEEDS-APP · 3.1: portaliq: reveal pages in both portals to put CSP on (portal-handover 4.1)
  - NEEDS-APP · 3.2: portaliq: sensitive relay (portal-handover 4.1) not built
  - EXTERNAL · 4.1: external code reviewer + penetration tester
  - BUILDABLE · 5.1
- **handover-receipt-and-status**
  - NEEDS-APP · 2.1: portaliq: confirm step, Done page, logs, status words per portaliq-contract §3
  - BUILDABLE · 3.1
- **keepiq-share-recipient**
  - NEEDS-LAPTOP · 2.1: render LinkShareAccess (desktop + phone) against the CnKqLinkOpen boards
  - NEEDS-APP · 2.2: portaliq: portal reveal block (portal-handover 4.1) to use SecretReveal in
  - NEEDS-LAPTOP · 2.3: Playwright confirm/done/gone flow on a dev stack
  - NEEDS-APP · 3.2: portaliq: gated on portal-handover 4.1 + render check before archive
- **mobile-login-totp-passkeys**
  - NEEDS-LAPTOP · 5.1: gated on clients-mobile-apps archive (its manual phone checks)
- **passwork-sync**
  - EXTERNAL · 1.1: Passwork 7 test vault to record real API responses
  - NEEDS-APP · 1.2: design-system: KqPassworkSync + KqAdminPasswork boards on identity.conduction.nl/screens
  - NEEDS-APP · 4.2: design-system: boards from 1.2 (plus integriq mock-mode Passwork source)
  - BUILDABLE · 4.3
  - BUILDABLE · 5.1
  - NEEDS-LAPTOP · 5.2: pilot on cloud.conduction.nl with a real Conduction Passwork vault, compare counts
  - NEEDS-LAPTOP · 5.3: gated on 5.2 pilot before archive
- **portability-cxp-cross-provider-transfer**
  - EXTERNAL · 1.1: FIDO Alliance published CXP test vectors
  - EXTERNAL · 3.2: gated on 1.1 CXP vectors
- **portal-handover**
  - (26 Dec, rn-7) 0.2 done: portaliq-contract.md is what portaliq built against. 4.1 and 4.2 built on portaliq main (EndpointCollectionSource, SensitiveActionKeys relay with no-store, SensitiveReveal, HandoverNoticeListener, ClientContactsListener, credentialHandovers pages and side notes in mijn-conduction and mijn-commonground); the tab count needs keepiq#2527 (keepiq declares the badge). Board polish continues in portaliq#5380-5383, #5293, #5294.
  - NEEDS-APP · 5.1: openwoo-app-config: retire burnstore.py once commonground Start flow creates admin account
  - BUILDABLE · 6.1

## integriq

- **berichtenbox-client**
  - EXTERNAL · 0.2: Logius (business consultant) answers Q1-Q9; Q2 CPA values and Q3 limit block task 3
  - EXTERNAL · 6.1: Logius Berichtenbox preproductie access plus two DigiD test accounts
  - EXTERNAL · 6.2: test report for Logius, follows 6.1 preproductie run
- **berichtenbox-digital-post-adapter**
  - EXTERNAL · Task 8 Implement (live network leg): Logius BBK OAuth credentials + PKIoverheid server certificate (procurement); also needs openregister CredentialBrokerService::issueSigningMaterial
  - EXTERNAL · Task 8 Test (Logius preproduction): Logius preproduction environment access plus the Task 8 credentials
  - EXTERNAL · Tell dossiq when a real transport binds: waits on Task 8 (Logius credentials, PKIo certificate)
- **brp-relations-read**
  - EXTERNAL · Live pass against Haal Centraal proefomgeving: Haal Centraal BRP proefomgeving credentials authorised for the three relation fields
- **class-roster-import-target**
  - EXTERNAL · 3b Magister/Somtoday APIs: Magister and Somtoday institution-level vendor onboarding
- **connectors-digipoort-sbr-filing**
  - EXTERNAL · Test (scripted log provider + preproduction delivery): Logius Digipoort preproduction test certificate
- **connectors-graph-document-search**
  - EXTERNAL · Test (live search M365 dev tenant): Microsoft 365 developer tenant for the owed live pass (PHPUnit part done)
- **connectors-inavigator-case-types**
  - EXTERNAL · Task 2 Implement: i-Navigator vendor interface document or real export (Task 1 closed as blocked)
  - EXTERNAL · Task 2 Test: same: needs i-Navigator fixture from the vendor
- **decidesk-ris-import-go-investigation**
  - EXTERNAL · 1.1: GemeenteOplossingen (GO/iBabs) RIS API product and base URL
  - EXTERNAL · 1.2: GO RIS API auth model and per-municipality identifiers
  - EXTERNAL · 1.3: GO RIS API read endpoints and pagination docs
  - EXTERNAL · 1.4: GO sample payloads (needs API access)
  - EXTERNAL · 1.5: GO: whether individual votes are exposed
  - EXTERNAL · 2.2: GO mappings wait on the 1.x API investigation
  - EXTERNAL · 2.3: GO synchronizations wait on the 1.x API investigation
- **environment-status-sources**
  - NEEDS-LAPTOP · 7: live run against a real instance once stackiq flows are on main (human step, cluster/cloud.conduction.nl)
- **fetch-file-skip-empty-document-id**
  - EXTERNAL · After the release on a WOO environment: customer WOO environment after release: sync over case with empty document id leaves one object, no 500
- **gateway-declared-data-feeds**
  - NEEDS-LAPTOP · Power BI Desktop pulls ledger-lines: Power BI Desktop / OData connector pulling ledger-lines from a dev instance
- **harden-scim-consumer-authorization**
  - NEEDS-LAPTOP · Manual testing against acceptance criteria: contributor's manual test of SCIM authorization on a live instance
- **messaging-intake-routing-rules**
  - NEEDS-LAPTOP · Test (PHPUnit + manual Outlook check): manual check in Outlook on the web (Ruben, M365 tenant)
- **messaging-payment-command-settlements-and-point-of-sale**
  - EXTERNAL · Test (Mollie test key dispatch): Mollie test API key on a dev instance
- **office-document-intake-pane**
  - NEEDS-LAPTOP · Sideload the manifest in Word/Excel web: sideload add-in in Word/Excel on the web, send matching and non-matching document (Ruben, M365 tenant)
- **passwork-source**
  - EXTERNAL · 1.2: Passwork test account to record token-expired and refresh answers
  - NEEDS-APP · 2.1c: .github: merge ConductionNL/.github#1058 (vendored connections.schema.json for the hydra-gates gate)
  - EXTERNAL · 4.2 Archive the change: waits on 1.2 (Passwork test account) and 2.1c
- **publication-regime-mappings-from-decidiq**
  - EXTERNAL · 2.3: environment with the national publication endpoint and its credentials
- **registry-bindings-speak-the-registry-api**
  - EXTERNAL · Live pass Haal Centraal + KvK: Haal Centraal proefomgeving and KvK test API credentials
- **setup-example-set-contract**
  - BUILDABLE · Offer the Conduction example set
- **sources-route-distance-and-rdw-lookup**
  - EXTERNAL · Test (PHPUnit; live OpenRouteService run): OpenRouteService API key on a dev instance
- **statutory-gateways-and-frameworks**
  - EXTERNAL · Task 3 seeded mock-mode sources: CORV (Justid) and GGK (Inlichtingenbureau) endpoints not public
  - NEEDS-DECISION · Task 6 routing ZGW reads/writes through binding: who builds the external Zaken API adapter the call sites wait on: integriq vs openregister vs drop the routing (no change exists for it)

## thematiq

- **conduction-new-notifications**
  - no open tasks (ready to archive?)
- **conduction-new-shell-and-dialogs**
  - no open tasks (ready to archive?)
- **conduction-new-signin**
  - no open tasks (ready to archive?)
- **create-menu-one-entry-per-kind**
  - BUILDABLE · 2.1
  - NEEDS-LAPTOP · 2.2: quick-add menu on cloud.conduction.nl: seven entries, dividers between groups
- **files-details-slot**
  - NEEDS-LAPTOP · 2.1: Office EU demo :8820: chip next to a .docx name, note under Sharing
- **files-list-footer-line**
  - NEEDS-LAPTOP · 2.1: Office EU demo :8820: the line under the file list
- **header-style-dark**
  - NEEDS-LAPTOP · 2.2: Office EU demo :8820: readable lockup, light search field, name and role on navy bar
- **login-hex-wave**
  - NEEDS-DECISION · 10: IBM Plex Mono for kickers: bundle the font (OFL, extra woff2) vs accept system monospace fallback and close
- **officeeu-files-content-bar**
  - NEEDS-LAPTOP · Render check on the officeeu demo: officeeu demo: files content bar renders
- **officeeu-files-recommendations**
  - NEEDS-LAPTOP · Render check on the officeeu demo: officeeu demo: files recommendations render
- **officeeu-files-sidebar**
  - NEEDS-LAPTOP · Render check on the officeeu demo: officeeu demo: files sidebar renders
- **token-set-inheritance**
  - NEEDS-LAPTOP · 3.1: browser/axe proof for frankendesk on a Nextcloud stack
  - NEEDS-LAPTOP · 3.2: parent task; only 3.2c (browser proof) left open
  - NEEDS-LAPTOP · 3.2c: core-apps axe + screenshots for the ten sets whose dark file changed
- **token-set-menu-defaults**
  - NEEDS-APP · 2.1: workspace-demo: conduction seed lines dropped in workspace-demo#384 (open, waits on its merge); officeeu keeps them until its thematiq pin (1.3.0-beta.11) moves past the set defaults, and keeps menu.pinned for pipelinq (cb-7, 24 Dec, from workspace-demo#383)

## humaniq

- **education-staff-deployment-and-count**
  - EXTERNAL · 3.1: IPTO file specification from OCW/DUO (not public; also confirm PO scope)
  - EXTERNAL · 3.2: fixture and file layout wait on the OCW/DUO IPTO spec (3.1)
  - EXTERNAL · 3.3: Export IPTO action waits on the IPTO layout (3.1); endpoint already done
- **filings-pension-upa-message**
  - EXTERNAL · 2.1: SIVI UPA XSD and APG ABP delivery format, with licence terms
  - EXTERNAL · 2.3: UPA/APG builders need the SIVI/APG schemas (2.1)
  - EXTERNAL · 2.4: stored-file part waits on the 2.3 builders (SIVI/APG schemas)
  - EXTERNAL · 3.1: delivery scenarios and live ABP check wait on SIVI/APG schemas; e2e fixme until 2.3

## dossiq

- **advice-onto-task**
  - BUILDABLE · 4.5b: integriq's eHerkenning IdP adapter is on main (integriq#5158 closed, 27 Dec 2026): build the portal path on it
  - NEEDS-DECISION · 5.1: advice_store default is still `schema`: flip it to `task` now (then one release, then remove) / keep schema until 4.5b portal path lands
  - NEEDS-DECISION · 5.2: follows 5.1: same choice (flip advice_store default to task now / wait for 4.5b)
  - NEEDS-DECISION · 5.3: follows 5.1 removal: same choice (flip advice_store default to task now / wait for 4.5b)
- **ask-person-onto-the-user-task-node**
  - BUILDABLE · 4.2
- **case-mail-through-the-mail-account-with-rfc-8058**
  - EXTERNAL · 1.1: upstream Nextcloud Mail issue/PR for extra headers (Ruben posts it, DCO sign-off)
  - EXTERNAL · 1.2: Nextcloud Mail release with the custom-header option (LocalMessage::setExtraHeaders)
  - EXTERNAL · 1.3b: waits on 1.2: Nextcloud Mail header option shipping
  - EXTERNAL · 1.4: waits on Nextcloud Mail header option
  - NEEDS-LAPTOP · 1.5: live pass: term notice and case mail land in Mail sent folder with both RFC 8058 headers (after upstream Mail ships)
- **conduction-issues-case-type**
  - NEEDS-LAPTOP · 4: install conduction-issues package + conduction set on a dev instance and check the case list renders
  - NEEDS-APP · 5: integriq: Jira source/import connector
- **dossiq-decisions-to-decidiq**
  - NEEDS-LAPTOP · Waiting on Q-dossiq-L6-4 (DMN retirement): confirm MoveDecisionTablesToOpenRegister repair reports nothing left on live instances, then drop decisionTable schema + repair in one PR
- **dossiq-delivers-nothing**
  - EXTERNAL · When a municipality's zaaksysteem needs StUF-ZDS updates: first municipality/customer needing case updates over StUF-ZDS
  - EXTERNAL · When a real MijnOverheid transport is commissioned: MijnOverheid Berichtenbox transport commissioning (Logius/customer)
  - EXTERNAL · When cross-municipality ZGW push activates: a customer activating cross-municipality ZGW push
  - EXTERNAL · DSO-LV production auth OAuth2 + PKIoverheid: DSO-LV production credentials / PKIoverheid mTLS certificate (Omgevingsloket/customer)
- **dossiq-duplication-to-abstractions**
  - NEEDS-DECISION · 3.1 Advice: integriq's eHerkenning adapter is on main (integriq#5158); still waits on advice-onto-task 4.5b and the advice_store default decision
  - BUILDABLE · 3.2 Inspection checklists
  - BUILDABLE · 4.2 Documents
  - EXTERNAL · 4.6 Contacts and email: email half waits on upstream Nextcloud Mail header option (case-mail change); contacts done
  - EXTERNAL · 5.1: umbrella done-state; last blockers are upstream Nextcloud Mail (4.6) and integriq eHerkenning (3.1)
  - BUILDABLE · 5.2
  - BUILDABLE · 5.3
- **e2e-citation-integrity**
  - BUILDABLE · 6.3
- **example-set-wizard-step**
  - OBSOLETE · Switch the loader to OpenRegister's: ExampleSetLoader already resolves OpenRegister's ExampleSetInstallerInterface/ExampleSetCatalogueInterface (lib/Service/ExampleSetLoader.php); tick it
- **frankendesk-case-list-rows**
  - NEEDS-APP · frankendesk seed installs werkplek-beheer before: frankendesk: seed installs werkplek-beheer before the set (lane FD)
- **frankendesk-my-cases-list**
  - NEEDS-APP · 2.1: frankendesk: seed drops its own menu_overlay and pins this commit (lane FD)
- **frankendesk-onboarding-case-data**
  - NEEDS-APP · 2.1: frankendesk: pin this dossiq commit (lane FD)
- **inspection-checklists-onto-task**
  - BUILDABLE · 5 Remove
- **procedures-are-configuration-dossiq**
  - NEEDS-APP · T04: integriq: StUF/DigiD/eHerkenning/ZGW/ZTC adapters moved in, after adopt-connection-registry
  - BUILDABLE · T06
  - BUILDABLE · T07
- **starter-content-and-templates**
  - NEEDS-DECISION · 7.2: approval template: give an approval a request message to approvers (dossiq + decidiq) / drop the approval surface from 7.2 and tick it
- **tour-flows-stop**
  - no open tasks (ready to archive?)
- **ui-facing-names-are-generic**
  - NEEDS-DECISION · 7b: alias routes wait for dossiq 1.0: set a 1.0 date / keep deferred (decided 10 Dec: no date)

## launchpad

- **commercial-dashboard-template**
  - NEEDS-LAPTOP · Render against the board: render commercieel dashboard vs board conduction/LpCommercial(+Phone) in Docker
  - NEEDS-LAPTOP · Ruben: install commercieel on cloud.conduction.nl: Ruben installs commercieel on cloud.conduction.nl for conduction-medewerkers and checks it
  - BUILDABLE · The gaps of the proposal
- **conduction-cloud-r1-calendar**
  - NEEDS-LAPTOP · 2.1: check calendar fallback on cloud.conduction.nl with the affected account
- **conduction-dashboard-seed**
  - NEEDS-LAPTOP · Ruben: install conduction on cloud.conduction.nl: Ruben installs conduction template on cloud.conduction.nl and checks the people widget's group id
  - NEEDS-LAPTOP · Pixel pass against TodayFirst board: pixel pass vs Fable lane's TodayFirst board once merged; tune --today-first-* in thematiq conduction theme
  - BUILDABLE · Gaps 1 to 7 of the proposal
- **dashboard-discussion-widget**
  - NEEDS-LAPTOP · Laptop: place the widget on: place discussion widget on a shared dashboard with Talk; check conversation and revoked-user refusal
- **first-paint-page-column**
  - OBSOLETE · 3.1: already on thematiq main (kvk.css:512-513, rijkshuisstijl.css:85-86), only needs ticking (rn-8 recheck)
- **object-list-totals-next-step-links**
  - NEEDS-LAPTOP · Live check on an instance: live check with pipelinq's conduction example set: totals footer, next-step column, cross-app row/header links
- **template-texts-per-language**
  - NEEDS-LAPTOP · Laptop: install the template: install template, open as English and Dutch reader; texts follow reader language
- **today-first-hex-wave**
  - no open tasks (ready to archive?)
- **today-first-no-title-row**
  - NEEDS-LAPTOP · Laptop: render the conduction dashboard: render conduction dashboard for Noor (seed) and after template install; nothing above the hero
- **today-first-pick**
  - NEEDS-LAPTOP · Laptop: render the conduction dashboard: render for Noor; check overdue, due-today and ticket rows order

## stackiq

- **environment-provisioning**
  - BUILDABLE · 1. provisioningRequest schema and order form
  - BUILDABLE · 2. Integriq flow to platform.commonground.nu: - (Keycloak realm for machine client is an open config question, does not block the template)
  - BUILDABLE · 3. Status flow from PR, Argo
  - NEEDS-APP · 4. Named administrator shown on environment: openwoo-app-config: change machine-api-and-deposit (machine API) must land first
  - NEEDS-APP · 5. keepiq secret request and customer-service: keepiq: open change client-admin-handover
  - BUILDABLE · 6. environment-status-feed S1 reads portal inventory
  - NEEDS-DECISION · 7. Nextcloud-base proposal handed to Robert: Robert applies the Nextcloud-base proposal in design.md by hand, or rejects it; not agent work
- **environment-status-feed**
  - BUILDABLE · 1. Integriq flow templates (platform template, Q4): - (Q4 answered 14 Dec by environment-provisioning D5: read portal inventory)
  - NEEDS-LAPTOP · 8. Live set-up against the sources: human live set-up of the feeds against Nextcloud-base/cluster/cloud.conduction.nl sources
- **environment-uptime-probe**
  - NEEDS-DECISION · 8. Live NC35 run ... beta release: live run done; coordinator merges bump PR stackiq#2839 (0.3.0-beta.4) and publishes the release, or holds it
- **retire-old-portal-routes**
  - NEEDS-DECISION · 3. Remove K2 once Ruben confirms: Ruben: keep K2 removed (tick) or keep participant-direction flow (revert K2 part of stackiq#2604)
- **setup-example-set-contract**
  - BUILDABLE · Offer the Conduction example set once OR: - (OpenRegister SetupController now serves example-sets over HTTP, example-set-admin-http)
- **sharing-itsm-exchange**
  - EXTERNAL · Run against Ruben's ServiceNow developer instance: ServiceNow developer instance (vendor), credentials still to come from Ruben

## pipelinq

- **client-portal-account**
  - NEEDS-APP · 6. Merge after portaliq client-account-invitation: portaliq: open change client-account-invitation must merge first
- **client-request-first-response**
  - NEEDS-APP · 2.3 The month figure in portaliq: portaliq: 'Eerste antwoord deze maand' month figure on the portal
  - BUILDABLE · 2.2 Mark the SLA firstResponse target
- **example-set-wizard-step**
  - BUILDABLE · Switch the loader to OpenRegister's example-set: - (OR now ships Kernel/Contracts/ExampleSetInstallerInterface + ExampleSetListingInterface)
- **link-share-contacts**
  - OBSOLETE · 2.1 keepiq's dialog picks from these rows: done in keepiq: keepiq-share-sender 2.1 contact picker built and archived 2026-12-15; just tick
- **platform-accessibility-statement**
  - NEEDS-LAPTOP · 2.1 Run a WCAG-EM audit ... NVDA and Orca: NVDA and Orca screen-reader pass on the D2 sample pages, added to docs/compliance/wcag-audit-2026-11-30.md
- **ticket-links-known-sender**
  - OBSOLETE · Beta release (coordinator): released: pipelinq#5368 in v0.6.0-beta.7 (19 Dec); just tick
- **website-forms-create-leads**
  - OBSOLETE · Beta release (coordinator): beta released 18 Dec (lane pipelinq-website-leads-1218); only conduction.nl live submit left for coordinator; tick

## hermiq

- **cli-runner-text-turn-dispatch**
  - NEEDS-LAPTOP · Test · live verification OUTSTANDING: runner ExApp on AppAPI+Docker, anthropic cli mode with personal Claude Max token: text turn completes via SSE final, tool turn refused 503
- **exapp-stage-workload**
  - NEEDS-LAPTOP · 10. The forge credential for a PRIVATE clone: built; one live stage with targetArchive against a private repo through broker github credential
  - NEEDS-LAPTOP · 11. The egress fence · control decided: deploy the runner sidecar behind the governed CONNECT proxy with forge host allowed, confirm denial of other hosts
- **hydra-console-agent-leaves**
  - NEEDS-LAPTOP · Task 1 Test · live leaf render: console detail page Agent tab renders the mount(el, props) leaf on a Vue-major-mismatched host
  - NEEDS-APP · Task 6 NOTE: command grant ABSENT: hydra: stage schema in hydra register + hermiq.hydra.commandFlowId app config from console deployment
  - NEEDS-APP · Task 8 Test · NOT RUN (Playwright): hydra: hydra register + hydra-console OpenBuild page must exist before the live Playwright sign-off
- **llm-cli-runner-exapp**
  - NEEDS-LAPTOP · 3.3 composer check:strict + PHPUnit green; live: install runner ExApp (AppAPI+Docker), Claude Max turn in cli mode, container reaches only provider host
- **models-prompt-and-answer-cache**
  - EXTERNAL · Task 3 Test (one live Anthropic check): Anthropic API account for a live prompt-cache check
  - EXTERNAL · One live Anthropic session shows cache: Anthropic API account (cache read tokens on second turn)
- **models-provider-connections**
  - EXTERNAL · Task 3 Test (one live OpenAI check): OpenAI account for live Responses API check
  - EXTERNAL · One live walk-through of Claude sign-in: Claude test subscription (Anthropic) for the sign-in walk-through
- **persistent-llm-process**
  - EXTERNAL · Prove no conversation state crosses turns: real claude binary + Claude subscription token for the canary proof
  - NEEDS-LAPTOP · Measure request-start to first MCP packet: Apache access-log gap before/after on same live instance with runner pool
  - NEEDS-LAPTOP · Report the result even if it disappoints: follows the live measurement above
- **tools-browser-and-computer-use**
  - EXTERNAL · One approved click on a test Windows machine: test Windows machine behind an integriq source

