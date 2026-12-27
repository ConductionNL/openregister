
## 2026-12-20T13:17:16Z dd-5 (live measure, local NC35, dossiq:demo:seed, admin, first open of /apps/dossiq/cases, OR API requests)
- main dev release (lib dev.147): 9 requests; caseType read twice (folder pane caseType?_limit=200 + POST objects/reads with caseType+statusType _limit=500).
- #10088 bump only (dev.156): 9, same shape.
- #10098 + #10088 as pushed (c45a39c3): 10. 500-row caseType read gone, but the reads batch split into a GET statusType and the Type column's useRefLabels read caseType again by _ids (folder rows never reached the store's known rows).
- Fixed on #10098 @72979879: the prime hands its read to store.trackWholeRowRead. Result 9 requests, one caseType read (folder pane), no _ids read, type names render. Vitest 8562 green; 2 failing (statusTypeBoardColours pre-existing; validateManifestLag from node_modules at dev.156 vs branch dev.147, gone once #10088 is in).
- Merge #10088 and #10098 together (#10098 is a no-op on dev.147).

## 2026-12-23T09:51:36Z cc-8 (live measure, refstack NC 35 + MariaDB + Redis, OR main, dossiq feature/performance 402c67da, nc-vue 2.313.0-beta.1, demo seed, admin, warm median of 5)
- My work 661, Dashboard 906, My queue 559, Cases 798, Tasks 716, Contacts 633; floor 429 (21 Dec on dev.156: 818/1005/541/829/707/665, floor 376).
- Dashboard tail: wave-1 POST objects/reads (widgets' case rows, 853-1066 ms) then wave-2 POST objects/reads with statusType + caseType _ids from nextcloud-vue useRefLabels (1079-1292 ms).
- Tried and dropped (no measured gain): groups prefetch at boot (ncVue.peekCurrentUserGroups()); 'Dashboard' in LABEL_LIST_ROUTES (adds _limit=500 statusType/caseType reads, useRefLabels still reads _ids). The wave-2 fix belongs in nextcloud-vue useRefLabels (reuse store-known rows or _extend), a perf-nextcloud-vue item.
