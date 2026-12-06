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
