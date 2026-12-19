# versioniq app state
- 2026-12-19 rc-2: main green (code-quality success 17 Dec). Coverage: PR #1166 merged into feature/test-coverage (tests for AutoUpdateGroups, AgeVerdict, SweepOutcome, InstanceSettingsFields, NcscCorrelation/NcscRead/FeedCollection).
- Classes without a test left: ReadinessAccess, ForgeRequest, MapsGithubRepositories, AdminChangeAuditInterface, Migration Version1000-1005, RequestFieldsFrom.
- Possible bug: AutoUpdateGroups::apply places an app twice when it sits in two groups.
- Next: the rest of the classes above, then scenarios (135 uncovered, classify API-only ones as newman/phpunit).
