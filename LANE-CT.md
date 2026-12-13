> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane CT: Conduction 2026 theme, build and land (thematiq)
Not KvK; BUILD-BRIEF.md rules apply where relevant (token set, not a gap). Ruben (30 Nov) wants an extremely good-looking
Conduction theme from conduction.nl + identity.conduction.nl. A Fable design agent redesigned thematiq's `conduction-new`.
Your job: tests, goldens, PR, merge. Do NOT touch design-system (the coordinator lands that after Ruben's review).

## Branch (pushed)
thematiq `feat/conduction-2026-polish` from development 03895ba6c: a8b97e65f (set, dark, logos, layout, login copy),
f1bc82182 (Den Haag badge pairs), a13a7753a (designed dark moved into css/tokens/dark/conduction-new.css).
Key decisions: cobalt #21468B primary (hover #1B3A75), cobalt-tinted neutrals (ink #0A172F, body #152D5C, muted #4D69A4,
rules #DCE3F0, ground #EEF2F8), white 60px header over a 1px rule, coral-600 #C64E0B accent light / KNVB #F36C21 dark,
radii 6px controls 10px panels, Figtree self-hosted, designed dark mode (kit's dark block), all pairs AA.

## Do (base development)
1. Clone `-b feat/conduction-2026-polish`, composer install, `npm ci`, merge origin/development in.
2. The designed dark file must NOT be regenerated: `--force --only conduction-new` erases the design. Keep the header hash
   matching the light file so the nightly generator (no --force) skips it.
3. `tests/Unit/ActionColourTokenTest::testTheDarkVariantsAreUnchanged` (~line 436) is red by construction because it
   asserts conduction-new's dark file equals a forced regeneration. Decision (coordinator): drop `conduction-new` from that
   list with a one-line comment that its dark variant is designed, not generated; the other four sets still prove the point.
4. Remove the `conduction-new` entry from `tests/Unit/fixtures/token-set-coverage-allowlist.json` (it now ships its own logo).
5. Re-record goldens: `THEMATIQ_GOLDEN_RECORD=1 ./vendor/bin/phpunit -c phpunit-unit.xml --filter Golden`
   (css-parser-declarations, dark-palette-generate/repair, token-set-vocabulary-audit, css-injection); check the diff is
   conduction-new/fonts only. Then the full `./vendor/bin/phpunit -c phpunit-unit.xml`.
6. stylelint on the changed CSS, `npm run lint`, once `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict`. Inherited reds
   are reported, not fixed. CHANGELOG line.
7. PR `--base development` ("feat(tokens): Conduction 2026, redesigned from conduction.nl and the brand kit"), admin merge
   on local green. Note in the PR: the old `conduction` set should be retired in a separate PR (not now).
Log in log/CT.md; DONE when the PR is merged.
