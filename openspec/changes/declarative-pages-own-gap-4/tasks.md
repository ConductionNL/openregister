# Tasks: declarative-pages-own-gap-4

- [x] 1.1 Write this OpenSpec change.
- [ ] 1.2 Build the missing nc-vue piece (index detail panel) in ConductionNL/nextcloud-vue, PR into `development`: an optional `config.detailPanel` on the index page type that mounts a registered widget beside the list for the picked row.
- [ ] 1.3 `masterEntities`: declare as index + detail side panel in `src/manifest.json`, with `GoldenRecordDetail` registered as a widget.
- [ ] 1.4 Delete `MasterEntitiesIndex.vue` and its CSS, its `registry.js` entry and its part of `qualityPages.dom.golden.spec.js`.
- [ ] 1.5 Tests: a manifest assertion for the page, a unit test of the panel widget (provenance, missing provenance, not found), and a Playwright check of the panel opening beside the list.
- [ ] 1.6 Screenshot of the converted page in the PR.
