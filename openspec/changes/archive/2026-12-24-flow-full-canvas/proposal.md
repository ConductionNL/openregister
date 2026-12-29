# Proposal: the flow page on the full canvas

## Why

Ruben approved the redesigned flow boards on 21 December 2026 (design-system PR #1587: OrFlow, OrFlowAddStep, OrFlowDragStep, OrFlowTriggerWebhook, OrFlowList, OrFlowRun, OrFlowTestRun), to use them in integriq for the Jira and GitHub syncs. @conduction/nextcloud-vue builds them as `CnFlowBoard` `layout: "full"` (nextcloud-vue#3641, change `flow-full-canvas`).

## What changes

1. Page `flowDetail` in `src/manifest.json`: `config.look: "board"` and `config.layout: "full"`; `listMode` and `testPayload` stay. `sidebarComponent: "FlowDetailSidebar"` goes: the inspector floats over the canvas.
2. `src/views/flows/FlowDetailSidebar.vue` is deleted with its registry entry; nothing else used it.

## Not yet in this change

- Layout in `FlowRunDetail.vue`, `FlowOverview.vue` and `flowPage.scss` that fights the full canvas.
- The webhook trigger panel as on OrFlowTriggerWebhook.

## Impact

Needs the nextcloud-vue release with manifest schema 2.255.0 and `layout: "full"`; the pin (`2.312.0-dev.132`) is bumped by the merge train. On an older library an unknown layout falls back to the card layout. This PR stays a draft until then.
