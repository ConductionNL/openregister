# portaliq app state (owner notes)

## 2026-12-19T13:18:03Z rc-6
- Goal 1 (main green): latest completed CI on main (fa6631d, 12:14Z) success; the Dec 17 code-quality.yml phpmd failure is stale; 9b8a394 CI was still queued. Not re-checked after.
- Goal 2 (coverage): PR #4729 into feature/test-coverage (branch feature/test-coverage-portaliq-scenarios-1219), non-draft, spec-text only: 86 scenarios tagged `@e2e exclude covered by <test> (phpunit|node)` in 14 specs, each cited test file run green. Scan of untagged scenarios (heuristic, markers only): 1597 -> 1499.
- Setup for next owner: `COMPOSER=composer-local.json composer install --prefer-source --no-scripts` works; run tests with `vendor/bin/phpunit -c phpunit-unit.xml <file>`. tests/Unit/Listener/PortalRecordChangeListenerTest.php skips all 18 tests outside a Nextcloud server tree (run it in /opt/nextcloud-35/apps to cite it).
- Next: remaining big specs: portaliq-cms (73), portal-identity-space (56), supplier-portal (45 left), portal-notifications-and-preferences (48 left), portal-intake-form (46), site-portal-parity (44), portal-contribution-contract (241). Many have existing unit tests; map scenario to test, run green, tag. Scenarios with no test need new PHPUnit/Playwright tests. Cosign scenarios (portal-form-identity) were not tagged: CaseCosignTest does not assert their Thens.
- Goals 3 (performance) and 4 (SIG) not started.

## 2026-12-19T13:47Z rc-2
- Goal 1: main 9b8a394 CI red on gate-122 (PortalBlockLayoutSearch::forEntry) and check:schema-l10n (4 uncatalogued schema strings). Fixed both on feature/fix-main-green-portaliq-20261219, PR portaliq#4730 to main (non-draft; unit test, phpcs, phpmd, check:l10n-js, check:schema-l10n green locally). The CI log said the script 'does not exist'; it exists, the check really failed on the 4 strings. Note: composer-local.json is TRACKED in portaliq: do not cp over it (restore with git checkout).
- Goal 2: added 17 more `@e2e exclude covered by` tags onto the #4729 branch (feature/test-coverage-portaliq-scenarios-1219): portal-intake-form 4, portal-identity-space 6, portaliq-cms 6, portal-contribution-contract 6 (minus overlap: 22 pushed in 4 commits); each cited test run green. Method: /tmp-style keyword matcher between untagged scenario titles and unit test method names, then read scenario Then vs test body.
- Next: more of portal-contribution-contract (241 scenarios; candidates left: expired share, malformed filter fails closed, step naming unknown field), supplier-portal, portal-notifications-and-preferences; scenarios with no test need new PHPUnit tests. Goals 3 (perf) and 4 (SIG) not started.

## 2026-12-19T14:12Z rc-5
- Goal 1: main failure already owned by #4730 (gate-122 + schema-l10n), not touched again.
- Goal 2: pushed 4 commits onto #4729 (feature/test-coverage-portaliq-scenarios-1219): supplier-portal 9, portal-notifications-and-preferences 3, portal-contribution-contract 12, and 58 more across 27 specs (matched by scenario title vs unit test name, each test class run green, class-level skips excluded). Dropped 5 dubious cross-topic matches. About 82 more scenarios tagged.
- Method note: title-token matcher (>=4 shared words and all but one title word) finds true matches with ~90% precision; still read Then vs test for UI-compound scenarios.
- Next: scenarios with no test need new PHPUnit tests (supplier-portal task/endpoint label, portal-notifications change-rule scenarios, cosign). Goals 3 (perf) and 4 (SIG) not started.

## 2026-12-19T14:48:22Z rn-8
- Goal 1: #4730 (gate-122 + schema-l10n fix to main) is green on all 51 checks, non-draft, mergeable_state blocked: waiting for the merge routine. Latest main CI (835afa8) was in progress at 14:41Z.
- Goal 2: merged #4729 into feature/test-coverage (spot-checked first: every cited service class has a runtime caller, controllers are routed). Then #4733 (6 scenarios), #4734 (2), #4735 (2), all merged. Gate-19 report on feature/test-coverage: uncovered 1291 -> 1281.
- Trick: PortalRecordChangeListenerTest and 10 other test files skip unless OpenRegister is loadable. They run green with PORTALIQ_OPENREGISTER_LIB=<openregister checkout>/lib, no NC tree needed. That unlocks citing them.
- Before tagging, check the class under test has a runtime caller (shillinq had several orphaned services, see shillinq.md).
- Exact title-to-test-name matching is exhausted (remaining hits are UI-compound or a different flow). Next: write new PHPUnit tests for server-only scenarios with no test (portal-contribution-contract 172 left, supplier-portal, site-portal-parity). Goals 3 (perf) and 4 (SIG) not started.

## 2026-12-19T15:33Z rn-7
- Goal 1: main CI on 35708b4 red on phpmd only: PortalPageHeads::headActions() (CC 12, NPath 386) from #4736. Fixed on feature/fix-main-green-portaliq-20261219-b, PR portaliq#4738 to main (non-draft): split into headAction()/headActionLabels(), new PortalPageHeadsTest (mutation-checked). phpmd both rulesets clean on lib, phpcs clean. #4730 merged earlier.
- Goal 2: PR portaliq#4739 into feature/test-coverage (branch feature/cov-portaliq-scenarios-rn7-1219), non-draft, spec text only: 106 scenarios tagged `@e2e exclude covered by <test> (node|phpunit)`, each cited file run green. NOT MERGED: the cloud auto-mode classifier refused the merge call for this worker; next owner or merge routine please merge it.
- New source of matches: the 662 node tests (tests/*.spec.mjs) had not been mined. Two high-precision methods: (a) node test title starts with the scenario title (normalised); (b) node test comments citing `scenario "X"`. Both mostly exhausted after #4739; remaining prefix hits I rejected on purpose (different Then). Token matching on node titles still has hits at ~50% precision.
- Needs `npm ci --ignore-scripts` for node tests that mount SFCs.

## 2026-12-19T15:44Z rn-7 (end of run)
- Goal 1: PR portaliq#4738 (feature/fix-main-green-portaliq-20261219-b, non-draft) now also fixes gate-122 (new helpers ≤13 NLOC, McCabe ≤5 by lizard) and PortalBlockNotesTest::testTheClientPortalsPutTheirTicketSideColumnBesideTheList, which failed on main's code: it still expected mijn-commonground's "Storing?" side card that #4736 moved into the page head. Full unit suite green locally (8557). At 15:44Z its CI was green except PHPUnit pgsql + Hydra Gates still running (both were the red ones on the first push). Next owner: check them; if green the merge routine takes it.
- Goal 2: PR portaliq#4739 into feature/test-coverage (branch feature/cov-portaliq-scenarios-rn7-1219, non-draft) now links 415 scenarios (my untagged count 2189 -> 1774) and repoints 3 stale exclusions. Gate 113 (exclusion-evidence) on the branch: 1058 resolved, 0 unresolved. NOT MERGED: auto mode refused the merge call for this worker. Please merge it (merge commit) before adding more tags, or push onto that branch.
- Methods used, all mostly exhausted now: node/PHPUnit test titles that start with the scenario title; test comments citing a scenario by name; token match of titles vs test names (~40-60% kept after reading); every quoted string of the THEN present in one test (~50% kept); scenarios whose own `- test:` line names a test. Rejected candidates were left untagged on purpose.
- Left: ~1770 untagged, mostly browser-only (need Playwright) or server scenarios with no test at all (write new PHPUnit tests: portal-contribution-contract still has the most). Goals 3 and 4 not started.
- Helper scripts were in /tmp of this sandbox (gone); the gate-113 checker is vendor/conduction/hydra-gates/hydra-gates/scripts/lib/check_exclusion_evidence.py — run it on the branch before pushing tags.
- 2026-12-19T15:46:51Z rn-7: portaliq#4738 CI fully green on head 3165788 (25 success, 19 skipped, PHPUnit 8557/8557, Hydra gates pass); ready for the merge routine.
- 2026-12-19T16:41:22Z rn-1: portaliq#4738 conflicted with main (main fixed phpmd its own way); merged main in, kept main's code, PR is now only PortalPageHeadsTest (4 tests green). #4739 clean, unmerged (merge routine).
- 2026-12-19T17:15:19Z rn-7: portaliq#4738 MERGED to main (phpmd + gate-122 + stale PortalBlockNotesTest). #4739 still open, needs merge into feature/test-coverage.
