# interfacing-fit: working notes (pool lane)

Snapshot c14c238, openregister. Target (from the estimator-fit doc, "Unit interfacing: what it is not"): the external 4.5 needs about 12.5% / 2.5% / 0.6% of unit lines above 2 / 4 / 6 parameters; the fitted PHP profile is 5.29% / 0.35% / 0.13%.

## 2026-12-17 jc-7: Vue props/emits as the component's parameters: ruled out
- Counted per `.vue` file (300 files): top-level keys of `props: {}` / `props: []` / `defineProps(...)`, optionally plus `emits`, with the whole component's code lines as one unit.
- Volume (non-blank, non-comment lines): PHP lib 440,634; JS/TS src 67,096; Vue src 75,506.
- Component lines above 2 / 4 / 6 props: 10,602 / 5,664 / 4,121 (1.82% / 0.97% / 0.71% of all code); with emits 13,363 / 8,675 / 5,595.
- Added to the current profile this gives roughly 6.3% / 1.2% / 0.8%: the >6 band overshoots the target while >2 stays at half of it, so the shape is wrong.
- Decisive: `src/modals/github/PublishToGithub.vue` has 16 props and `ConfirmDialogFrame.vue` 15; under this rule both would top the scan's widest-unit list, whose widest entry is `AggregationRunner.__construct` 14. The scan does not count component props as unit parameters.

## Destructured JS parameters `{a, b, c}` as N: ruled out
- lizard 1.24.3 over src (`.js`/`.ts`/`.vue`, specs and `__tests__` excluded): 28,456 unit lines. Parameters recounted from the signature with every destructured object or array counted per key (an upper bound: the recount over-reads a few signatures).
- Unit lines above 2 / 4 / 6: 429 / 17 / 0 as lizard counts, 843 / 46 / 2 expanded; 1,206 functions change.
- Closing the >2 gap needs roughly +34,000 unit lines above 2 parameters (12.5% minus 5.3% of the unit volume); this adds about 400. Negligible, so not the rule. Only one function in all of src passes 14 destructured keys, and it is a test spec.

## PHP closures and arrow functions as their own units: ruled out
- 1,847 closures / arrow functions in lib (regex pass, parameters counted at depth 1 of the parameter list, `use` variables not counted, body lines non-blank).
- Only 6 have more than 2 parameters (widest 4, `SearchIndexCommand.php:190`), 32 lines in all; none above 4. Splitting them out as units would also take their lines out of the enclosing method, so the >2 share can only fall. Not the rule.

## Named-argument call sites: not a counting rule for declared width
- Named arguments change how a call is written, not how many parameters the declared unit takes; the interfacing profile is over declared units. Without a documented rule that counts call-site arguments this is not tested further.

Still to test: the v17 / v18.1 band limits applied to the fitted profile (needs the published limit tables, not derived ones), and whether `match`/`??` heavy units shift interfacing at all (they are a complexity effect).
