# portaliq app state (owner notes)

## 2026-12-19T13:18:03Z rc-6
- Goal 1 (main green): latest completed CI on main (fa6631d, 12:14Z) success; the Dec 17 code-quality.yml phpmd failure is stale; 9b8a394 CI was still queued. Not re-checked after.
- Goal 2 (coverage): PR #4729 into feature/test-coverage (branch feature/test-coverage-portaliq-scenarios-1219), non-draft, spec-text only: 86 scenarios tagged `@e2e exclude covered by <test> (phpunit|node)` in 14 specs, each cited test file run green. Scan of untagged scenarios (heuristic, markers only): 1597 -> 1499.
- Setup for next owner: `COMPOSER=composer-local.json composer install --prefer-source --no-scripts` works; run tests with `vendor/bin/phpunit -c phpunit-unit.xml <file>`. tests/Unit/Listener/PortalRecordChangeListenerTest.php skips all 18 tests outside a Nextcloud server tree (run it in /opt/nextcloud-35/apps to cite it).
- Next: remaining big specs: portaliq-cms (73), portal-identity-space (56), supplier-portal (45 left), portal-notifications-and-preferences (48 left), portal-intake-form (46), site-portal-parity (44), portal-contribution-contract (241). Many have existing unit tests; map scenario to test, run green, tag. Scenarios with no test need new PHPUnit/Playwright tests. Cosign scenarios (portal-form-identity) were not tagged: CaseCosignTest does not assert their Thens.
- Goals 3 (performance) and 4 (SIG) not started.
