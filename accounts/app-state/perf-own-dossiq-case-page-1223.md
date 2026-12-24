# perf-own-dossiq-case-page-1223

## 2026-12-23T17:34:42Z cb-8
- Stack: /opt/nextcloud-35 sqlite + php -S :8090 (no nginx refstack; counts only), OR + dossiq from the latest dev release tarballs (gh api releases/assets download works in the sandbox), occ dossiq:demo:seed. Capture script: CDP Network.requestWillBeSent with initiator stacks; answer the access-purpose dialog once (getByTestId cn-access-purpose-submit) before measuring.
- Waterfall of case 2026-4832: ~40 API requests. Duplicates: completeness 2x + terms 2x (tabs stack vs grid conditions, ~450 ms apart), caseType/<id> 2x (dossiq-shared-nc-vue store read + an xhr Ut from main.js), emails 2x (CnTabsWidget countTabs re-run on countSourcesKey change).
- BUILT nextcloud-vue#3656 (development, non-draft): per-record-version condition memo provided by CnDetailPage (cnRecordConditionReads), joined by CnTabsWidget.refreshStackConditions. Jest 916 green over CnTabsWidget*/CnDetailPage*/visibleWhen.
- NEXT: after #3656 is in a published dev build, bump dossiq feature/performance and re-measure (expect -2). Then caseType 2x (find the main.js xhr caller), and the emails tab count 2x (dedupe countTabs reruns within one open without staling a refresh).

## 2026-12-24T00:14:15Z ag-7
- dossiq#10331 (feature/perf-case-page-condition-reads -> feature/performance, branch cut from main f0295346): nextcloud-vue 2.313.0-beta.1 -> 2.313.0-dev.16 (contains #3656) + vendored manifest schema to 2.257.0. vitest 8718 OK, lint 0 errors, check:manifest PASS, build OK. READY.
- nextcloud-vue#3658 (development): CnTabsWidget countSourcesKey watcher recounts only tabs whose source changed (the emails tab 2x). jest CnTabsWidget 153 OK, CnDetailPage+utils 4871 OK. READY.
- caseType 2x: CaseOverviewSections already shares the page's @context read (contextSections); caseAccessApi.fetchDeclaredFieldRoleRules is in the lazy access tab. The second read needs a waterfall capture with initiator stacks to name its caller; not found by reading.
- NEXT: once #3658 is in a published dev build, bump dossiq again; then re-measure case 2026-4832 on the reference stack (expect -3 of ~40) and tick the PERF-HANDOFF line or write the remainder as one new line.
