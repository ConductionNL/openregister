
## 2026-12-20T13:17:16Z dd-5 (live measure, local NC35, dossiq:demo:seed, admin, first open of /apps/dossiq/cases, OR API requests)
- main dev release (lib dev.147): 9 requests; caseType read twice (folder pane caseType?_limit=200 + POST objects/reads with caseType+statusType _limit=500).
- #10088 bump only (dev.156): 9, same shape.
- #10098 + #10088 as pushed (c45a39c3): 10. 500-row caseType read gone, but the reads batch split into a GET statusType and the Type column's useRefLabels read caseType again by _ids (folder rows never reached the store's known rows).
- Fixed on #10098 @72979879: the prime hands its read to store.trackWholeRowRead. Result 9 requests, one caseType read (folder pane), no _ids read, type names render. Vitest 8562 green; 2 failing (statusTypeBoardColours pre-existing; validateManifestLag from node_modules at dev.156 vs branch dev.147, gone once #10088 is in).
- Merge #10088 and #10098 together (#10098 is a no-op on dev.147).
