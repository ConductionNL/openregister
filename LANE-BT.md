> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane BT: Gemeente Baarn theme, build and land (thematiq + design-system)
Not KvK, same rules (BUILD-BRIEF.md applies, except: no case types or gaps; this is a token set). Ruben (30 Nov) wants
very good-looking Baarn designs as a thematiq token set so Gemeente Baarn can style its own Nextcloud; no docker stack.
A Fable design agent built it from baarn.nl. Your job: tests, goldens, PRs.

## Branches (pushed)
- thematiq `feat/baarn-token-set` (from development): 9bb519c70 set, 1c48ab15b + cd3431843 doc counts 69 sets.
  Files: css/tokens/baarn.css, baarn.LICENSE.md, css/tokens/dark/baarn.css (generated), css/token-overrides/baarn.css,
  token-sets.json, ShippedSetLicencesTest RESTRICTED, logo allowlist, licence/source docs, generated reference docs,
  contrast report, shell catalogue, coverage, CHANGELOG, Carlito self-hosted (scripts/build-fonts.js, REUSE.toml, css/fonts/).
- design-system `feat/baarn-design-system` (from main, main merged in): one new `baarn` entry in
  preview/screens/design-systems.json + a header rule block in screens.css + placeholder wordmark under assets/baarn/.

## Do (thematiq, base development)
1. `git clone -b feat/baarn-token-set`, composer install, `npm ci`. Merge origin/development in.
2. Re-record goldens: `THEMATIQ_GOLDEN_RECORD=1 ./vendor/bin/phpunit -c phpunit-unit.xml --filter Golden`, review the
   diff is only baarn/fonts related; then the full `./vendor/bin/phpunit -c phpunit-unit.xml` and ShellCatalogueTest.
3. Add `tests/vitest/baarnTokenSet.spec.js` like `zuiddrechtTokenSet.spec.js` (AA pairs light and dark read from files).
4. If `tests/e2e/restricted-sets.ts` enumerates restricted ids, add baarn.
5. `npm run test:unit`, `test:token-set-coverage`, `test:fonts`, `npm run lint`, then once
   `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`. Inherited reds (4 unit tests known red on development:
   InternalScopesServiceTest x2, NLDesignEMailTemplateTest golden, CssParserDeclarationsGoldenTest) are reported, not fixed,
   unless your golden re-record legitimately fixes the last one.
6. PR `--base development`, body plain Dutch-free English, "Decisions to confirm" if any; admin merge on local green.
## Do (design-system, base main)
7. Merge origin/main into feat/baarn-design-system, rebuild (`python3 scripts/screens/build.py` for affected boards if
   needed), open a PR `--base main` titled for the Baarn design system. Do NOT merge it: Ruben reviews designs.
Log each step in log/BT.md; DONE when the thematiq PR is merged and the design-system PR is open.

## Update (coordinator, 30 Nov 12:30 UTC)
Ruben: baarn.nl is square, the set must be too. Radii are now 0 (thematiq 7th commit "Baarn is square", design-system the same). Regenerate the generated docs/reports that list radius (token reference, shell catalogue, contrast/coverage) so they match, and make the vitest assert radius 0 for controls/cards (pill stays 100px).
- design-system: also 0a1ae5a42 "a design system can be square": theme.js sets data-sc-shape from the system's `shape`, screens.css squares inline radii except 50%/999/100% when shape is square; Baarn has shape "square". Keep it in the PR and mention it as a generic option.
- 30 Nov 12:30 UTC: the design-system part is DONE by the coordinator: PR #1278 merged into main (bf49b0c74). Skip steps 7; only the thematiq part remains.
