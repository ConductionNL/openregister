# Lane iafc-run-log-size: flow run logs must stay small (finding F15, priority, 21 Dec 2026)

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it. Branch from openregister `main`; PR to main.

## The problem
The flow run log stores every step's full items:
- a Jira backfill parent run was 75 MB, and each of its child runs 1.25 MB;
- a Tempo dry run makes about 3,000 child runs.

**The consequences, measured on 21 Dec:**
- the run page took about 60 s to open;
- Chrome crashed opening it;
- twice, Docker Desktop's engine went down while the run page or a Postgres query unpacked these logs during a large run. Each time that stopped the whole local environment.

## Build
1. **Per step, store counts plus a bounded sample.**
   - Counts: items in, items out, and the per-outcome counts from `_write`/`outcomes`.
   - The sample: for example the first N items and every failed item, up to a byte cap. Make N and the cap configurable, with safe defaults.
   - Nothing stores the full item lists by default.
2. **Full items only on demand,** behind an explicit per-flow or per-run debug option with its own cap. Keep that clearly off in production.
3. **Keep the shapes compatible.** The run API, the step report, `FlowRun::jsonSerialize` (incl. the WP1a `summary`) and the sub-step report (WP8) keep their shape. The run page and its components read the counts and the sample, and page through the sample.
4. **Make child runs cheap:** no copy of the parent's items in each child.
5. **Old runs stay readable.** A repair step or lazy migration may truncate existing huge logs to the new form, but must never fail on them.
6. **Tests:**
   - a run with 10,000 items per step stays under the cap;
   - failed items are always kept;
   - the counts are exact;
   - the run page renders from the sample;
   - old full logs still deserialise.

7. **Keep the reason of every failed write** (finding from the Jira dry run: 106 relation writes failed and no reason was stored). A step's report holds the counts and only a truncated sample of 5 items. Store each failed item's error message, capped but never dropped for failures.

8. **`occ maintenance:repair` dies with OOM (4 GB) in `SeedFlowRunTriggerSubject`** (found on the local :8080, 22 Dec). It pages 500 flow runs at a time WITH their full logs, and the run table was 9.2 GB. The repair steps after it (incl. `PinPerArrivalMerges`) never ran, and the crash left maintenance mode ON. Make every repair step that walks flow runs page without the log columns (select only what it needs) or with a small page. Add a test with large rows. Check the other repair steps that walk `flow_run` the same way.

9. **Priority:** item 8 now blocks the local integration. `occ maintenance:repair` OOMs in `SeedFlowRunTriggerSubject` even with only real runs: 35,410 rows, 10 of them over 10 MB and up to 72 MB, in pages of 500. It runs `json_decode` on the log in `Entity.php`. Each crash leaves maintenance mode ON. Fix item 8 first, as its own small PR. Also make the repair framework turn maintenance mode off on a fatal error if that is possible, or at least document it.

**Coordinate with the lanes that touch the run report:**
- iafc-wp8-substeps (`FlowSubStepLog`, the sub-steps in the step report);
- iafc-wp1a-sync-run (the run `summary`, `outcomes`).

Merge their branches into yours if they have landed, and say in your PR which one must merge first.
