# Lane iafc-sources-are-templates: integriq stops creating ~95 sources on install (24 Dec 2026, priority 10)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: integriq, branch `feature/connector-templates-not-sources` from `main`. Spec first. Small PRs.

## Why
Ruben (24 Dec), on cloud.conduction.nl (integriq installed WITHOUT demo data): "Why does integriq have all these sources?" Koppelingen > Bronnen lists 95 sources (Digipoort SBR, Go1, LinkedIn Learning, Udemy, OCP Data Registry Croatia, DeepL, SmartDocuments, Xential, ...). They come from about 60 register fragments in `lib/Settings/register.d/*.json` that ship `source` objects (e.g. `zgw-consumer-sets.json` 6, `service-desk-connectors.json` 3, `flow-node-demo-sources.json` 3, `course-marketplace-connectors.json` 3, ...), imported with the register on every install and repair, whatever the demo-data choice. Ruben chose: templates, not sources.

## What to build
- **Connector templates become a catalogue, not live sources.** The register fragments stop creating `source` objects. Their definitions become templates the admin picks from: "Bron toevoegen" > "Van sjabloon" (from template) creates one source from the chosen template. There is already `lib/Settings/connector-templates/` (a saas snapshot): reuse that mechanism if it fits; one catalogue, not two.
- **Demo sets** (`flow-node-demo-sources.json` and any other demo-only source) are created only when the admin chose demo data, through the existing demo-data step.
- **Clean-up repair step:** removes seeded sources that are untouched since seeding: never enabled, never called (`Laatste aanroep` empty), not edited, not referenced by any synchronization, flow, endpoint or mapping. Everything else stays. Dry-run first: `occ integriq:...` or the repair output lists what it would remove; the real removal logs each one.
- Configuration packages that ship their own sources (atlassian-jira-tempo, github-issues, ...) are unaffected.
- Tests: fresh install without demo data has no seeded sources; with demo data only the demo sets; the repair keeps every touched or referenced source.

## Do NOT
Do not remove a source anyone configured. Do not merge; the coordinator (local session apps-extra-11) merges.

## Finished
PR(s) open, `composer check:strict` once and `npm run lint`, inherited reds named. Append links to `iafc/RESULTS.md`, create `accounts/done/iafc-sources-are-templates`, say finished.
