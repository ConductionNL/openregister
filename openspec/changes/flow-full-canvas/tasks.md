# Tasks: flow-full-canvas

- [x] 1.1 `flowDetail`: `look: "board"`, `layout: "full"`, no `sidebarComponent` (src/manifest.json)
- [x] 1.2 Delete `FlowDetailSidebar.vue` and its registry entry (src/registry.js, src/registry.spec.js, tools/sig/unit-baseline.json)
- [ ] 2.1 Remove layout that fights the full canvas in `FlowRunDetail.vue`, `FlowOverview.vue`, `flowPage.scss`
- [ ] 3.1 Webhook trigger panel (OrFlowTriggerWebhook): address and copy, the key once with "Nieuwe sleutel maken", the signature block, a wrong signature answers 404 with no run, the body is the run input, "Uitvoeren als"
- [ ] 4.1 Test against an `npm pack` of the nextcloud-vue branch (`npm install <tgz> --no-save`); bump the pin after the release
- [ ] 4.2 Browser walkthrough: add a step by click, drag and keyboard; select, collapse the panel; switch to Lijst; open a run
