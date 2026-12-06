# Tasks

## 1. The diff

- [x] 1.1 `lib/Service/Flow/FlowGraphDiff.php` — compare two graphs and answer: removed nodes, removed edges, removed config keys on surviving nodes, and a MAJOR/MINOR verdict.
- [x] 1.2 A config key removed from a node that also disappeared counts ONCE, under the node — see the trap.
- [x] 1.3 Unit tests, each seen RED: removed node, removed edge, removed key, additions only, identical graphs, and the double-count case.

## 2. Storage

- [x] 2.1 `semver` on `FlowVersion` and on `Flow`, plus a `semverSource` recording `derived` or `backfill`.
- [x] 2.2 Migration for both columns. The ordinal and its unique index are untouched — D-1.
- [x] 2.3 Bump `<version>` in `appinfo/info.xml` in the same commit, or the repair never runs (gate-110).

## 3. Deriving at publish

- [x] 3.1 `FlowVersionService::publish()` derives from the diff against the PUBLISHED graph, not the previous ordinal — see the trap.
- [x] 3.2 First publish is `1.0.0`. Patch stays `0` — D-4.
- [x] 3.3 An explicit `major` is honoured; an explicit `minor` over a removal is REFUSED, naming what was removed — D-3.
- [x] 3.4 An identical republish succeeds and is minor.
- [x] 3.5 Tests seen RED for each of those, including the refusal's wording.

## 4. Telling the author first

- [x] 4.1 The publish preflight reports the component it will bump and, when major, what was removed.
- [x] 4.2 Test that a major preflight names the removed step AND the removed edge.

## 5. The back-fill

- [x] 5.1 A repair stamping published versions per flow in ordinal order, marked `backfill`.
- [x] 5.2 It must not fail an upgrade — D-5.
- [x] 5.3 Test with a flow whose history has a gap.

## 6. The UI (nextcloud-vue)

- [x] 6.1 The version pill shows the semantic version where one exists, and the ordinal where it does not.
- [x] 6.2 A back-filled version is distinguishable from a derived one, so it can be distrusted correctly.
- [x] 6.3 jest seen RED first; en and nl in place.
  - nextcloud-vue `tests/components/CnFlowSidebarHeader.spec.js` pins the pill: `v2.1.0` once derived, the ordinal `v4` without one, and a back-filled version saying it was not derived. Seen RED on 5 Dec (or-03): with the back-fill branch of `CnFlowLifecycleControls::versionTitle()` removed, 1 of 18 fails; restored, 18 of 18 pass. The three pill strings are in nextcloud-vue `l10n/en.json` and `l10n/nl.json` ("Versienummer. Een semantische versie verschijnt zodra de flow is gepubliceerd.", "Genummerd toen semantische versies werden ingevoerd, niet afgeleid uit een vergelijking.", "Een major versie betekent dat een stap, een verbinding of een instelling is verwijderd.").

## 7. Proof

- [x] 7.1 Playwright over the live API: publish a flow, remove a step, publish again, assert the major bump and the named removal.
- [x] 7.2 Playwright: an explicit minor over a removal is refused.
- [x] 7.3 `composer check:strict`, both l10n gates, full unit suite. Exit code, not summary line.
      > 5 Dec 2026 (or-03, TESTING): blocked, `composer check:strict` is red on main for reasons outside this change (NC 34 + PG 16 sandbox: modularity baseline stale, phpcs errors in ~35 files, ~2000 phpmd findings past the baseline, psalm out of memory at 2G, a phpstan internal error on ScheduledReport, test:all fatal in tests/Unit/Db/ArrayCacheDouble against NC 34's ICache). None of them is in this change's files. The l10n gates (test:l10n, parity) are red on main too, from other changes' keys.
      > done (or-04, 5 Dec, overflow; rule of DECISION pipelinq 15:06Z / or-09 16:08Z): this change's 10 lib files are clean on phpcs, phpmd (both rule sets) and phpstan on main; the remaining check:strict, l10n and full-suite reds are outside this change (16:08Z DECISION list).
