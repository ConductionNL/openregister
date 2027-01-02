## MODIFIED Requirements

### Requirement: The set's own file may set a fixed list of Nextcloud's own settings (REQ-EXS-029)

The list of settings Nextcloud itself ships gains one row:

| Part | App | Keys | Type |
|------|-----|------|------|
| userPreferences | `core` | `lang`, `locale` | text |

An entry on the list SHALL be checked, written, recorded, proved and restored as every other entry on it. Every other key of `core` SHALL still refuse the set.

#### Scenario: Everyone in the set reads the workplace in the set's language
- **GIVEN** the set's own file declares `core` `lang` `nl` and `core` `locale` `nl_NL` for everyone
- **WHEN** the set is installed and later removed
- **THEN** every account of the set, adopted ones included, SHALL hold both values after install, and the old values SHALL be put back on remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove; asserted by ExampleSetNextcloudSettingsTest::testEveryoneInTheSetReadsTheWorkplaceInTheLanguageTheSetNames}

#### Scenario: Another key of the core app is refused
- **GIVEN** the set's own file declares `core` `timezone`
- **WHEN** the set is checked
- **THEN** it SHALL be refused
- @e2e exclude {no screen: checked by the occ commands only; asserted by ExampleSetNextcloudSettingsTest::testAnotherKeyOfTheCoreAppIsRefused}
