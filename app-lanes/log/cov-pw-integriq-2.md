
## 2026-12-14T02:51:37Z cc-1 (pool) no PR: remaining integriq UI scenarios describe screens the manifest no longer mounts
Stack proof (sandbox): NC34 sqlite, OR main + integriq main, ci-seed.sh green, specs run via php -S on port 8095 (the suite refuses 8080 as the "shared instance"). Playwright here wants chromium build 1255 but the sandbox has 1243: symlink both chromium dirs to a local PLAYWRIGHT_BROWSERS_PATH, nothing else needed.
Findings on integriq main 6eb7222 (gate-19 report: 296 covered / 1480 uncovered):
- No Synchronizations, Jobs or Mappings index page exists in src/manifest.json any more (/synchronizations, /mappings redirect to the dashboard; Flows replaced them). SynchronizationEditorModal and MappingEditorModal are registered in src/registry.js but wired to no page. So sync-editor-ui (22), mapping-editor-ui (15), endpoint-job-editor-ui job half and app-shell-and-logs-ui REQ-SHELLUI-004 (run/test modal on Synchronizations and Jobs) cannot be driven from a browser. These specs need reconciling with the Flows UI (or an exclude with that reason) before tests make sense.
- flow-orchestration editor scenarios ("an untouched flow offers nothing to save", Discard, step-list editor, Move up) describe a step-list editor; the live flow page is a canvas with Save shown on a freshly loaded flow, so the first of those would fail against the app as it is. Spec vs app drift, not written as tests.
- source-management: the three UI scenarios are covered; the other 21 are API/seed behaviour (Newman, not Playwright).
Next for this lane: rule-editor-ui, consumer-management UI and idp-broker-configuration are the reachable UI specs; check the page exists in the manifest before writing.

## 2026-12-14T04:27Z cb-6 (pool) no PR: remaining reachable rule-editor-ui / consumer-management scenarios blocked
Stack proof repeated (NC34 sqlite, OR main, integriq main ff6ff5d, ci-seed green, php -S on 8095; PLAYWRIGHT_BROWSERS_PATH with 1255 symlinks to 1243 works).
- rule-editor-ui closed-vocabularies / stored-type / error-fields: the new-rule editor's Timing/Action/Type selects still open an EMPTY list on main (opened by keyboard the floating nc-select__dropdown has zero options), same app defect noted in tests/e2e/rule-editor-modal.spec.ts. Not written as tests. Auto-append / prune rows scenarios describe EditRule.vue, not mounted.
- consumer-management: the 24 uncovered are API/auth behaviour (Newman), except the subscriptions scenario whose test already exists but is marked test.fail (Product column shows an id, spec asks the name); its @e2e tag uses `consumer-s-` so gate-19 does not count it. Left as is: tagging an expected-failing test would inflate coverage.
- idp-broker-configuration: 20 uncovered are login/stub-IdP/API behaviour, no UI page in the manifest.
Next: fix the select-list defect in the app (then 3 modal scenarios become writable) or move the lane's remaining specs to Newman.

## 2026-12-14T04:51:08Z cb-1 (pool) integriq#4831 open, MERGE PLEASE queued
Three presence-only tests made real: synchronization-engine contracts-sub-page-mounts and logs-sub-page-mounts, rule-pipeline rule-detail-page-renders-for-an-existing-rule (now opens an existing rule, asserts its name). 3/3 green x2; rule detail and logs red under manifest mutants, contracts heading not manifest-driven. With integriq#4829 (source-management, 2 tests) all presence-only integriq tests of gate-19 are fixed except openconnector-frontend-vue-rewrite create-source-form (no-assertion). [skip ci]
- 2026-12-14T09:17:45Z cb-6 integriq#4837 app-shell-and-logs-ui an-unfilterable-log-page-lists-everything: green, red under queryParam mutant. Stack ~25 min with composer ignore-platform for soap; use port 8095, WORKERS=1, ~/pwb symlinks 1243->1255. [skip ci]
