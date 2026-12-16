# Blocked outside the fleet

Kept current by the cloud coordinator (CLOUD-COORDINATOR.md section 4). Source: unticked tasks in every open openspec change on each repo's development branch (openregister: main, design-system: main), read 2026-12-06T09:53:36Z; rows retired by lane NOTEs since (last edit 2026-12-06T23:40Z: dossiq hermiq-ai-tooling 5.4 retired, helper-shillinq-2 22:52Z). Note: live-7 ran Hermiq chat on a local Qwen2.5-7B (live-2 12:20:57Z recipe), so 'a language model for Hermiq' rows can be tried on that sandbox model before waiting on a hosted key. Only tasks whose own text names an outside dependency are listed; tasks that only need the fleet's own sandbox stack are not blocked and are not here. A lane that unblocks one deletes its row.

## Credential or account

| repo | change | task | unblocks it |
|---|---|---|---|
| integriq | publication-regime-mappings-from-decidiq | 2.3 live delivery to the national endpoint | an environment with that endpoint and its credentials |
| integriq | registry-bindings-speak-the-registry-api | live pass against Haal Centraal proefomgeving and KvK test API | Haal Centraal + KvK test API credentials on the sources |
| integriq | decidesk-ris-import-go-investigation | 2.1-2.3 GO source, mappings, synchronizations | GO (RIS vendor) API access; placeholders may be built now (ADR-003) |
| integriq | class-roster-import-target | 3b Magister / Somtoday APIs | vendor institution-level onboarding |
| hermiq | exapp-stage-workload | 10 forge credential for a private clone | a brokered forge credential (Ruben) |
| hermiq | exapp-stage-workload | 11 egress fence deployment | an infra host to deploy the decided control on |
| keepiq | clients-mobile-apps | 6.6 store listings | Conduction Apple/Google developer accounts (product owner) |
| keepiq | clients-extension-firefox-and-safari-builds | 1.2 Safari build | a macOS runner and an Apple identity |
| hermiq | models-prompt-and-answer-cache | live Anthropic check (cache read tokens on turn 2) | an Anthropic API account |
| hermiq | models-provider-connections | live OpenAI check; Claude sign-in walk-through | an OpenAI API account; a test Claude subscription |
| hermiq | llm-cli-runner-exapp, cli-runner-text-turn-dispatch, persistent-llm-process | live CLI-mode turn, canary, MCP-gap measurement | a Claude Max token (repo owner) |
| hermiq | tools-browser-and-computer-use | approved click on a test Windows machine | a test Windows machine behind an integriq source |
| hermiq | tools-agent-workspace-and-installed-tools (code-sandbox, deep-research, chat-translate done live 6 Dec with a local model; the workspace runs only on the CLI runner path, so it needs the Claude CLI token) | live chat turn / research run / successful publish / translated clip | a model provider account (every one needs a real agent turn) |
| keepiq | clients-mobile-apps, extension-passkey-enrolment | manual phone, store and browser-listing checks | real iPhone/Android devices, signed builds, published store listings |
| stackiq | sharing-itsm-exchange | live run | Ruben's ServiceNow developer instance |
| openregister | api-client-libraries | 2.1 / 3.1 new repos openregister-client-ts / -python | repository creation in ConductionNL (Ruben / org owner) |
| opencatalogi | council-documents-from-notubiz-and-ibabs | 4.2 live harvest from a public Notubiz feed | api.notubiz.nl allowed by the cloud environment network policy (refused by the proxy, 25 Nov and 6 Dec) |

## eHerkenning / DigiD / Logius

| repo | change | task | unblocks it |
|---|---|---|---|
| integriq | berichtenbox-client | 0.2 Q1-Q9 to Logius (Q2, Q3 block task 3) | Logius business consultant answers |
| integriq | berichtenbox-client | 6.1 / 6.2 preproductie test + report | Logius preproductie access + two test DigiD accounts |
| integriq | berichtenbox-digital-post-adapter | test against Logius preproduction | same as above |
| dossiq | procedures-are-configuration-dossiq | T04 StUF/DigiD/eHerkenning clients out to integriq | integriq's eHerkenning/DigiD clients (eHerkenning contract) |
| dossiq | advice-onto-task (D7 option A) | external advisors via eHerkenning | eHerkenning (decision 6 Dec 05:18Z: option B now) |

## Third-party spec or upstream

| repo | change | task | unblocks it |
|---|---|---|---|
| dossiq | case-mail-through-the-mail-account-with-rfc-8058 | 1.1 upstream issue number; 1.3b/1.4 follow 1.2 | Ruben posts the Nextcloud Mail upstream issue; Mail ships RFC 8058 headers |
| integriq | (hold) integriq#3834 guzzle 8 | merge | Nextcloud server ships guzzle 8 |
| shillinq | leges-at-intake | 2.2 payment step kind | ADR-085 amendment (hydra, see decisions) and portaliq#617 |
| humaniq | education-staff-deployment-and-count | 3.1-3.3 IPTO file layout (3.2/3.3 code built, left open on 3.1) | the IPTO field specification from OCW/DUO (not public; searched 14 Nov) |
| humaniq | filings-pension-upa-message | 2.1 UPA/APG 2026 schemas, then 2.3/2.4 builders + guard, 3.1 live ABP filing | SIVI's UPA XSD and APG's ABP delivery format with licence terms (third-party files) |
| filinq | propose-grondslag | 7.x | the OpenAnonymiser team (helper-filinq-1 2026-12-06T22:44:47Z) |

## Ruben (only he can act)

| repo | what | unblocks it |
| conduction-website | promote development (426 commits) onto main: a public deploy; #118 (bbrands02) closed unmerged by departed-prs-d1 | Ruben decides the promotion (coordinator-d1 2026-12-13T09:15:16Z: not promoted meanwhile) |
|---|---|---|
| stackiq | ServiceNow developer instance | Ruben provides it |
| stackiq | retire-old-portal-routes: K2 route removal | Ruben confirms supplier-registered usage on behalf of a participant is no longer a flow (K2 kept until then; coordinator-c1 2026-12-12T11:2xZ) |
| dossiq | upstream Mail issue (above) | Ruben posts it |
| hermiq | forge credential (above) | Ruben brokers it |
| keepiq / openregister | developer accounts, new client repos (above) | Ruben / org owner |
| opencatalogi | publications 13: test with tilburg-woo-ui (the Softwarecatalogus front end, which lanes never touch) | Ruben or the repo owner runs it, or drops it from the change (decision 2026-12-06T10:12:29Z) |
| dossiq / thematiq | zuiddrecht-team-lead-cases: measure LpDepartment in house style baarn (live-5 12:35:59Z) | an administrator confirms the restricted baarn house style's licence in Thematiq admin settings (a lane does not confirm a licence) |
| thematiq | rijkshuisstijl-* (16 changes, task 4/5) and login-brand-caption 3.3: measure on the ministry demo; baarn-app-menu 3.2, baarn-workplace-bar 3.3: measure in style baarn (live-8 7 Dec 00:55Z, blocker line in each tasks.md, thematiq#3091) | an administrator confirms the restricted rijkshuisstijl and baarn house styles' licences in Thematiq admin settings (a lane does not confirm a licence) |
| decidiq | (main branch) | merge decidiq#2770, the revert of #1296 that promoted all of development onto main (b-decidiq 2026-12-06T22:50:54Z); no release ran | Ruben or the laptop coordinator: the cloud coordinator may not merge into an app main |
| openregister | (main releases) | an unstable OR release carrying main since 4 Dec (e.g. #13445 for learniq publish-and-sign 5.2, b-learniq 2026-12-07T03:35:52Z) | release.yml publishes -dev only on a push to main that runs CI; every coordinator merge carries [skip ci] and dispatch offers only beta/rc/stable. Ruben or the laptop: one CI-running push to main, or a beta dispatch (cloud coordinator 2026-12-07T04:00:03Z) |
| openregister | (main merges) or-mod-lander PRs verified green but unmergeable (14461 14472 14479 14481 14483 14485 14490 14498 14506; or-mod-lander 20:03Z and 21:09Z): the main ruleset needs an approving review + required quality checks, and the lander token has no bypass | Ruben (or an org owner) approves them or grants the lander bypass; nextcloud-vue and launchpad coordinator merges still go through (cloud coordinator-a5 2026-12-10T21:15Z) |
| .github | #1025 (gate-18 notification filter check, or-x4) and #1028 (hydra-gates FileTextReaderInterface contract, or-06), open since 5 Dec, base main; #1034 (b-learniq, RegisterSlugResolution docblock copy; gate-67 contract parity on OR main stays red without it), since 8 Dec 16:17Z | Ruben reviews and merges .github (6 Dec rule: .github fixes are his); the cloud coordinators leave them |
| shillinq | tax-cbcr-and-pillar2-returns 2.1: bundle the OECD CbC v2.0 and GIR (Jan 2025) XSD packages | a person downloads both zips in their own browser (OECD answers a Cloudflare challenge to every script); the admin schema folder covers it meanwhile (decision 28 Nov) |

## Language model and third-party sandboxes (live-5, 2026-12-06T10:28:44Z)

| repo | change | task | unblocks it |
|---|---|---|---|
| filinq | companion-knows-the-open-document | live check: companion answers about the open document | a language model provider for Hermiq (API key or hosted model) |
| filinq | hermiq-ai-tooling | 4.2 live chat walkthrough | same: a language model for Hermiq |
| filinq | mcp-generation-tools | 2.3 live-verify via Hermiq chat, 2.4 screenshots of that conversation | same: a language model for Hermiq |
| shillinq | mcp-action-tool-surface | chat scenario 3 granted half (negative check done both surfaces, #3642, live-7 6 Dec 20:01Z) | Digipoort filing credentials (scenario 2 waits on fleet-internal agent attribution, decided 6 Dec 20:3xZ, not external) |
| shillinq | receivables-payment-links | 4.1 three payments end paid | a Mollie test API key on integriq's Mollie source |
| integriq | messaging-payment-command-settlements-and-point-of-sale | one dispatch against a Mollie test key | a Mollie test API key |
| integriq | sources-route-distance-and-rdw-lookup | one live run with an OpenRouteService key | an OpenRouteService API key |
| integriq | connectors-graph-document-search | live search against a Microsoft 365 developer tenant | a Microsoft 365 developer tenant |
| integriq | connectors-digipoort-sbr-filing | one preproduction delivery | a Digipoort test (PKIoverheid) certificate |
| integriq | gateway-declared-data-feeds | Power BI Desktop pulls ledger-lines | Power BI Desktop (Windows) against a reachable instance |
| integriq | messaging-intake-routing-rules | manual check in Outlook on the web | a Microsoft 365 mailbox with the add-in sideloaded |
| integriq | brp-relations-read | live pass against the Haal Centraal proefomgeving | Haal Centraal proefomgeving credentials |

## A person with assistive technology (live-3, 2026-12-06T10:48:25Z)

| repo | change | task | unblocks it |
|---|---|---|---|
| pipelinq | platform-accessibility-statement | 2.1 WCAG-EM audit with NVDA and Orca (16 criteria still 'not evaluated' in docs/compliance/wcag-audit-2026-11-30.md) | a tester running NVDA on Windows and Orca on a Linux desktop; a headless sandbox has neither |
| opencatalogi | officer-flow-accessibility | 4.3 NVDA and VoiceOver pass on the officer and citizen flows | a person with NVDA (Windows) and VoiceOver (macOS); row 15.5 stays open until their pass is in the report |

## Demo / release hosts (cloud coordinator, 2026-12-06T11:20Z; from NEEDS-DEMO-HOST lines 10:48:25Z and after)

Cloud sandboxes cannot reach the shared demo and release instances; a sandbox's empty queue proves nothing.

| repo | change | task | unblocks it |
|---|---|---|---|
| portaliq | cosign-waits-on-the-case | T05 remove the portal hold once no request waits in the portal queue | someone with demo-host access (laptop lane or Ruben) |
| portaliq | submit-creates-the-case-directly | 4.3, 5.5 intake queue and draft drains report zero (decision 139) | same |
| portaliq | instance-loopback-self-calls | T5 drop the Apache Listen 8090 workaround on the :8090 host, /portal/api/tasks answers 200 | same |
| pipelinq | marketing-articles-move-to-portaliq | 4.2 article schema fragment drops after the repair step reports zero failures | same, on the release instances |
| pipelinq | website-forms-submit-into-tickets | 2.3, 4.2b landing and enquiry drains report zero (decision 139) | same |
| hermiq | skill-install-idempotency | export, inspect, delete the two duplicate skill pairs on the shared dev instance | same |
| opencatalogi | publications-reference-the-shared-organisation | 4.1 organisations:adopt then schemas:prune-retired on the fleet's instances (live-4 11:11Z) | same |
| opencatalogi | woo-request-intake-hands-over-to-dossiq | 6.2 read woo_requests_unmigrated on the organisation's instances before group 6 opens (live-4 11:11Z) | same |
| thematiq | pin-link-tiles | measure frankendesk Header and AppMenu: needs the frankendesk seed, no longer a workspace-demo setup (live-1 11:27Z) | a frankendesk demo instance or seed (Ruben / laptop) |
| thematiq | external-app-line-icons | seed and measure frankendesk AppMenu external systems (live-1 11:27Z) | same |
| launchpad | seed-work-packages-project | measure LpDepartment on zuiddrecht-baarn: the Team work packages card reads the demo's OpenProject (workspace-demo demos/zuiddrecht/snapshot/openproject), not run in lane sandboxes (live-launchpad-2 14:45Z) | a demo instance with OpenProject (laptop lane or Ruben) |
| decidiq | platform-accessibility-audit-report | 5/6 wcag-audit-report: Code Quality's wcag step runs only on a tag ref or main, unstable tags never produce it (decidiq lane 14:47Z) | the next beta->main promotion or a Code Quality dispatch on main (Ruben) |

## Sandbox image (cloud coordinator, 2026-12-06T11:20Z)

| repo | what | unblocks it |
|---|---|---|
| openregister | check:strict psalm cannot run in cloud lanes (Ubuntu PHP 8.3.6; Psalm 7.16 needs 8.3.16+), or-x9 11:04Z | an environment setup script with PHP 8.3.16+/8.4 (Ruben / environment owner); until then psalm is measured by CI and the laptop |
| integriq (and any composer app) | GitHub archive downloads (api.github.com zipball, codeload) answer 403 in cloud sandboxes, so composer cannot fetch dists; lanes work around with source installs (integriq-3 15:00Z) | allow codeload.github.com in the environment network policy (environment owner) |
| nextcloud-vue | header-figure-value-font task 5 (launchpad kvk/LpTeamLead family half): the number's font family resolves --kvk-basis-heading-font-family, defined only by the kvk token set, which thematiq refuses to activate until an administrator confirms the house-style licence; line-height half measured 6 Dec (widget-kit-4 recorded 11 Dec) | Ruben confirms the kvk house-style licence
| integriq | passwork-source | 1.2 record token-expired + refresh answers | a Passwork test account |
| openregister, hermiq (any app on theodo-group/llphant) | Security (composer) red: openai-php/client advisory 'Unencoded resource IDs allow authenticated cross-resource endpoint traversal' (affects <=0.21.0; fixed in 0.22.0). theodo-group/llphant 1.10.12 (latest, 18 Nov) requires openai-php/client ^v0.19.2, so the lock cannot move (ag-7, 2026-12-16T12:31:12Z) | an llphant release allowing openai-php/client ^0.22 (upstream third party), then a lock-only bump |
