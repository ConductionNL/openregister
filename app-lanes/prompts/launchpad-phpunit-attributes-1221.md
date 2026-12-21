# launchpad: PHPUnit docblock metadata -> attributes, then PHPUnit 13 (coordinator, 21 Dec 2026)

Why: dependabot launchpad#4470 bumps phpunit 10 -> 13. PHPUnit 12 dropped docblock metadata, and launchpad's tests carry about 1,590 annotations (@uses, @covers, @dataProvider, ...) under beStrictAboutCoverageMetadata + failOnRisky, so a plain bump turns the suite red (cc-7, 15:33Z 21 Dec).

Work (repo ConductionNL/launchpad, base main, branch feature/phpunit-attributes):
1. While still on PHPUnit ^10 (10.5 reads attributes), convert every docblock metadata annotation in tests/ to attributes. Use Rector's PHPUnit set (`rector/rector` with `PHPUnitSetList::ANNOTATIONS_TO_ATTRIBUTES`, run from a scratch composer project so launchpad's composer.json/lock stay untouched) or an equivalent mechanical script. Remove the converted docblock tags.
2. Run `composer test:unit` and phpcs on the touched tests; the count of tests and assertions must equal main's. Format and push once; open ONE non-draft PR to main when green (draft while not). Write READY in COORDINATOR-QUEUE.md.
3. After that PR is merged: on a second branch bump phpunit to ^13 (as #4470 does), fix what 13 reports, open the PR (Refs launchpad#4470; the laptop closes #4470 after merge).
Commit identity per accounts/WORKER.md; no AI trailers; no [skip ci].
Finished when the step-3 PR is READY: say finished.
