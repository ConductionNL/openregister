# or-schema-sources-l1 progress (branch feature/schema-import-external-sources in ConductionNL/openregister)

## 2026-12-22T10:31:21Z ag-7
Done and pushed (commits 2b9a7ed1, f188b827), unit tests green, phpcs/phpmd/psalm clean on the new files:
- L1.1 SchemaProvider, SchemaProviderPresets (don, ggm, schemaorg), SchemaProviderStore (lib/Service/SchemaImport/Provider/).
- L1.2 SchemaProvidersController index/create/update/destroy + routes. NOT yet: POST /{id}/probe (needs the L1.4 importer interface).
- L1.3 SchemaDocumentFetcher + transport/cache/check/guard (lib/Service/SchemaImport/Fetch/), DI binding in CoreServiceBindings. NOT yet: getToFile() (64 MiB stream, GGM only) and the GitHub trees helper with github_api_token.
Next: L1.4 interface change, then 1.5 RefResolver, 1.6 mapper guard rails, 1.7-1.10, probe route, the deprecated aliases.
Verify before the PR: GGM preset repository is 'Gemeente-Delft/Gemeentelijk-Gegevensmodel' (not confirmed live); composer check:strict not run yet (run once before opening the PR).
diff-check gate FAILs seen (contract-parity, public-endpoint-throttling, manifest-l10n-coverage, procedure-code, perf-budget) look repo-wide/inherited; tests use positional asserts like the rest of tests/ (phpcs.xml covers lib only).

## 2026-12-22T12:08:09Z cb-8
Pushed to feature/schema-import-external-sources (ccca0790..ff9f8cac), no PR yet:
- L1.4 built: SchemaDialectImporter is dialect/probe/browse/import(SourceReference, ImportOptions)/upstreamVersion (SourceReference = provider + reference, so no unit has 3 params; deviation from design.md 3.2's signature, note it in the PR body). Value objects BrowseQuery (pageOf), BrowseResult, ProbeResult, UpstreamVersion, SourceReference. ImportOptions + include/referencePlan/slug/title; ImportedSchema + warnings/references/license. ProviderImportService (probe/browse/preview/upstreamVersion) sits beside SchemaImportService (kept under phpmd TooManyPublicMethods/CBO). PresetDialectAliases answers the deprecated dialect routes via the preset providers; GgmUploadImport holds the upload path until 1.9. SchemaOrg/Ggm importers extend SnapshotDialectImporter (snapshot-backed probe/browse/upstreamVersion). ServiceRegistrar passes the new optional deps explicitly.
- L1.6 part: OpenRegisterMapper::guard (union, nullable, format allowlist -> x-source-format, presentation keys, required from source, warnings with path), proposeSlug/chosenSlug/collides, GuardedSchema, ImportBatchResult (200/207/422). Not yet wired into importers or a batch.
- Local: tests/Unit/Service/SchemaImport 124 OK, schema controller tests OK, coverage run shows no new risky; phpcs/phpmd/psalm clean on the touched files; gate-122 ratchet 0 findings, gate-16 spec coverage 0 (base f188b827). Run phpunit here with php -d auto_prepend_file=<OCP autoloader for vendor/nextcloud/ocp> because bootstrap-unit needs OCP classes and there is no NC tree around the clone.
- Next: 1.5 RefResolver, then 1.7 provenance, 1.8 controller + aliases, 1.9 snapshot retirement, 1.10 nightly job, the probe route, composer check:strict once, PR.
