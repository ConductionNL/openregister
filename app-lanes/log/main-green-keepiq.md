## 2026-12-14T18:40:52Z cb-8
- Read dispatch run 49328439636. keepiq#2241: psalm/phpstan/phpcs to 0, phpmd partly. Frontend Tests (unit) red = code-quality-promotion.spec.js, fixed by #2240 (merged).
- Left: phpmd RotationPolicyService ExcessiveClassComplexity 52 (split the class), UnusedFormalParameter on ParameterRangeMiddleware::afterException (framework signature; via hydra phpmd-unusedparams.xml); Security (npm), SBOM, Hydra gates 13/16/25/26/40/82 + code-metrics, PHPUnit legs (read next), Newman (shared, .github#1061), format (sweep).

## 2026-12-14T19:14:52Z cc-5
- keepiq#2242: phpmd ExcessiveClassComplexity (52) fixed by moving input checks into ExpiryPolicyInput; phpmd lib run is clean locally (UnusedFormalParameter ruleset also clean). Left: npm security, SBOM, hydra gates, PHPUnit legs, Newman, format.

## 2026-12-15T00:25:05Z cc-5 (PR watch)
- keepiq#2242 full run 49371117042: phpmd, phpcs, phpstan, lint, eslint, build green. Still red, none from the diff: psalm (ExampleSetLoader undefined OpenRegister ExampleSetInstallInput), format (54 files), npm audit, Hydra gates, Newman (budget), PHPUnit all legs (stable32 = 280 *MapperQueriesTest, others 6-8), Playwright 40/58, two-instances federation timeouts.
