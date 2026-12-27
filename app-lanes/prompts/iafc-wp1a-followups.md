# Lane iafc-wp1a-followups: two regressions in #16633, found by the real Jira run (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. openregister, branch from `main`; one small PR to main. WP7 has fixed both locally on `wp7/integration-or`. Bring them in properly, with tests.

1. **`ObjectWriteNode::CONFIG_KEYS` lacks `inputs`,** so a step that uses `inputs` (REQ-FESR-019) cannot be published ("config key inputs, which that node never reads"). WP7's fix: `54211ae9f12` (one word). Add a test that publishes a flow whose object-write step uses `inputs`.
2. **Regression of REQ-FESR-010's own scenario: the frozen identifier.**
   - "keep skips readOnly" made `ObjectWriteKeep::keepFields` leave a readOnly named field out of the payload. Under `replace: true` the generated identifier then counts as changed ("identifier is a generated identifier and cannot be changed. It was issued as BUDGET-79").
   - WP7's fix `98c637f40ce`: a field keep NAMES is written back at its stored value, readOnly or not. Only `keep.unmapped` keeps skipping readOnly fields (stale DERIVED values were the original problem, and those are no longer named).
   - Add tests: a named frozen identifier under replace (kept, not "changed"), and unmapped readOnly derived fields (skipped).
3. Also take over G-OR15 on the app save path from iafc-wp1a-sync-run if it is still open there; WP7 has not seen it again since the tombstones were purged.
4. **`compare: semantic` must converge on two more shapes** (found by the Jira idempotence run):
   - **Date-times at the store's precision:** the store keeps whole seconds in UTC (`2026-08-17T08:36:44+00:00`), while a mapping sent milliseconds in local time (`...10:36:44.245+02:00`). Compare at the precision the store keeps.
   - **A JSON string equals the list or object it encodes,** when the schema property is an array or object. Or refuse such a write with a clear message.
   Test both.
Verify: `tests/Unit/Service/Flow` + the ObjectWrite* tests, and the static stages on the changed files.
