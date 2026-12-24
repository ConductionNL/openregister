# Flow engine findings: integrations-as-flow-configuration (21 Dec 2026)

Gathered from the builders' reports. Each finding becomes a generic fix in the engine, never a workaround in integriq.

## From WP4 (integriq#4986)
1. **Mapping results are strings.** A mapping function cannot return a list or object as a structured value. Today it has to go through `|json_encode` plus `jsonToArray`, so the engine needs non-string expression results.
2. **Field hashes missing from the contract-match stamp.** Fixed in WP3: they are now in the stamp.
3. **Writers are skipped in a dry run.** A node that writes (for example an audit entry) is not `IFlowSideEffectFree`, so the dry run skips it. It needs a `simulate()` hook other apps can implement (passed to WP1a).
4. **Twig function names have no owner.** Mapping functions share one global namespace with no prefix, and nothing warns about a clash.

## From WP3 (integriq#4987)
5. **source-paginate reads everything before it emits.** The `page`/`pages` it reports say nothing about the source's pages. The fix is a page-at-a-time mode on OpenRegister's iterate node, plus a public "next page from cursor" seam in integriq.
6. **`FlowStepReport` has no sub-steps.** It only has `put()` and `line()`, capped at 50 lines, so the page log is an ad-hoc array the run UI cannot render.
7. **A flow has no stable identity across instances.** The uuid cannot be set on create, and a flow has no slug and no configuration membership.
8. **FlowService findAll and save are scoped to the calling user.** `occ` export and import, which run without a user, see and create nothing.
9. **Changed graphs can't be imported onto a published flow** (`FlowLifecycleRefused`). There is no "import as a new draft version".
10. **Bulk `saveObjects` semantics are not documented.** It is unclear whether an update merges or replaces.
11. **integriq contracts name their synchronisation three ways** (slug, uuid, id). Normalise this in WP7.
12. **OpenRegister silently drops undeclared properties.** This is a known trap, but it has no warning.

## From WP5 (integriq #4985, #4988, #4989)
13. **No standard dry-run flag in a node's call context.** Nodes check both `dryRun: true` and `mode: dry-run`. Passed to WP1a, which owns the dry run.
14. **OpenRegister has no API for a flow's webhook address.** integriq reads the trigger token itself and hard-codes the hook path, and an RBAC-scoped find can fail in the background. Passed to WP2, which owns the webhook trigger.
15. **integriq merges every `configuration` key into the HTTP options.** Request settings and lifecycle settings (webhook, registration) aren't separated, so the lifecycle keys have to be removed by name. Goes to WP12.
16. **The broker has no field-level write for JSON credentials.** Completing a credential means a full read and rewrite, which can race with another writer. Goes to WP12.
17. **`rewriteInjectable` refuses `KIND_GITHUB_APP`.** That is a provider-named kind in OpenRegister. Passed to WP2, which is removing provider code from the broker.

## From WP6 (integriq #4995, jira-migration #16, dossiq #10192)
18. **source-paginate never advances the incremental cursor in a flow.** Only the legacy `synchronize()` writes `cursorWatermark`. BLOCKS incremental polling. Goes to WP13.
19. **source-paginate takes no per-run or per-item template variables.** Projects and time zone can't come from settings, and GitHub needs one synchronisation per repo. Goes to WP13.
20. **source-call can't page.** Comments are read with maxResults 5000. Goes to WP13 (same page-at-a-time seam as WP8).
21. **explode `keepRecord` copies the whole parent onto every item, including the exploded list.** Goes to WP13.
22. **No join node to rejoin conditional branches,** so branches get duplicated. Goes to WP14.
23. **OpenRegister mapping engine traps.**
    - `Dot::has()` on nested array literals gives a TypeError.
    - Every value goes through `html_entity_decode`.
    - In the Twig sandbox: `is defined`/`??` fail on complex expressions, `merge` renumbers keys, there are no string/number tests, `matches` loses backslashes, and `_key` is clobbered in loops.
    Goes to WP14.
24. **A flow can't read another entity's state** (a source's webhook state). Goes to WP14 (generic entity-read node).
25. **No mapping-level `fail()`.** A refused item can't reach the contract's `lastError`. Goes to WP13 (integriq contracts) and WP14 (engine).
26. **No node collects a whole stream into one item.** Goes to WP14.
27. **content-scrub accepts scalar paths only.** The 101st comment onward is not scrubbed. Goes to WP13.
28. **anti-join has no guard for an empty right side.** Goes to WP14.
29. **Sub-flow, `ignoreWritesFrom` and webhook flow references are ids, not slugs.** Passed to WP10.

## From WP14 (openregister #16592, #16593)
30. **An OR-merge fires the next node once per branch.** Two edges into one ordinary node mean an aggregate or anti-join after it sees partial data (risk in WP6 `jira-reconcile`). Workaround in config: the join step or `join: true`. Engine fix queued as WP15.
31. **A routed node with declared `exits` sends its token down one exit only,** even when items are tagged for several exits. WP15.
32. **After an OR-merge, a leftover token fires the next steps again with 0 items.** WP15.
33. **No harness for an end-to-end stored run with parallel streams.** WP15.

## From WP1b (openregister #16587, merged)
34. **A merge joins branch items without recording which branch each came from.** Anti-join needs a side field set before the merge. WP15.
35. **The node form has no field type for lists or objects.** `json` isn't drawn, and a textarea stores a string, so `ignoreWritesFrom`, `scope`, `transition` and `changedFields` are JSON-pane only. WP16.
36. **The trigger node's closed event list is out of step with the event catalog** (`object.locked`, `unlocked` and `reverted` are refused). WP16.
37. **`ObjectNoteAddedEvent` carries only the object uuid,** so firing the trigger needs an extra lookup. WP16.
38. **`FlowExpression` is created with `new` at about 25 call sites, and JSONLogic's operator table is global.** Contributed operators need a static at boot. WP16.
39. **Logic is duplicated across nodes:** run-identity resolution and three private path readers. The helpers `FlowRunActor` and `FlowFieldPath::read` exist but aren't adopted yet. WP16.
40. **Note dedupe pages through every note,** because notes can't be looked up by their metadata. WP16.
41. **Gate 122 (per-unit size/McCabe/params) has 44 findings on the new node code.** WP16.

## From WP10 (openregister #16598 and integriq #5003, merged)
42. **Bulk save wrote NULL into a column a row left out** whenever another row in the chunk had that column. Fixed in #16598.
43. **`ignoreWritesFrom` by slug is not live.** `FlowTriggerFilter` (WP1b, now on main) compares plain strings; it must call `FlowReferences::refersTo()`. WP16.
44. **OpenRegister's own configuration import (`ConfigurationFlowTransfer`) still matches by uuid only and still publishes imported flows,** unlike the new portable import. WP16.
45. **Flows built by hand have no `configuration` membership, and the flow editor doesn't show `slug` or `configuration`.** WP16 (editor) and WP6 (packages carry membership).
46. **`webhook.flow`/`webhookFlow` in WP6's #4995 is still treated as a uuid.** It must go through integriq's `FlowReferenceResolver`. WP6 / WP17.
47. **Psalm taint analysis merges across calls,** so a helper shared by request input and export output taints the export. Keep such paths apart.
48. **`check-migration-version-bump.php` defaults to `origin/development`, which no longer exists.** Default to `origin/main`. WP16.
