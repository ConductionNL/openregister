# Blocked outside the fleet

Kept current by the cloud coordinator (CLOUD-COORDINATOR.md section 4). Source: unticked tasks in every open openspec change on each repo's development branch (openregister: main, design-system: main), read 2026-12-06T09:53:36Z. Only tasks whose own text names an outside dependency are listed; tasks that only need the fleet's own sandbox stack are not blocked and are not here. A lane that unblocks one deletes its row.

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
| hermiq | tools-code-sandbox, tools-deep-research-report, tools-agent-workspace-and-installed-tools, chat-translate-a-recording | live chat turn / research run / successful publish / translated clip | a model provider account (every one needs a real agent turn) |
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

## Ruben (only he can act)

| repo | what | unblocks it |
|---|---|---|
| stackiq | ServiceNow developer instance | Ruben provides it |
| dossiq | upstream Mail issue (above) | Ruben posts it |
| hermiq | forge credential (above) | Ruben brokers it |
| keepiq / openregister | developer accounts, new client repos (above) | Ruben / org owner |
| opencatalogi | publications 13: test with tilburg-woo-ui (the Softwarecatalogus front end, which lanes never touch) | Ruben or the repo owner runs it, or drops it from the change (decision 2026-12-06T10:12:29Z) |

## Language model and third-party sandboxes (live-5, 2026-12-06T10:28:44Z)

| repo | change | task | unblocks it |
|---|---|---|---|
| filinq | companion-knows-the-open-document | live check: companion answers about the open document | a language model provider for Hermiq (API key or hosted model) |
| filinq | hermiq-ai-tooling | 4.2 live chat walkthrough | same: a language model for Hermiq |
| filinq | mcp-generation-tools | 2.3 live-verify via Hermiq chat, 2.4 screenshots of that conversation | same: a language model for Hermiq |
| shillinq | mcp-action-tool-surface | chat scenarios 2 and 3, chat half of the negative check (JSON-RPC half done 26 Nov) | same: a language model for Hermiq |
| shillinq | platform-help-agent | 3.2 helper answers the period close question | same: a language model for Hermiq |
| dossiq | hermiq-ai-tooling | 5.4 chat scenarios via the Hermiq chat facade | same: a language model for Hermiq |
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
