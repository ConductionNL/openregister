> **Progress (iafc-merge-train, pool cb-8, 2026-12-21T19:59:59Z):** Part B steps 1-3 are done on feature/wp14-mapping-traps (a2072160, pushed): WP11 branch bb89c161 and main merged in, builtInFunctionNames gone, `fail` reserved through MappingTwigInstaller::functionNames(), which now also reads MappingLanguageExtension (where #16593 defines fail) instead of moving fail into MappingExtension. K21, ComponentDependencyRules, ComponentDefinition, tests/Unit/Twig and all *Mapping* unit tests green locally. Left: Part A (open the WP11 PR from feature/wp11-structured-mapping-results with the findings body; #16593 merges cleanly after it, or carries it if merged first), static stages, #16593 body update.

# Lane iafc-wp11-mapping: open WP11's openregister PR, then finish #16593 (mapping traps) on top of it, 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` on this branch, and follow it.

## Part A: WP11, structured mapping results
- openregister branch `feature/wp11-structured-mapping-results`, head `bb89c161166` (main merged). No PR yet.
- integriq PR #4993 (head 57c666daa) is open and done; it depends on this one.

**Delivered:**
- A rule whose whole value is one `{{ }}` holding a single variable path or a single function call keeps a list or object as it is.
- **Scalars stay text:** typing ints natively broke 5 integriq set tests (string-typed schema properties).
- `structured(expr)` keeps any type.
- **Function owners:** `RegisterMappingFunctionsEvent::registerFunction($fn, ?owner): bool`.
  - The built-in names are reserved as `openregister`.
  - A duplicate name is refused with a warning, which fixes a Twig `LogicException` that killed every mapping.
  - `getOwners()` and `getClashes()` expose the record.
- WP14's three reds are fixed in bb89c16.

**Remaining:**
1. Merge origin/main.
2. Identify the 5 failures in `tests/Unit/Architecture` by comparing with main, and fix the ones that are yours.
3. Run the static stages, then the mapping and Twig folders and the dependents (K21, ComputedField, AppHost, Kernel ports) to the end.
4. Open the PR to main. The body holds:
   - the integriq #4993 link;
   - the scalar decision, plus the open question for Ruben: should single-expression scalars ever become native? Today only `structured()` does that, and about 100 integriq rules depend on it.
   - new findings:
     - F14: `generateUuid()` fails in the sandbox because it returns an object. Fix it to return a string.
     - F15: the sandbox turns iterators into arrays.
     - F16: Twig 3.31 lexes `( . [` as OPERATOR.

## Part B: #16593, mapping traps (built on Part A's branch)
- Branch `feature/wp14-mapping-traps`, head `6a70ee872a7`. It fixes six mapping traps with regression tests and adds `fail(reason)`, which returns `{_rejected: {reason, mapping}}`.
- **Behaviour change:** rendered text no longer has HTML entities decoded; decoding is opt-in through the `htmlDecode` cast.

**Remaining:**
1. Merge the Part A branch (and main) in.
2. Add `fail` to the reserved names: put it in `MappingExtension::getFunctions()`, which `MappingTwigInstaller::functionNames()` reads.
3. Make sure `builtInFunctionNames` is gone. It is dead after WP11.
4. Run the static stages plus the mapping and Twig folders.
5. Update the #16593 body. It merges after Part A.

## Traps
- integriq's engine tests need `INTEGRIQ_OPENREGISTER_SRC`, and the drift test needs `INTEGRIQ_OPENREGISTER_PATH`.
- After Part A merges, `OpenRegisterStubDriftTest` drifts until the stub's `registerFunction(owner): bool` is updated.
