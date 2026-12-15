
## 2026-12-15T06:54:50Z cc-8 (dispatch 49453465916, c6a9129a)
- Newman: 3 functional. 2 in buildiq-store-unconfigured: the seed set registry_url=https://example.invalid on the Newman run too -> store_unreachable; fixed in buildiq#2454. 1 "deleted, nothing orphaned" (buildiq-app-copy): the deletion path #2447 fixes (open).
- Lead "401 after 1.9 s on anonymous POST applications/wizard" closed: one-off (1381 ms once; 85 and 91 ms for the same anonymous call in two other collections).
- Budget: 560 of 950 over the 100 ms dispatch target; wizard writes 0.7-1.2 s are the app cost.
- Open PRs unmerged at 2026-12-15T06:54:50Z: #2444 #2446 #2447 #2448 #2449 (#2452 merged).
