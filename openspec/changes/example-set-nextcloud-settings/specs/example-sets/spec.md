# Delta: example-sets

## ADDED Requirements

### Requirement: The set's own file may set a fixed list of Nextcloud's own settings (REQ-EXS-029)

The set's own file (OpenRegister's fragment, which carries the cast) MAY name another app in an `appConfig` or `userPreferences` entry when that app and key are on this list of settings Nextcloud itself ships:

| Part | App | Keys | Type |
|------|-----|------|------|
| appConfig | `firstrunwizard` | `wizard_enabled` | `bool` |
| userPreferences | `firstrunwizard` | `show` | text |
| userPreferences | `weather_status` | `mode`, `address`, `lat`, `lon`, `altitude` | text |

An app config entry on the list SHALL be written with the type the list gives; a declared type that differs SHALL refuse the set. Every other fragment that names another app, and every app or key off the list, SHALL refuse the set as REQ-EXS-015 and REQ-EXS-024 say. An entry on the list SHALL otherwise be checked, written, recorded, proved and restored exactly as those requirements describe for a fragment's own app: written only when it differs, the old value recorded, put back on remove unless it changed since, and a sensitive key refused.

#### Scenario: The demo turns the first-run wizard off and gets it back
- **GIVEN** the set's own file declares `{app: firstrunwizard, key: wizard_enabled, value: false}` and the instance has no such key
- **WHEN** the set is installed and later removed
- **THEN** the key SHALL hold boolean false after install, so the wizard does not open, and SHALL be gone after remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNextcloudSettingsTest::testTheFirstRunWizardIsTurnedOffAndBackOn}

#### Scenario: Another fragment cannot reach Nextcloud's settings
- **GIVEN** dossiq's fragment declares `{app: firstrunwizard, key: wizard_enabled, value: false}`
- **WHEN** the set is checked
- **THEN** it SHALL be refused: a fragment sets only its own app's config
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNextcloudSettingsTest::testAnotherFragmentIsRefused}

#### Scenario: A key off the list is refused
- **GIVEN** the set's own file declares app config `theming` `name`
- **WHEN** the set is checked
- **THEN** it SHALL be refused, naming the app and the key
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNextcloudSettingsTest::testAKeyOffTheListIsRefused}

#### Scenario: Every person gets the weather location
- **GIVEN** the set's own file declares `{app: weather_status, key: lat, value: "51.8133", everyone: true}`
- **WHEN** the set is installed
- **THEN** every account the set creates or adopts SHALL hold that `lat`, each recorded as its own preference and put back on remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNextcloudSettingsTest::testEveryoneExpandsToTheSetsAccounts}

### Requirement: A user preference may be for every account of the set (REQ-EXS-030)

A `userPreferences` entry MAY say `everyone: true` instead of naming a `user`. It SHALL then be checked and written for each account the set creates or adopts, as if the fragment declared one entry per account, each recorded under its own name. An entry that names neither a user nor `everyone` SHALL refuse the set.

#### Scenario: One entry, every account
- **GIVEN** a set that creates the accounts `a` and `b`, and an entry `{key: k, value: v, everyone: true}`
- **WHEN** the set is installed twice
- **THEN** `a` and `b` SHALL each hold `v` after the first install, and the second install SHALL write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNextcloudSettingsTest::testEveryoneExpandsToTheSetsAccounts}

## MODIFIED Requirements

### Requirement: A fragment may set its own app's config and undo exactly that (REQ-EXS-015)

A fragment MAY declare `appConfig`, each entry a `key` and a `value` (placeholders allowed) or `generate: true`. An entry SHALL only set config of the app that ships the fragment; naming another app SHALL refuse the set, except in the set's own file for an app and key on the list of REQ-EXS-029. A key the app keeps as sensitive SHALL be refused unless the set generates the value; a generated value SHALL be stored as sensitive and SHALL never be printed or recorded; the record holds only a one-way fingerprint of it, so that remove can tell the generated value from one somebody put there. Install SHALL write only a value that differs and SHALL record the old value. Remove SHALL put the old value back, or delete the key when there was none, but SHALL leave a key whose value changed after the install (a generated key whose value no longer has the recorded fingerprint included), naming it; a generated key that existed with an empty value gets that value back. Output SHALL name keys, never values.

#### Scenario: The background account is configured and the old value comes back
- **GIVEN** dossiq's `woo_publication_catalog_slug` holds `publication`
- **WHEN** the set writes `zuiddrecht` there and is then removed
- **THEN** the key SHALL hold `publication` again
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAppConfigIsWrittenForTheFragmentsOwnAppAndRestoredExactly}

#### Scenario: A sensitive key is not written from a file
- **GIVEN** a key the app keeps as sensitive
- **WHEN** a fragment gives it a value
- **THEN** the check SHALL refuse it, and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testASensitiveKeyIsRefusedUnlessTheSetGeneratesIt and ExampleSetAppConfigGeneratedTest::testASensitiveKeyIsRefusedUnlessGenerated}

### Requirement: A fragment may set its own app's preferences for the set's own accounts (REQ-EXS-024)

A fragment MAY declare `userPreferences`, each entry a `user` (`{{cast:<key>.uid}}` or `{{account:<key>.uid}}`) or `everyone: true` (REQ-EXS-030), a `key` and a scalar `value` (placeholders allowed), written with `IConfig::setUserValue`. An entry SHALL only set preferences of the app that ships the fragment; naming another app SHALL refuse the set, except in the set's own file for an app and key on the list of REQ-EXS-029. The account SHALL be one the set's cast declares, created or adopted; such an account MAY be in Nextcloud's administrators group. An account outside the cast SHALL be refused, with its own reason when it is an administrator, and a key whose name holds a secret (password, secret, token, credential, private, api key, session) or that Nextcloud keeps as sensitive SHALL be refused; each refusal is made by the check, before anything is written. Install SHALL write only a value that differs and SHALL record the old value. Remove SHALL put the old value back, or delete the key when there was none, but SHALL leave a value that changed after the install, naming it, and SHALL do so before it deletes the accounts it created.

#### Scenario: The demo staff skip the tour
- **GIVEN** dossiq's fragment gives `{{cast:esra.uid}}` the preference `pref_walkthrough_completed_version` = `1.2.0`
- **WHEN** the set is installed twice and then removed
- **THEN** Esra SHALL hold `1.2.0` after the first install, the second install SHALL write nothing, and after remove the key SHALL be gone
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetUserPreferencesTest::testTheStaffSkipTheTourAndRemoveTakesTheValuesAway}

#### Scenario: An adopted account gets its own value back
- **GIVEN** an adopted account that held `0.9.0`
- **WHEN** the set writes `1.2.0` and is then removed
- **THEN** the account SHALL hold `0.9.0` again, unless somebody changed the value after the install, which SHALL stay and be named
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetUserPreferencesTest::testAnAdoptedAccountGetsItsOwnValueBackUnlessItChangedSince}

#### Scenario: An administrator the cast declares gets the preference
- **GIVEN** a preference for a cast account that was adopted and is one of Nextcloud's administrators
- **WHEN** the set is installed
- **THEN** the preference SHALL be written, and the administrators group SHALL be unchanged
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetUserPreferencesTest::testAnAdministratorTheCastDeclaresGetsThePreference}

#### Scenario: An administrator, a foreign account and a secret are refused
- **GIVEN** a preference for an account the set does not declare, one for an administrator outside the cast, and one for a key named `api_token`
- **WHEN** the set is checked
- **THEN** each SHALL be refused with its reason, and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetUserPreferencesTest::testAnAccountTheSetDoesNotOwnAnAdministratorOutsideTheCastAndASecretAreRefusedBeforeAnyWrite}

### Requirement: An app config entry may name its type

A fragment's app config entry MAY carry `type`: `string` (the default), `int` or `bool`. An `int` entry SHALL be written as an integer and a `bool` entry as a boolean; each SHALL be compared and restored as that type, and its record entry SHALL keep the type. An `int` entry whose value is no integer or placeholder, a `bool` entry whose value is not `true`, `false`, `"true"`, `"false"`, `"1"` or `"0"`, or any other type, SHALL refuse the set.

#### Scenario: A sequence counter
- **GIVEN** an app's integer key `counter` holding 7, and an entry `{key: counter, value: "402", type: int}`
- **WHEN** the set is installed and later removed
- **THEN** the key SHALL hold the integer 402 after install and 7 after remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAnIntegerAppConfigEntryIsWrittenAsAnInteger and ExampleSetConfigStoreBehaviourTest::testWritesAnIntAsAnInt}

#### Scenario: A switch
- **GIVEN** an entry `{key: enabled, value: false, type: bool}`
- **WHEN** the set is installed
- **THEN** the key SHALL hold boolean false, and a second install SHALL write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetConfigStoreBehaviourTest::testWritesABoolAsABool}
