
## 2026-12-15T06:54:50Z cc-8 (dispatch 49453465916, c6a9129a)
- Newman: 3 functional. 2 in buildiq-store-unconfigured: the seed set registry_url=https://example.invalid on the Newman run too -> store_unreachable; fixed in buildiq#2454. 1 "deleted, nothing orphaned" (buildiq-app-copy): the deletion path #2447 fixes (open).
- Lead "401 after 1.9 s on anonymous POST applications/wizard" closed: one-off (1381 ms once; 85 and 91 ms for the same anonymous call in two other collections).
- Budget: 560 of 950 over the 100 ms dispatch target; wizard writes 0.7-1.2 s are the app cost.
- Open PRs unmerged at 2026-12-15T06:54:50Z: #2444 #2446 #2447 #2448 #2449 (#2452 merged).

## 2026-12-15T09:20:08Z ag-8 (main push run 49474822771, 03d932ad)
- Hydra gates on main (full local run with .github hydra-gates 608d2afb): 7, 8, 14, 22/53 (ajv/schema wiring locally), 40, 46, 51, 58, 109, plus 101 and 122 in CI. #2449 covers 46 and 58. gate 51 fixed in buildiq#2455.
- gate 14 (5 unrouted methods) are all under lib/Resources/template/lib/Controller/ (the scaffold buildiq copies into generated apps), not buildiq's own controllers: a gate scope question, not an app fix. Left for a hydra-gates exclusion decision; do not add fake routes.
- gate 40 (PropertyKeyField.vue input) is a cross-file false positive: every caller (WikiPageEditor, MapPageEditor) wraps the component in a visible <label>; adding aria-label would override that label (the gate's own note). Left as is.
- gates 7 and 8: buildiq#2456 (exempt tags with reasons, explicit deny-null). Still open for a later run: gate 101 (2 schemas without demo data), gate 122, phpmd ExcessiveClassComplexity x3 (AutomationsController 50, PageLayoutLeafProvider 50, AutomationFlowBuilder 63), maintainability floor component_independence 5.50 -> 5.48.
