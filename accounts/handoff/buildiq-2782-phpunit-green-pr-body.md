The PHPUnit job on main (ce26c04) fails with 6 errors and 4 failures. This fixes each of them in the tests; no production code changes.

- `ApplicationsControllerOrganisationScopeTest`: five tests called `createMock(originalClassName: ...)`, a named parameter the installed PHPUnit does not have. They pass the class positionally now.
- `ActionStepConfigTest` and `AiStepNodesTest`: they expected `UnsupportedAutomationCombinationException`, which does not exist; the code throws `UnsupportedAutomationShapeException`. The tests name that class.
- `ActionStepConfigTest::testARecordStepThatCannotBeCompiledIsRefused`: its provider was a `@dataProvider` docblock, which PHPUnit now ignores, so the test ran with no arguments. It is a `#[DataProvider]` attribute now.
- `ExportZipGoldenTest`: the golden file had the old hashes of `SettingsService.php` and the synced `NamedParametersSniff.php` inside the generated zip. They now carry the hashes CI reported for main.
- `ControllerRegistrarDashboardTest`: a duplicate `#[UsesClass]` line is removed (it caused the two PHPUnit warnings).

Checked locally: ActionStepConfigTest, AiStepNodesTest and ApplicationsControllerOrganisationScopeTest pass. The golden test could not be confirmed here, because it produces different hashes for several files in this sandbox than in CI, so its two replaced hashes come from CI's report of main and need the CI run of this PR to confirm. The 11 risky tests of that run are not touched.

Refs ConductionNL/buildiq#2782
Worker: bb-2
Spec: none, no behaviour change

https://claude.ai/code/session_012Fi5Bb5XHA9GK9gtE39nV1
