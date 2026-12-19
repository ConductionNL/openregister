# larpinq owner notes

## 2026-12-19 rn-2 (12:40-13:00Z)
- Goal 1 (main green): only red is the Hydra Gates floor, waiting on .github#1116 (see main-green/larpinq.notes). Nothing in larpinq to change.
- Goal 2 (coverage): unit line coverage ~99.8%; work is gate-19 scenarios. PR larpinq#1388 (feature/cov-larpinq-pdf-export -> feature/test-coverage) marks 26 scenarios covered by phpunit: 155 -> 129 uncovered. Open and non-draft.
- Setup that works: composer-local route from accounts/WORKER.md (phpstan removed), `php -d memory_limit=2G vendor/bin/phpunit -c phpunit-unit.xml` (1572 tests OK). List uncovered scenarios: `python3 /opt/conduction-knowledge/hydra-gates/scripts/lib/check_e2e_coverage.py <repo>`.
- Spec drift to decide: notifications 'Character approved' recipients; larpinq-mcp-adoption 'No provider class exists' (lib/Mcp/LarpinqScannableServices.php exists); larpinq-adopt-or-abstractions still names orClient.js / resolveForObjectType which do not exist (resolver uses resolveRegisterId/resolveSchemaId).
- Next: rpg-system (17), larpinq-adopt-or-abstractions (18, mostly stale spec text), hermiq-ai-tooling (9), setting-management (6), skill-requirement-enforcement (8). Goals 3 and 4 not started (PERF-HANDOFF items for larpinq are merged; SIG: see main-green/larpinq-floor-worklist.md).
