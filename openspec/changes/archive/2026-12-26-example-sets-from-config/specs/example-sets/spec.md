# example-sets

## ADDED Requirements

### Requirement: System config names the example sets to install

OpenRegister SHALL read the system config value `openregister.example_sets`, a map from set name to options (`daily`, `password`, `hardening`, `adopt`), in a background job, and SHALL queue an install of each named set through the same service the setup wizards call. It SHALL queue a set again only when the fingerprint of its entry differs from the one recorded for its last finished run. A set that leaves the map SHALL NOT be removed. No occ command and no shell SHALL be needed.

#### Scenario: a fresh tenant installs its demo set from config

- **GIVEN** a fresh instance whose `config.php` holds `'openregister.example_sets' => ['zuiddrecht' => ['daily' => true, 'password' => 'Demo-2026!']]`
- **WHEN** cron has run the trigger job and the queued run
- **THEN** set `zuiddrecht` is installed, marked for the daily refresh, and `example_set_config_applied` records its fingerprint and outcome
- @e2e exclude {needs cron between config and result; covered by ExampleSetConfigTriggerJobTest}

#### Scenario: an unchanged line does nothing

- **GIVEN** set `zuiddrecht` installed from an entry whose fingerprint is recorded
- **WHEN** the trigger job runs again with the same entry
- **THEN** no run is queued
- @e2e exclude {background job only; covered by ExampleSetConfigTriggerJobTest}

#### Scenario: a bad entry does not stall cron

- **GIVEN** an entry naming a set that is not in the catalogue
- **WHEN** the trigger job runs
- **THEN** it logs the set name once for that fingerprint, queues nothing for it, and still handles the other entries
- @e2e exclude {background job only; covered by ExampleSetConfigTriggerJobTest}

#### Scenario: a refused set waits for a changed line

- **GIVEN** the last run of a configured set was refused
- **WHEN** the trigger job runs with the same entry
- **THEN** no run is queued until the entry changes, unless the set is not installed and the apps that ship it changed
- @e2e exclude {background job only; covered by ExampleSetConfigTriggerJobTest}

#### Scenario: a refused set is tried again when an app that ships it arrives

- **GIVEN** the first install of a configured set was refused and nothing of it was installed (for example: a dossiq object looks up an opencatalogi publication and opencatalogi is not enabled yet)
- **WHEN** the platform enables an app that ships a fragment of that set and the trigger job runs with the same entry
- **THEN** the set is queued again, once per change of the apps that ship it
- **AND** a set that is installed (a partial run) is not reinstalled; the daily refresh carries it
- @e2e exclude {background job only; covered by ExampleSetConfigTriggerTest}

### Requirement: The wizard and the config line run one code path

The config trigger and the HTTP install SHALL both call `ExampleSetAdminServiceInterface::start()` with the same run options (password, daily, hardening, adopt). A set installed from config and the same set installed from the wizard with the same options SHALL give the same accounts, groups, app config, objects and record.

#### Scenario: the wizard gives the config result

- **GIVEN** two fresh instances
- **WHEN** one gets the config line and the other's admin runs the wizard's example-set step with the same password, daily and hardening
- **THEN** both instances have the same demo accounts, groups, theme and objects
- @e2e exclude {two fresh instances; proven by the lane's manual run on Nextcloud 35.0.4 and ExampleSetRunOptionsTest}

### Requirement: A run password is given to the set's own accounts and never recorded

A run MAY carry one password. The installer SHALL give it to every new account and SHALL set it on every existing account the set's record says the set created, on install and on refresh. An adopted account and an account the set did not create SHALL keep their own password. The password SHALL be kept sealed with ICrypto while the run is queued, SHALL be dropped from the run record when the run starts, and SHALL never appear in a log, the output or the install record.

#### Scenario: a changed password reaches every demo account

- **GIVEN** set `zuiddrecht` installed with password `A`
- **WHEN** the config line changes the password to `B`
- **THEN** after the next run every account the set created logs in with `B`, and no record holds `B`
- @e2e exclude {needs cron; covered by ExampleSetRunPasswordTest}

### Requirement: An app config value may name the run password

`{{set:password}}` SHALL be filled with the run password in an `appConfig` value. With no run password the set SHALL be refused, naming the key. The record SHALL hold the old value and only a fingerprint of the new one. A later run with another password SHALL rewrite the key while it still holds what the set wrote; a key an administrator changed since SHALL stay.

#### Scenario: the login page names the demo password

- **GIVEN** thematiq's `zuiddrecht` fragment sets `login_copy` with `{{set:password}}` in its footer hint
- **WHEN** the set is installed with password `Demo-2026!`
- **THEN** the login page shows `Demo-2026!` in its footer hint
- @e2e exclude {needs cron; covered by ExampleSetAppConfigPasswordTest}

#### Scenario: the login page follows a changed demo password

- **GIVEN** the set was installed with password `Demo-2026!` and nobody changed `login_copy` since
- **WHEN** the config line names password `Demo-2027!` and the set runs again
- **THEN** the login page shows `Demo-2027!`; had an administrator changed `login_copy`, it would keep their text
- @e2e exclude {needs cron; covered by ExampleSetAppConfigPasswordTest; proven on a fresh Nextcloud 35.0.4 on 23 Dec 2026}

### Requirement: An app's installed version fills a placeholder

`{{app:<id>.version}}` SHALL fill the installed version of the enabled app `<id>`. When the app is not enabled, or reports no version, the placeholder SHALL be refused, never filled with nothing.

#### Scenario: pieter has already seen the walkthrough of the running thematiq

- **GIVEN** thematiq 1.4.0 is enabled and thematiq's `zuiddrecht` fragment sets pieter's `apps_menu_walkthrough_seen_version` to `{{app:thematiq.version}}`
- **WHEN** the set is installed
- **THEN** pieter's preference SHALL read `1.4.0`
- @e2e exclude {no screen: the value is a user preference; covered by ExampleSetAppVersionsTest and ExampleSetValuesBehaviourTest}

### Requirement: Hardening keeps only the platform administrators

Before the first install of any set, the installer SHALL record the members of group `admin` once per instance. A run with hardening SHALL remove from group `admin` every account not in that record and SHALL record whom it removed; remove SHALL put them back. Hardening SHALL be off unless the run asks for it.

#### Scenario: an extra admin is removed and comes back

- **GIVEN** `admin` holds `platform` before the first install, and `beheer` is added to `admin` later by someone else
- **WHEN** a set is installed with hardening, and later removed
- **THEN** after the install only `platform` is in `admin`; after the remove `beheer` is in `admin` again
- @e2e exclude {group membership only; covered by ExampleSetHardeningTest}

### Requirement: A set may route self-registered accounts to its own group

OpenRegister's fragment of a set MAY declare `registration` with a group, a display name, whether e-mail verification is on and whether admin approval is needed. When the registration app is enabled the installer SHALL create the group when missing and write the registration app's `registered_user_group`, `disable_email_verification` and `admin_approval_required`, recording the old values; remove SHALL restore them. With the registration app disabled the block SHALL be skipped and named in the report.

#### Scenario: visitors land in the visitor group

- **GIVEN** the registration app is enabled and set `zuiddrecht` declares registration group `demo-bezoekers`
- **WHEN** the set is installed
- **THEN** the registration app's `registered_user_group` is `demo-bezoekers` and e-mail verification is on
- @e2e exclude {app config only; covered by ExampleSetRegistrationTest}

### Requirement: A fragment may name an app seed hook

A fragment MAY name a seed hook class, a seed and options. The installer SHALL resolve the hook from the server container, call it inside the run with the set's accounts, and record what it returned; remove SHALL call the hook's revert with that record. A hook that cannot be resolved SHALL refuse the set before anything is written.

#### Scenario: launchpad's boards arrive with the set

- **GIVEN** launchpad's `zuiddrecht` fragment names its demo seed hook with seed `zuiddrecht-boards`
- **WHEN** the set is installed
- **THEN** pieter's start page shows the zuiddrecht boards, and the record holds what the hook wrote
- @e2e exclude {needs cron; covered by ExampleSetSeedHookTest and launchpad's DemoSeedHookTest}
