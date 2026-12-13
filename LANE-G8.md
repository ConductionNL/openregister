> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane G8: anchored and chained deadlines (dossiq)
Continue from the hand-off below (written by the local agent before the move to the cloud). Local paths in it map to your own clones under ~/w/; "STATE.md" means log/G8.md on this branch.

# Hand-off G8: deadlines that are not start date plus a duration (dossiq)

Brief: BUILD-BRIEF.md (this branch) (gap #8 in feasibility.md). Boards: kvk/DqZaakEenmanszaak (Hrw 20 window), kvk/DqZaakJaarrekening (BW2 394 chain).

## Branch
- Repo: ConductionNL/dossiq, base `development`.
- Branch: `feat/anchored-deadlines`, pushed, last commit `ef1c1ef152` (on top of development `45d3a59324`). No PR yet.
- Commits: `0bec9e9ad3` feat(termijn): a case type can anchor its deadline on dates on the case; `ef1c1ef152` test(termijn): named arguments in the anchored deadline tests.

## Done (on the branch)
1. OpenSpec change `openspec/changes/deadlines-anchored-on-case-dates/` (proposal, design, tasks, spec delta `specs/termijn-binding/spec.md`, REQ-TERM-ANCHOR-01 and -02).
2. `lib/Service/Term/AnchoredDeadline.php`: pure calculator. Input: the case type's `deadlineRule` and the case. Output: `deadline` (earliest term whose anchor holds a date), `opensAt`, `basis` rows `{edge: opens|term, label, anchor, anchorDate, offset, date, decides}`. Anchor = top-level case field or the `name` of an entry in `case.properties`. Offset = ISO 8601 duration with optional leading minus.
3. `lib/Listener/CaseAnchoredDeadlineListener.php`: on ObjectCreatingEvent + ObjectUpdatingEvent for a case whose (effective) case type declares `deadlineRule`, writes `deadline`, `deadlineOpensAt`, `deadlineBasis` via setModifiedData. Runs on every save, so a changed anchor moves the deadline. When no anchor holds a date it leaves `deadline` alone (calculated fallback startDate+processingDeadline stands) but still writes the basis.
4. Registered in `lib/Listener/Registrar/CaseTypeListenerRegistrar.php`, new const `ANCHORED_DEADLINE_PRIORITY = -105` (after the OR calculation 0 and inherited deadline -100, before the statutory term -110, so a bound statutory term still wins).
5. `lib/Service/CaseTypeResolver.php`: `deadlineRule` added to INHERITED_FIELDS (a child case type inherits it).
6. Schema: `lib/Settings/register.d/99-case-deadline-anchored.json`: caseType 1.54.0 gets `deadlineRule` (object); case 1.66.0 gets `deadlineOpensAt` (string, readOnly) and `deadlineBasis` (array, readOnly, visible false). Digests regenerated (`php tools/schema-version-digests.php`) in tests/schemas/schema-version-digests.json.
7. API: `TermDeclarationReader::deadlineRuleOf(caseId)` reads the materialised rule off the case; `CaseTermsService::overviewFor` (and its interface docblock) answers it as `rule: {opensAt, deadline, basis}` on `GET /api/cases/{id}/terms`.
8. UI: `src/utils/caseDeadlineRule.js` (`deadlineRuleLines`, `longDate`) and a "Hoe de termijn is berekend" section in `src/views/cases/components/CaseTermsTab.vue` (window "Van X tot Y" or "Uiterlijk X", one row per edge/term, deciding row marked with a straight primary-colour left border, empty anchor reads "Wacht op <anchor>"). l10n en/nl added, nl.js rebuilt with `npm run l10n:build`.
9. Tests (all green locally): tests/Unit/Service/Term/AnchoredDeadlineTest.php (7), tests/Unit/Listener/CaseAnchoredDeadlineListenerTest.php (6), TermDeclarationReaderTest (+1), tests/vitest/caseDeadlineRule.spec.js (5); CaseTermsControllerContractTest, CaseInheritedDeadlineListenerTest, SchemaVersionFloorTest still green. eslint clean on changed files; `node tests/l10n/check-l10n.js` OK; `npm run check:l10n-js` OK.

## Left
1. Re-run the diff check (it was stopped mid-run for this hand-off): `bash <hydra>/scripts/diff-check.sh --base origin/development .` (hydra origin/main; needs ConductionNL/.github cloned as a sibling of hydra for the gates part). First run: phpcs NEW findings were named-argument violations in the two new tests (fixed in ef1c1ef152, phpcs now 0 on those files); phpstan's 2 NEW findings (PAYLOAD_CHECK unused, $settingsService only written) are a diff-scope false positive: the trait `Listener/Support/ReadsCaseWrites` uses them, and `phpstan analyse` with the trait file included says No errors (the sibling CaseInheritedDeadlineListener shows the same two when analysed alone).
2. Once before push: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` (read `Failures:`; without a coverage driver a green suite exits 1, use --no-coverage) and `npm run lint`. Note: `phpunit tests/Unit/Settings` as one run was killed (exit 137, memory) on this box; run it alone or in CI.
3. Merge origin/development into the branch (other lanes G45, G7, G10 change dossiq; if caseType 1.54.0 / case 1.66.0 got taken, renumber in the fragment and regenerate digests), then `gh pr create --base development`, then `gh pr merge --admin` (fallback `gh api -X PUT repos/ConductionNL/dossiq/pulls/<n>/merge`). Tick tasks.md. Append a line to log/G8.md.
4. Inherited red to report in the PR, not fix: `node scripts/check-schema-l10n.js` is red on development already (194 uncovered schema strings, baseline 0); this branch adds 0 (its 6 strings are translated).
5. Follow-up PR (KvK packages), from development after the first PR merges. Generator `scripts/packages/handelsregister/` (kvklib.py, inschrijving.py, mutaties.py); `build_case_type` copies `spec['extra']` onto the case type, so put the rule in `'extra': {'deadlineRule': {...}}`. Regenerate: `cd scripts/packages/handelsregister && python3 inschrijving.py && python3 mutaties.py` (validations in write_package must stay green), then check `lib/Settings/packages/*/case-type.json` diffs.
   - P01 `kvk-inschrijving-eenmanszaak` and P02 `kvk-inschrijving-samenwerkingsverband` (inschrijving.py): anchor on the existing property `datumIngang` (planned decision: reuse it as the start of business instead of adding `startdatumOnderneming`; add a new property only if Ruben wants the board's label literally).
   - P13 `kvk-deponering-jaarrekening` (mutaties.py ~line 330): add `date_property('vaststellingsdatum', 'Datum vaststelling', 'De dag waarop de jaarrekening is vastgesteld, bij ondertekening door alle aandeelhouders-bestuurders de dag van ondertekening.', 'Jaarrekening')`; change the "Te laat markeren" guard from `{'type': 'dateReached', 'field': 'uitersteDeponeerdatum', 'after': True}` to `field: 'deadline'` (DateReachedGuard reads top-level case fields first); drop the hand-filled `uitersteDeponeerdatum` property.
   - Example set `lib/Settings/example-sets/kvk.json`, case key `kvk-kwakkel-jaarrekening` (~lines 2560-2710): replace the `veld-uitersteDeponeerdatum` lookup and the `uitersteDeponeerdatum` entry `{{date:-22}}` with a `veld-vaststellingsdatum` lookup and `vaststellingsdatum` = `{{date:-30}}` (einddatumBoekjaar is `{{date:-334}}`, so the computed deadline is -22 days = "22 dagen te laat", as the board). For the eenmanszaak case(s), make sure `datumIngang` carries the start date offset. Seeds keep offsets; verify by a unit test that runs AnchoredDeadline over the generated rule and the example values and reads the deadline back.
6. Optional: the board's straight progress bar with a today marker on the Termijn aside is not built (the Terms tab shows text rows; the countdown tile still reads `deadline`).

## Exact case-type config (for the follow-up)
P01/P02 (Hrw 20 window, e.g. start 1 Dec gives 24 Nov to 8 Dec):
```json
"deadlineRule": {
  "opensAt": {"anchor": "datumIngang", "offset": "-P7D", "label": "Een week voor de start (Hrw 20)"},
  "terms": [{"anchor": "datumIngang", "offset": "P7D", "label": "Uiterlijk een week na de start (Hrw 20)"}]
}
```
P13 (BW2 394 chain, e.g. adoption 31 Oct 2026 gives 8 Nov 2026, cap 31 Dec 2026):
```json
"deadlineRule": {
  "terms": [
    {"anchor": "vaststellingsdatum", "offset": "P8D", "label": "Deponeren binnen 8 dagen na vaststelling (BW2 394 lid 1)"},
    {"anchor": "einddatumBoekjaar", "offset": "P12M", "label": "Wettelijk uiterlijk 12 maanden na einde boekjaar (BW2 394 lid 3)"}
  ]
}
```

## Decisions
- Computed in a pre-persist listener, not an OR calculation: OR's expression language cannot read an answered case property by name or take a minimum over a list declared on the case type.
- A statutory term (TermijnDefinitie or fixed closing date) still wins; the rule replaces only the calculated fallback. KvK case types have no TermijnDefinitie, so the rule decides for them.
- Calendar days, no Algemene termijnenwet roll (Hrw 20 window is calendar days).
- `deadlineOpensAt` is a plain string (no `format: date`) so an empty value validates.
- Generic naming only; KvK specifics live in package config.

## Gotchas
- Case-type property values live in `case.properties` as `[{propertyDefinition, name, value}]`; the calculator also accepts a name=>value map and top-level fields.
- Schema version bumps are max-merged across register.d fragments; collisions with parallel lanes need a renumber plus `php tools/schema-version-digests.php`.
- After deploying on an instance: `occ openregister:rematerialise-calculations` is not needed for this listener, but existing cases only get the rule on their next save.
- phpcs in dossiq demands named arguments for every call, including PHPUnit asserts (`assertLessThan(expected:, actual:)`, not `maximum:`).

## Commands
```bash
git clone -b feat/anchored-deadlines https://github.com/ConductionNL/dossiq && cd dossiq
composer install && npm ci
vendor/bin/phpunit --no-coverage tests/Unit/Service/Term/AnchoredDeadlineTest.php tests/Unit/Listener/CaseAnchoredDeadlineListenerTest.php tests/Unit/Service/TermDeclarationReaderTest.php
npx vitest run tests/vitest/caseDeadlineRule.spec.js
node tests/l10n/check-l10n.js && npm run check:l10n-js
git merge origin/development
COMPOSER_PROCESS_TIMEOUT=0 composer check:strict && npm run lint
gh pr create -R ConductionNL/dossiq --base development --head feat/anchored-deadlines
```
