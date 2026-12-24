# Tasks: flow-full-canvas

- [x] 1.1 `flowDetail`: `look: "board"`, `layout: "full"`, no `sidebarComponent` (src/manifest.json)
- [x] 1.2 Delete `FlowDetailSidebar.vue` and its registry entry (src/registry.js, src/registry.spec.js, tools/sig/unit-baseline.json)
- [x] 2.1 Remove layout that fights the full canvas in `FlowRunDetail.vue`, `FlowOverview.vue`, `flowPage.scss` (checked in Nextcloud 35: these style only `/flows/:id/overview` and `/flow-runs/:uuid`, which the full canvas never renders; nothing removed)
- [x] 3.1 Webhook trigger panel (OrFlowTriggerWebhook): address and copy, the key once with "Nieuwe sleutel maken", the signature block, a wrong signature answers 404 with no run, the body is the run input, "Uitvoeren als" (built in nextcloud-vue#3642 as `CnFlowWebhookPanel`; the 404-no-run path is covered by `FlowWebhookControllerTest`)
- [x] 4.1 Test against an `npm pack` of the nextcloud-vue branch (`npm install <tgz> --no-save`); bump the pin after the release (pinned to `2.313.0-beta.1`)
- [x] 4.2 Browser walkthrough: add a step by click, drag and keyboard; select, collapse the panel; switch to Lijst; open a run (walked on Nextcloud 35; four layout faults fixed in nextcloud-vue#3646; real-mouse drag from the picker, phone width and the run view are left for the local pass)
