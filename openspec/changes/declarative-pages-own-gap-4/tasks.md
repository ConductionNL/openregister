# Tasks: declarative-pages-own-gap-4

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 The nc-vue index detail panel: already in nextcloud-vue `development` as `config.splitView` with `config.rowRoute` (CnIndexPage `#split-pane`, mounted by CnPageRenderer). Nothing to build.
- [ ] 1.2a Wait for the runtime register and schema selection on the index page type from #21665, and use it here.
- [ ] 1.3 `masterEntities`: declare as index with `splitView.enabled` and `rowRoute: "masterEntity"` in `src/manifest.json`, plus a `masterEntity` detail page on `/master-entities/:id` that mounts `GoldenRecordDetail`.
- [ ] 1.4 Delete `MasterEntitiesIndex.vue` and its CSS, its `registry.js` entry and its part of `qualityPages.dom.golden.spec.js`.
- [ ] 1.5 Tests: a manifest assertion for the page, a unit test of the panel widget (provenance, missing provenance, not found), and a Playwright check of the panel opening beside the list.
- [ ] 1.6 Screenshot of the converted page in the PR.
