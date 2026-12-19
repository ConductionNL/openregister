# larpinq owner notes

## 2026-12-19 rn-2 (12:40-13:00Z)
- Goal 1 (main green): only red is the Hydra Gates floor, waiting on .github#1116 (see main-green/larpinq.notes). Nothing in larpinq to change.
- Goal 2 (coverage): unit line coverage ~99.8%; work is gate-19 scenarios. PR larpinq#1388 (feature/cov-larpinq-pdf-export -> feature/test-coverage) marks 26 scenarios covered by phpunit: 155 -> 129 uncovered. Open and non-draft.
- Setup that works: composer-local route from accounts/WORKER.md (phpstan removed), `php -d memory_limit=2G vendor/bin/phpunit -c phpunit-unit.xml` (1572 tests OK). List uncovered scenarios: `python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py <repo>`.
- Spec drift to decide: notifications 'Character approved' recipients; larpinq-mcp-adoption 'No provider class exists' (lib/Mcp/LarpinqScannableServices.php exists); larpinq-adopt-or-abstractions still names orClient.js / resolveForObjectType which do not exist (resolver uses resolveRegisterId/resolveSchemaId).
- Next: rpg-system (17), larpinq-adopt-or-abstractions (18, mostly stale spec text), hermiq-ai-tooling (9), setting-management (6), skill-requirement-enforcement (8). Goals 3 and 4 not started (PERF-HANDOFF items for larpinq are merged; SIG: see main-green/larpinq-floor-worklist.md).

## 2026-12-19 rn-6 (13:21-13:28Z)
- PR larpinq#1389 (feature/cov-larpinq-rn6-1219 -> feature/test-coverage, non-draft): 12 scenarios linked to the PHPUnit tests that assert them (rpg-system 9: unique-holder guard, prerequisites, XP budget; skill-requirement-enforcement 3). Every cited test ran green (260 tests). Gate-19 uncovered on the base branch 147 -> 135; rn-2's #1388 (26 scenarios) is a separate open PR, so the two overlap on nothing but add up once both merge.
- Next: rpg-system rest (lock an item, revert a skill, rpg-system modes, unique condition spec text is stale: says "not enforced by backend" while UniqueHolderListener enforces it), larpinq-adopt-or-abstractions, setting-management (6), user-settings (2), portal-contribution (2), player-care-details (2), platform-baseline (2), rulebook (2), skill-requirement-enforcement UI ones (modal, server rejection need Playwright).

## 2026-12-19 rn-2 (13:41-14:1xZ)
- PR larpinq#1390 (feature/cov-larpinq-rn2b-1219 -> feature/test-coverage, non-draft): 6 scenarios linked to PHPUnit tests (rpg-system 5, rulebook 1); gate-19 uncovered on base 146 -> 140. Mutation checked on UniqueHolderVeto.
- Next: setting-management UI ones need Playwright; null-effect-in-array and effect-with-both-abilities-and-statId need a new unit test in EffectApplierGoldenTest (mixed `["id", null, "id"]`); platform-baseline, portal-contribution, player-care-details not looked at beyond reading the scenarios (licence one could be a unit test reading info.xml/publiccode.yml/LICENSE).
- rn-2 second batch: added 2 unit tests (EffectApplierGoldenTest: abilities+stat_id, null between valid ids; mutation checked) and linked them; pushed onto #1390. Gate-19 uncovered on base 146 -> 138 once #1390 merges. Left: setting-management UI (Playwright), platform-baseline licence (unit test reading info.xml/publiccode.yml/LICENSE), portal-contribution, player-care-details.
