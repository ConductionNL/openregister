## 2026-12-14T18:40:52Z cb-8
- Read dispatch run 49328439636. keepiq#2241: psalm/phpstan/phpcs to 0, phpmd partly. Frontend Tests (unit) red = code-quality-promotion.spec.js, fixed by #2240 (merged).
- Left: phpmd RotationPolicyService ExcessiveClassComplexity 52 (split the class), UnusedFormalParameter on ParameterRangeMiddleware::afterException (framework signature; via hydra phpmd-unusedparams.xml); Security (npm), SBOM, Hydra gates 13/16/25/26/40/82 + code-metrics, PHPUnit legs (read next), Newman (shared, .github#1061), format (sweep).
