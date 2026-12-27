# Lane iafc-compare-shapes: `compare: semantic` converges on dates and encoded JSON (22 Dec 2026, priority 0)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. openregister, branch from `main`; one small PR to main. This is item 4 of iafc-wp1a-followups, which was not in #16666.

Found by the Jira idempotence run on the local integration: two fields stayed "updated" on every run.
1. **Date-times at the store's precision:** the store keeps whole seconds in UTC (`2026-08-17T08:36:44+00:00`), while a mapping sent milliseconds in local time (`...10:36:44.245+02:00`). `ObjectWriteCompare` must compare date-time values as instants at the precision the stored value has, or the schema's format implies.
2. **A JSON string equals the list or object it encodes,** when the schema property is an array or object (the mapping sent `statusHistory` as a JSON string, while the store holds the list). Compare decoded, or refuse such a write with a clear message; pick one and spec it.

Tests for both, plus the existing ObjectWriteCompare tests. Verify: `tests/Unit/Service/Flow` and the ObjectWrite* tests, and the static stages on the changed files. When the PR is open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-compare-shapes`, say finished.
