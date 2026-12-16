
## 2026-12-15T06:54:50Z cc-8 (dispatch 49453465916, c6a9129a)
- Newman: 3 functional. 2 in buildiq-store-unconfigured: the seed set registry_url=https://example.invalid on the Newman run too -> store_unreachable; fixed in buildiq#2454. 1 "deleted, nothing orphaned" (buildiq-app-copy): the deletion path #2447 fixes (open).
- Lead "401 after 1.9 s on anonymous POST applications/wizard" closed: one-off (1381 ms once; 85 and 91 ms for the same anonymous call in two other collections).
- Budget: 560 of 950 over the 100 ms dispatch target; wizard writes 0.7-1.2 s are the app cost.
- Open PRs unmerged at 2026-12-15T06:54:50Z: #2444 #2446 #2447 #2448 #2449 (#2452 merged).

## 2026-12-15T09:20:08Z ag-8 (main push run 49474822771, 03d932ad)
- Hydra gates on main (full local run with .github hydra-gates 608d2afb): 7, 8, 14, 22/53 (ajv/schema wiring locally), 40, 46, 51, 58, 109, plus 101 and 122 in CI. #2449 covers 46 and 58. gate 51 fixed in buildiq#2455.
- gate 14 (5 unrouted methods) are all under lib/Resources/template/lib/Controller/ (the scaffold buildiq copies into generated apps), not buildiq's own controllers: a gate scope question, not an app fix. Left for a hydra-gates exclusion decision; do not add fake routes.
- gate 40 (PropertyKeyField.vue input) is a cross-file false positive: every caller (WikiPageEditor, MapPageEditor) wraps the component in a visible <label>; adding aria-label would override that label (the gate's own note). Left as is.
- gates 7 and 8: buildiq#2456 (exempt tags with reasons, explicit deny-null). Still open for a later run: gate 101 (2 schemas without demo data), gate 122, phpmd: AutomationsController + PageLayoutLeafProvider in buildiq#2457, AutomationFlowBuilder in buildiq#2459.
- gates 101 and 122 on main's push run are DELTA findings against an auto-detected base origin/development (stale, 116 changed files), not main's own: against base main, #2455 passes gate 101 (Application skipped by its documented reason) and #2459 passes gate 122. The maintainability-floor step is red on main and unchanged by #2457/#2459 (measured with floor_check.py against-floor); left for a lane that owns the floor.
- 2026-12-16T06:28:18Z ag-8: no completed main run since the cancelled 04:35Z pushes (02cbdd3d). Brought #2444 #2446 #2447 #2448 #2449 level with main (34 behind) and VERIFIED four; #2447 needed a stub fix (RegisterMapper::findAll signature) and now waits for another verifier. Local note: main's package-lock needs npm 11 (npm 10 'npm ci' refuses: @noble/hashes missing); use npx npm@11 ci.
