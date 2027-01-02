## 1. Route resolution (story A)

- [x] 1.1 `AppRouteIndex`: read the manifests of enabled apps that depend on `openregister`, compile `deepLinks` templates and `detail` routes (history and hash form, optional `/index.php`) into one anchored pattern set per app; skip templates without an identifier; log duplicates once
- [x] 1.2 Cache the compiled index in the distributed cache under app id, app version and the manifest file's modification time and size; rebuild on `AppEnableEvent`, `AppDisableEvent` and `AppUpdateEvent`
- [x] 1.3 Extend `ObjectPreviewFormatter::parseReference()` to consult the index after the four OpenRegister shapes, resolving slugs through `DeepLinkRegistryService`'s memoised maps and register/schema path parameters from the match
- [x] 1.4 Card url is the link as given; `getCachePrefix()` returns `{registerId}/{schemaId}/{uuid}` for every URL of the object; the separate deep-link invalidation in `ReferencePreviewInvalidation` stays, for deep links registered only in PHP and not in a manifest (design D4)
- [x] 1.5 Page cards for manifest pages without an object identifier, checking `IAppManager::isEnabledForUser()` and the page's visibility rules; honour `references.pages` and `references.excludePages`
- [x] 1.6 The `conduction-no-access` card for denied, missing and hidden-page links, in `ObjectReferenceProvider` and `AbstractSchemaReferenceProvider`; identical for denied and missing
- [x] 1.7 `resolveReferencePublic()` resolves as the anonymous user; page cards only for public pages
- [x] 1.8 `src/reference/`: register a widget for `conduction-no-access` that shows "No access" with the link, so Talk and Text render it consistently
- [x] 1.9 PHPUnit for every scenario of requirements 1 to 5 and 7 of `app-route-references` and the modified `schema-scoped-reference-providers` requirement, including the query-count test (ten links, ten object reads, one schema read) and the foreign-URL test
- [x] 1.10 Newman: `/ocs/v2.php/references/resolve` for a dossiq route as a reader, as an outsider and for a missing uuid
- [x] 1.11 Docs: `docs/Technical/building-an-app-on-apphost.md` section "Reference cards", and a changelog line for the `null` to "No access" change

## 2. Smart Picker entries and the manifest block (story B)

- [ ] 2.1 Spike: register a reference provider under a non-class service name at `register()` time and resolve it on Nextcloud 32, 33, 34 and 35; record the outcome in design D8 and choose dynamic names or generated classes
- [ ] 2.2 `AppPickerReferenceProvider` and `AppPickerSearchProvider`, one pair per app that declares `references.picker`, ids `openregister-ref-app-<appId>` and `openregister_objects_app_<appId>`, one query over the declared schemas with RBAC and multitenancy, hits linking to the app route
- [ ] 2.3 `@conduction/nextcloud-vue`: add the optional `references` block (`picker: boolean | {schemas: string[]}`, `pages: boolean`, `excludePages: string[]`) to `src/schemas/app-manifest-v2.schema.json`, with a fixture in the manifest validation tests
- [ ] 2.4 An invalid `references` block degrades to no picker entry and no page cards, never a boot failure
- [ ] 2.5 PHPUnit for requirements 6 and 8; Newman on the unified search endpoint for a picker search as a reader and as an outsider
- [ ] 2.6 Docs: how an app declares `references` and `x-openregister-card`, with the dossiq case as the worked example

## 3. Verification

- [ ] 3.1 Test with opencatalogi and stackiq that their existing object links, search results and cards are unchanged
- [ ] 3.2 `openspec validate app-route-references --strict`
