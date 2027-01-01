# rapportage-bi-export (delta)

## ADDED Requirements

### Requirement: A grouped report section flags groups above a threshold from an app setting

A grouped section with `conditionalShare: true` SHALL accept a `threshold` of `{app, key, default}` and flag each group whose share is above the threshold read from that app setting. Only settings declared readable for reports SHALL be read.

#### Scenario: A group above the threshold is flagged
- **GIVEN** a section with `conditionalShare: true` and `threshold: {app: "dossiq", key: "<setting>", default: 0.2}`
- **WHEN** the template renders and a group's share is above the threshold read from that app setting
- **THEN** that group carries `aboveThreshold: true` and the others `false`, and the section names the threshold it used
@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportShareThresholdTest.php::testGroupsAboveTheSettingAreFlaggedAndTheThresholdIsNamed and testTheRenderPathFlagsTheGroupsAndNamesTheThreshold (phpunit)

#### Scenario: No setting, the default applies
- **GIVEN** the setting is not set
- **WHEN** the section renders
- **THEN** the declared default is used (also when the setting is not a number from 0 to 1)
@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportShareThresholdTest.php::testTheDeclaredDefaultAppliesWithoutASetting and testAnUnusableSettingFallsBackToTheDefault (phpunit)

#### Scenario: A template cannot read another app's secret
- **GIVEN** a threshold reference to a setting that is not declared readable for reports
- **WHEN** the template is generated (its sections are checked before anything is read)
- **THEN** it is refused with an error naming the key
@e2e exclude covered by tests/Unit/Search/Service/Reporting/ReportShareThresholdTest.php::testASettingNotListedAsReadableIsRefusedNamingTheKey and testAMalformedAllowListRefusesEveryThreshold (phpunit)
