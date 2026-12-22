# or-schema-sources-l1 progress (branch feature/schema-import-external-sources in ConductionNL/openregister)

## 2026-12-22T10:31:21Z ag-7
Done and pushed (commits 2b9a7ed1, f188b827), unit tests green, phpcs/phpmd/psalm clean on the new files:
- L1.1 SchemaProvider, SchemaProviderPresets (don, ggm, schemaorg), SchemaProviderStore (lib/Service/SchemaImport/Provider/).
- L1.2 SchemaProvidersController index/create/update/destroy + routes. NOT yet: POST /{id}/probe (needs the L1.4 importer interface).
- L1.3 SchemaDocumentFetcher + transport/cache/check/guard (lib/Service/SchemaImport/Fetch/), DI binding in CoreServiceBindings. NOT yet: getToFile() (64 MiB stream, GGM only) and the GitHub trees helper with github_api_token.
Next: L1.4 interface change, then 1.5 RefResolver, 1.6 mapper guard rails, 1.7-1.10, probe route, the deprecated aliases.
Verify before the PR: GGM preset repository is 'Gemeente-Delft/Gemeentelijk-Gegevensmodel' (not confirmed live); composer check:strict not run yet (run once before opening the PR).
diff-check gate FAILs seen (contract-parity, public-endpoint-throttling, manifest-l10n-coverage, procedure-code, perf-budget) look repo-wide/inherited; tests use positional asserts like the rest of tests/ (phpcs.xml covers lib only).
