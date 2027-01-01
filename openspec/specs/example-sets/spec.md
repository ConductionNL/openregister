# example-sets Specification

## Purpose
An example set is a named demo world, such as Zuiddrecht, that every enabled app adds its part to. One command checks the whole set, installs it, refreshes it in place and removes exactly what it wrote. It covers the people and groups in the cast, objects, tasks, files, flows, views, preferences and settings, so a demo or test instance starts from the same known data every time.

## Requirements

### Requirement: A set is gathered from every enabled app in a declared order (REQ-EXS-001)

The loader SHALL read `lib/Settings/example-sets/<set>.json` from every app that Nextcloud's app manager reports as enabled. Each file is that app's fragment. OpenRegister's file SHALL carry the `cast` and SHALL be ordered first; a `cast` in any other app's file SHALL refuse the set. The remaining fragments SHALL be ordered so that every app named in a fragment's `after` list comes before it, with ties broken by app id. An app named in `after` (or in the cast file's `apps` list) that is not enabled SHALL be skipped and named in the output. A cycle in `after` SHALL refuse the set before anything is written, naming the apps in the cycle.

#### Scenario: Fragments are ordered by `after`
- **GIVEN** enabled apps `alpha` with `after: ["beta"]` and `beta` with no `after`, both shipping a fragment of set `demo`
- **WHEN** the set is gathered
- **THEN** the order SHALL be `openregister`, `beta`, `alpha`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetOrderTest::testAfterDecidesTheOrderAndOpenRegisterComesFirst and ExampleSetCatalogueTest::testGathersEnabledAppsInOrderAndNamesTheAbsentOnes}

#### Scenario: An absent app is skipped and named
- **GIVEN** a fragment with `after: ["gamma"]` and no enabled app `gamma`
- **WHEN** the set is gathered
- **THEN** the set SHALL still load, and the output SHALL name `gamma` as skipped
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCatalogueTest::testGathersEnabledAppsInOrderAndNamesTheAbsentOnes and ExampleSetCommandsTest::testACompleteInstallExitsZeroAndShowsEachPasswordOnce}

#### Scenario: A cycle refuses the set
- **GIVEN** `alpha` with `after: ["beta"]` and `beta` with `after: ["alpha"]`
- **WHEN** the set is gathered
- **THEN** the command SHALL exit 1 with a message naming `alpha` and `beta`, and SHALL write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetOrderTest::testACycleIsRefusedNamingOnlyTheAppsOnIt and ExampleSetCatalogueGoldenTest::testGatherAndSetsMatchGolden}

#### Scenario: Only OpenRegister carries the cast
- **GIVEN** an app other than openregister whose fragment has a `cast` key
- **WHEN** the set is gathered
- **THEN** the set SHALL be refused with a message naming that app's file
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCatalogueTest::testACastOutsideOpenRegisterRefusesTheSet and ExampleSetFragmentFileBehaviourTest::testAnotherAppMayNotCarryACast}

### Requirement: Every placeholder resolves or the set is refused (REQ-EXS-002)

Declared values SHALL support `{{cast:<key>.<field>}}` (a dot path into a cast person, organisation or group), `{{date:<n>}}` and `{{datetime:<n> HH:MM}}` (n days from the install day in the set's time zone), `{{object:<key>.<field>}}` (a field of an object declared earlier in the SAME fragment) and `{{lookup:<name>}}` (the id of the one row a lookup by business key finds, in any register; a lookup that more than one row answers, which two organisations holding the same key do, SHALL be refused naming the count, never resolved to whichever row comes first). A value that is exactly one placeholder SHALL take the type of what it stands for; a placeholder inside a longer string SHALL be interpolated as text. A placeholder that cannot be resolved SHALL be an error naming the file, the object key and the placeholder; it SHALL NEVER become an empty string.

#### Scenario: A cast field fills a value
- **GIVEN** a cast person `sanne` with `bsn` `999994001`
- **WHEN** a declared value is `"{{cast:sanne.bsn}}"`
- **THEN** the written value SHALL be `"999994001"`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testFillsEveryForm}

#### Scenario: A relative date follows the install day
- **GIVEN** an install on 2026-10-13 in Europe/Amsterdam
- **WHEN** a declared value is `"{{date:-2}}"`
- **THEN** the written value SHALL be `"2026-10-11"`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testFillsEveryForm}

#### Scenario: An unknown cast key is an error that names its place
- **GIVEN** fragment file `dossiq/lib/Settings/example-sets/demo.json` with object `case-1` declaring `"{{cast:nobody.uid}}"`
- **WHEN** the set is checked
- **THEN** the refusal SHALL name that file, `case-1` and `{{cast:nobody.uid}}`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAnUnresolvedPlaceholderNamesFileKeyAndPlaceholderAndWritesNothing}

#### Scenario: An object reference does not cross fragments
- **GIVEN** fragment `alpha` with object `a1`, and fragment `beta` declaring `"{{object:a1.id}}"`
- **WHEN** the set is checked
- **THEN** the placeholder SHALL be refused; `beta` must use a lookup on a business key
- @e2e exclude set check with no screen of its own; asserted by phpunit:Service\ExampleSet\ExampleSetInstallerTest::testAnObjectReferenceToAnotherFragmentIsRefused

An object MAY be marked `"optional": true`. When a lookup of an optional object finds no row, because the app that holds the row is not installed or the row is not there, the check and the install SHALL leave that object out and name it as skipped (`Skipped (optional)`), instead of refusing the set; the rest of the set SHALL be checked and written as without it, and the install SHALL still prove itself. Every other refusal of an optional object (a lookup that more than one row answers, an unresolvable placeholder, a value its schema refuses) SHALL still refuse the set. An object not marked optional SHALL keep refusing the set when a lookup finds nothing. The same holds for an optional object whose own register and schema the instance does not have, and for a change marked `"optional": true` that names no object of its own fragment and finds no object to change: both SHALL be named as skipped instead of refusing the set; a change that more than one object answers SHALL still refuse it.

#### Scenario: An optional publication in a set whose catalogue app is absent
- **GIVEN** a set whose fragment declares a publication marked `"optional": true` with a lookup on a theme in a register of an app that is not installed
- **WHEN** the set is checked and installed
- **THEN** the publication SHALL be named as skipped, the set SHALL not be refused, and every other object of the set SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAnOptionalEntryWhoseAppIsAbsentIsSkippedAndTheSetInstalls}

#### Scenario: Optional does not cover an ambiguous lookup
- **GIVEN** the same optional publication, and two themes with its slug on the instance
- **WHEN** the set is checked
- **THEN** the set SHALL be refused naming the count, as for any lookup that more than one row answers
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAnOptionalEntryWithTwoMatchesIsStillRefused and ExampleSetInstallerTest::testALookupThatTwoRowsAnswerRefusesTheCheckAndWritesNothing}

#### Scenario: An optional object or change whose app is absent
- **GIVEN** a set whose fragment declares an object marked `"optional": true` in a register of an app that is not installed, and a change marked `"optional": true` on an object of another app that is not installed
- **WHEN** the set is checked and installed
- **THEN** both SHALL be named as skipped, the set SHALL not be refused, and every other object and change of the set SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAnOptionalObjectWhoseRegisterIsAbsentIsSkippedAndTheSetInstalls and ExampleSetInstallerTest::testAnOptionalChangeWhoseObjectIsAbsentIsSkippedAndTheSetInstalls}

### Requirement: Accounts and groups come from the cast and are never taken over (REQ-EXS-003)

The loader SHALL create a Nextcloud account for every cast person with a `uid`, with the cast's display name and e-mail, and every group the cast declares. A generated password SHALL be printed once on the console and SHALL NOT be written to a file, the install record or a log; `--password-from-env` SHALL read one password for every new account from `OC_PASS` instead. An account that exists and that the install record does not list as created by this set SHALL refuse the install before anything is written, unless the administrator names its uid with `--adopt`; an adopted account SHALL be recorded as adopted and SHALL NOT be deleted by remove. A group that already exists SHALL be used and SHALL NOT be deleted by remove; only memberships this set added are removed.

#### Scenario: A new account prints its password once
- **WHEN** an install creates the account `henk.bakker`
- **THEN** the output SHALL show its password once, and a second install SHALL show no password
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCommandsTest::testACompleteInstallExitsZeroAndShowsEachPasswordOnce}

#### Scenario: A foreign account refuses the install
- **GIVEN** an existing account `sanne.devries` that the record does not list
- **WHEN** the set is installed without `--adopt sanne.devries`
- **THEN** the command SHALL exit 1 naming the account, and SHALL write no account, group or object
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAForeignAccountRefusesTheInstallBeforeAnyWrite and ExampleSetCommandsTest::testAForeignAccountExitsOneAndAdoptLetsItThrough}

#### Scenario: An adopted account survives remove
- **GIVEN** the set was installed with `--adopt sanne.devries`
- **WHEN** the set is removed
- **THEN** the account `sanne.devries` SHALL still exist
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAnAdoptedAccountIsUsedAndSurvivesRemove}

### Requirement: Check validates every object against its real schema without writing (REQ-EXS-004)

`--check` SHALL resolve every placeholder and lookup, verify each target register and schema exists on the instance, check every cast `bsn` against the eleven test, and validate every object with OpenRegister's own object validator against its target schema, whether or not that schema has hard validation on. It SHALL write none of the set's accounts, groups, objects or changes; the only things it may write are the import of a register the set requires (REQ-EXS-009), because those schemas are what it checks against, and the OpenRegister organisations the cast declares and the instance lacks (REQ-EXS-016), because `{{organisation:...}}` placeholders resolve to them; both are recorded, and remove takes them away again. The command SHALL say so in its `--check` option text and in its closing output. It SHALL exit non-zero when anything is refused and name each refusal. An install SHALL run the same pass first and write none of the set's accounts, groups, objects or changes when it refuses. A reference to an object of the set that is not written yet SHALL be validated with a stand-in of the right shape, and a lookup SHALL also match an object declared earlier in the set. An account id the set creates (a cast member's `uid` or a service account's `uid`) SHALL pass a property of format `user` in the check although the account does not exist yet, because an install writes every account before any object; any other id that names no existing account SHALL still be refused, in an object and in a change. The validator SHALL accept those ids for the set's own validation only.

#### Scenario: A value the schema refuses fails the check
- **GIVEN** an object whose `status` is not in its schema's enum
- **WHEN** `occ openregister:example-set:install demo --check` runs
- **THEN** it SHALL exit 1 naming the object key and the schema's message, and SHALL write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAValueTheSchemaRefusesFailsTheCheckAndWritesNothing and ExampleSetCommandsTest::testCheckWritesNothingAndExitsOneOnARefusal}

#### Scenario: A clean set passes the check
- **GIVEN** a set whose objects all satisfy their schemas
- **WHEN** the check runs
- **THEN** it SHALL exit 0 and report the number of objects checked per register and schema
- **AND** that number SHALL equal the number the install reports as declared for the same register and schema; changes SHALL be counted and reported apart
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetLiveCheckTest::testTheCheckCountsObjectsAsTheInstallDeclaresThemAndChangesApart and ExampleSetCommandsTest::testCheckWritesNothingAndExitsOneOnARefusal}

#### Scenario: A change does not raise the object count
- **GIVEN** a fragment with ten `dossiq case` objects and two changes on `dossiq case`
- **WHEN** the set is checked and then installed
- **THEN** the check SHALL report `dossiq case: 10 checked` and `dossiq case: 2 change(s) checked`, and the install `dossiq case: 10 declared`
- @e2e exclude set check and install counts with no screen of its own; asserted by phpunit:Service\ExampleSet\ExampleSetInstallerTest::testAChangeDoesNotRaiseTheObjectCount

#### Scenario: An account the set creates passes a user format before it exists
- **GIVEN** a ticket whose `assignee` (format `user`) is `{{cast:daan.uid}}`, and no account `daan.verbeek` on the instance
- **WHEN** the check runs
- **THEN** it SHALL NOT refuse the ticket, and SHALL write no account
- **AND WHEN** the set is installed
- **THEN** the account SHALL be written before the ticket
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetLiveCheckTest::testAnAccountTheSetCreatesPassesAUserFormatInTheCheckAndIsWrittenBeforeTheObject}

#### Scenario: An account id the set does not declare is still refused
- **GIVEN** a ticket whose `assignee` is `nobody.here`, which is neither on the instance nor a uid of the set
- **WHEN** the check runs
- **THEN** it SHALL refuse the ticket with the schema's format message
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetLiveCheckTest::testAnAccountIdTheSetDoesNotDeclareIsStillRefused}

### Requirement: A second install writes nothing (REQ-EXS-005)

The loader SHALL keep an install record per set in OpenRegister's app config, listing the accounts it created or adopted, the groups it created, the memberships it added and the id of every object it wrote under `<app>/<key>`. A second install SHALL write nothing that the record holds and still finds on the instance, and SHALL report each as already there. An object the record holds but the instance lost SHALL be written again; only a read that says the object does not exist counts as lost, and an object whose read FAILED (a database or magic-table error, a schema that cannot be resolved) SHALL NOT be written again: the install writes nothing for it, keeps the recorded id, reports it as not written, and the next install tries the read again.

#### Scenario: A repeated install is a no-op
- **GIVEN** a complete install of set `demo`
- **WHEN** the install runs again
- **THEN** it SHALL create no account, group, membership or object, report every one as already there, and exit 0
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testASecondInstallWritesNothingAndSaysAlreadyThere}

### Requirement: An install proves what arrived (REQ-EXS-006)

After writing, the loader SHALL read every object it created in this run back from the instance and compare it with what it sent, and SHALL check that every recorded account, group and membership exists. The command SHALL exit 0 when everything declared is on the instance, 1 when nothing was written (refused set, check failure, foreign account) and 2 when something is missing or was not kept, naming each. An object whose read back failed (anything but "it does not exist") SHALL be named as missing together with the read's error.

#### Scenario: A key the schema drops is named
- **GIVEN** an object whose declared key the schema does not keep
- **WHEN** the install reads it back
- **THEN** the output SHALL name the object and the key, and the command SHALL exit 2
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAKeyTheSchemaDoesNotKeepIsNamedAsLost and ExampleSetCommandsTest::testSomethingMissingExitsTwo}

#### Scenario: A failed read back names its error
- **GIVEN** an object the install wrote whose read back fails with an error
- **WHEN** the install proves what arrived
- **THEN** the output SHALL name the object as missing with the read's error, and the command SHALL exit 2
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAnObjectThatCannotBeReadBackIsNamedWithTheReadsError}

### Requirement: Remove deletes exactly what the install made (REQ-EXS-007)

`openregister:example-set:remove <set>` SHALL delete, in reverse order of writing, every object the record holds, then the memberships it added, then the groups it created, then the accounts it created. It SHALL NOT touch an adopted account, a pre-existing group, or any object it did not write. What it cannot delete SHALL stay in the record and be named, with exit 2; an object whose read before the delete failed (anything but "it does not exist") cannot be told gone, so it stays and is named with the reason.

#### Scenario: Remove leaves foreign data alone
- **GIVEN** an object in the same schema that the set did not write
- **WHEN** the set is removed
- **THEN** that object SHALL still exist and the set's own objects SHALL be gone
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testRemoveDeletesExactlyWhatTheInstallMade}

### Requirement: An administrator can list the sets (REQ-EXS-008)

`openregister:example-set:list` SHALL list every set for which an enabled app ships a fragment, with the apps that ship one and whether the set is installed.

#### Scenario: The list names the fragments
- **GIVEN** openregister and portaliq both ship `zuiddrecht.json`
- **WHEN** the list runs
- **THEN** it SHALL show `zuiddrecht` with `openregister, portaliq` and its install state
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCommandsTest::testListShowsTheSetsAndWhetherTheyAreInstalled and ExampleSetListCommandBehaviourTest::testEachSetIsListedWithItsStateAndApps}

### Requirement: A set imports the OpenRegister registers it requires (REQ-EXS-009)

The cast file MAY name OpenRegister registers in `requires`. An entry SHALL be either a register slug (for example `"publication"`), imported from OpenRegister's real register descriptor, or `{"register": "<slug>", "mock": true}`, imported from OpenRegister's mock (sample) descriptor that declares the slug, the way `occ openregister:descriptors:list --app=openregister --import=<slug> --mock` does. An example set is sample data, so it MAY require a register OpenRegister ships only as a mock (zuiddrecht requires `brp` and `kvk` that way). An entry that names no register slug SHALL refuse the set when it is gathered. Before the check, the loader SHALL import every required register that is not on the instance from the descriptor its entry names, and SHALL record the import job that import reports it ran under (with the configuration id it ran under), never a job found by comparing the jobs the instance holds before and after, which would claim an import another process recorded meanwhile. A required register that is already on the instance SHALL be used as it is and SHALL NOT be recorded. A second run SHALL import nothing. Remove SHALL soft-delete exactly the objects of the recorded import jobs, after the set's own objects, and SHALL NOT touch an import it did not make. The register and its schemas stay on the instance, as they may hold other people's data; so that a later install does not find a register without its data, the record keeps the slug of a register whose import was removed (without jobs, and not counted as an install), and the next install imports that register's data again although the register exists. A required register that cannot be imported SHALL refuse the set.

#### Scenario: A missing register is imported once and removed again
- **GIVEN** a set that requires `brp` and an instance without it
- **WHEN** the set is installed twice and then removed
- **THEN** `brp` SHALL be imported by the first run only, reported as `imported` then `kept`, and remove SHALL delete the objects of that import
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRequirementsTest::testAMissingRequiredRegisterIsImportedBeforeTheCheckAndRemovedAfterwards}

#### Scenario: A register whose data was removed is imported again
- **GIVEN** a set that requires `brp`, installed on an instance without it and then removed
- **WHEN** the set is installed again
- **THEN** `brp` SHALL be imported again (its data was removed although the register stayed), reported as `imported`, and remove SHALL delete the objects of that second import
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRequirementsTest::testARegisterTheSetImportedIsImportedAgainAfterARemove}

#### Scenario: A register that was there stays there
- **GIVEN** a set that requires `brp` and an instance that already has it
- **WHEN** the set is installed and removed
- **THEN** nothing SHALL be imported and remove SHALL leave every import of `brp` alone
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRequirementsTest::testARegisterThatWasAlreadyThereIsNeitherImportedNorRemoved}

#### Scenario: A register shipped only as a mock is imported from the mock
- **GIVEN** a set whose `requires` holds `{"register": "brp", "mock": true}` and a fresh instance without `brp`
- **WHEN** `occ openregister:example-set:install <set> --check` runs
- **THEN** `brp` SHALL be imported from OpenRegister's mock `brp` descriptor under the `openregister.mock` configuration id, reported as `imported`, and recorded so remove deletes its objects
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetMockRegisterImportTest::testAMockRequirementIsImportedFromTheMockAndRecorded and ExampleSetMockRegisterImportTest::testEveryRegisterTheShippedZuiddrechtSetRequiresImportsOnAFreshInstance}

#### Scenario: A plain slug never falls back to a mock
- **GIVEN** a set whose `requires` holds `"brp"` and OpenRegister ships `brp` only as a mock
- **WHEN** the set is checked
- **THEN** it SHALL be refused naming `brp`, and SHALL NOT import the mock
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetMockRegisterImportTest::testARegisterShippedOnlyAsAMockIsNotImportedAsTheRealConfiguration}

#### Scenario: A register that cannot be imported refuses the set
- **GIVEN** a set that requires a register OpenRegister ships no descriptor for
- **WHEN** the set is installed
- **THEN** the command SHALL exit 1 naming the register, and SHALL write none of the set's accounts, groups or objects
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRequirementsTest::testARequiredRegisterThatCannotBeImportedRefusesTheSet}

### Requirement: A set never adds anyone to Nextcloud's administrators (REQ-EXS-010)

A cast group or fragment group whose gid is `admin` (in any letter case) SHALL refuse the set before anything is written. An administrator role in an app is given through that app's own admin group in its fragment.

#### Scenario: An admin group refuses the set
- **GIVEN** a fragment that puts a cast person in group `admin`
- **WHEN** the set is checked or installed
- **THEN** it SHALL be refused naming the group, and no account or group SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRequirementsTest::testNobodyIsAddedToNextcloudsAdministrators and ExampleSetPeoplePlanTest::testTheAdminGroupIsRefusedInAnyCase}

### Requirement: A set may change an object it did not create and undo exactly that (REQ-EXS-011)

A fragment MAY declare `changes`: each with a `key`, a `register`, a `schema`, a `where` that finds exactly one existing object by business key, and `set` (dot path to value) and/or `append` (dot path to one value added to the list there). The check SHALL refuse a change whose `where` finds no object or more than one (naming the count; two organisations may hold the same business key) or whose result its schema refuses. When the check finds no object on the instance, it SHALL look among the objects the set declares in earlier fragments of the same install, in the same register and schema, with the same matching as a lookup. One such object SHALL satisfy the change, the change SHALL be validated against that object as declared, and the install SHALL make the change on the object once the earlier fragment has written it. Install SHALL write only what differs, SHALL record the previous value of every path it set, the values it appended, and any map it created on the way to a path. A change already fully present SHALL NOT be recorded. Remove SHALL put back exactly the recorded values and leave every other part of the object as it is then. A path whose value is no longer the one the change wrote (somebody edited it after the install) SHALL be left as it is and named in the output as left in place, as for app config and user preferences.

#### Scenario: A sign-in mode added to a portal is taken off again
- **GIVEN** a portal row with sign-in modes `["password"]` that the set did not create
- **WHEN** a set appends `nextcloud` to `authentication.modes` and sets a card in `authentication.modeLabels`, somebody renames the portal, and the set is removed
- **THEN** the portal SHALL have modes `["password"]`, no `modeLabels`, and its new name
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRequirementsTest::testAChangeIsMadeOnceProvedAndRevertedExactly}

#### Scenario: A change on an object another app's fragment creates installs on a fresh instance
- **GIVEN** a fresh instance, a pipelinq fragment that creates the campaign event `EVT-2026-0012`, and a later portaliq fragment that changes the campaign event whose `reference` is `EVT-2026-0012`
- **WHEN** the set is checked and installed
- **THEN** the check SHALL NOT refuse the change, and the installed event SHALL carry what the change sets
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAChangeOnAnObjectAnEarlierFragmentCreatesPassesTheCheckAndIsMade}

#### Scenario: A change on an object nobody declares is still refused
- **GIVEN** a fresh instance and a change whose `where` matches no object on the instance and no object the set declares
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the change as before, naming the `where`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAChangeOnAnObjectNoFragmentDeclaresStillRefusesTheCheck}

### Requirement: A field a schema keeps as JSON text is sent as text (REQ-EXS-012)

An object MAY name fields in `jsonFields`. Those fields SHALL be sent to the register as JSON text and validated in that form, and the read-back proof SHALL compare the decoded text with the declared structure. A change on such an object (REQ-EXS-018) SHALL carry the object's `jsonFields`, and a change found by `where` MAY name its own `jsonFields`: the change SHALL read those fields as their structure, apply `set` and `append` to it, and validate and write them as JSON text again, the same encoding the object was created with. Its proof and its remove SHALL decode the same fields.

#### Scenario: A history list is stored as text and proved as a list
- **GIVEN** an object with `jsonFields: ["history"]` and a list in `history`
- **WHEN** the set is installed
- **THEN** the register SHALL receive the list as JSON text and the proof SHALL report nothing lost
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRequirementsTest::testAJsonFieldIsSentAsTextAndProvedAsAList}

#### Scenario: A change on a case with a JSON text history is checked as it is written
- **GIVEN** a case with `jsonFields: ["statusHistory"]`, a result for it, and a change with `object: <the case>` that sets `result`
- **WHEN** the check runs and the set is installed
- **THEN** the check SHALL NOT refuse the change for `statusHistory`, and the stored case SHALL hold its `statusHistory` as JSON text and point at the result
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetLiveCheckTest::testAChangeOnACaseWithAJsonTextHistoryPassesTheCheckAndKeepsTheHistoryAsText}

#### Scenario: An append inside JSON text is proved and taken out as a list
- **GIVEN** an existing row whose `history` is the text `[{"at":"a"}]`, and a change with `jsonFields: ["history"]` that appends `{"at":"b"}` to `history`
- **WHEN** the set is installed and then removed
- **THEN** the row SHALL hold `[{"at":"a"},{"at":"b"}]` as text, the proof SHALL report nothing lost, and after remove it SHALL hold `[{"at":"a"}]` again
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetLiveCheckTest::testAnAppendToAJsonTextFieldIsWrittenAsTextProvedAsAListAndReverted}

### Requirement: An object of a set may carry files from its fragment (REQ-EXS-013)

An object MAY list `files`, each with a `path` relative to the `lib/Settings/example-sets/` folder of the app that ships the fragment, and optionally `title`, `description`, `share` and `tags`. A path that is absolute, holds a `..` segment, a backslash or a NUL, or resolves outside that folder SHALL refuse the set. The check SHALL refuse a file that is not a readable file there. After the object is written the loader SHALL add each file with OpenRegister's FileService, share it when `share` is true, give it the system tags `tags` names (a list of non-empty names; anything else SHALL refuse the set), and record it under the object. Remove SHALL delete the recorded files before the object. The proof SHALL name a recorded file the object no longer has. `title` and `description` are kept in the fragment for the reader; FileService stores the file under its file name.

#### Scenario: A shared document arrives with its publication and leaves with it
- **GIVEN** a publication with `files: [{"path": "zuiddrecht/pub-1/01-besluit.pdf", "share": true}]`
- **WHEN** the set is installed and then removed
- **THEN** the publication SHALL have the shared file `01-besluit.pdf`, and after remove neither the file nor the publication SHALL exist
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testFilesAreAttachedSharedRecordedAndRemovedWithTheirObject}

#### Scenario: A resident's own document arrives tagged as theirs
- **GIVEN** a case with `files: [{"path": "frankendesk/Pasfoto.jpg", "tags": ["portal:from-applicant"]}]`
- **WHEN** the set is installed
- **THEN** the case SHALL have the file `Pasfoto.jpg` carrying the tag `portal:from-applicant`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFilesBehaviourTest::testADeclaredFileIsAddedWithItsTags}

#### Scenario: Tags that are not a list of names are refused
- **GIVEN** a file with `tags: "portal:from-applicant"`
- **WHEN** the set is checked
- **THEN** it SHALL be refused naming the file, and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFilesBehaviourTest::testTagsThatAreNotAListOfNamesAreRefusedAndNotWritten}

#### Scenario: A path out of the folder is refused
- **GIVEN** a file path `../openregister/secret.pdf`
- **WHEN** the set is gathered
- **THEN** it SHALL be refused naming the fragment file
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAPathOutsideTheFragmentsFolderRefusesTheSet}

### Requirement: A fragment may declare service accounts (REQ-EXS-014)

A fragment MAY declare `serviceAccounts`, each with a `key`, a `uid`, a `displayName` and `groups`. The loader SHALL create each as an enabled Nextcloud account with a long random password that is never shown, logged or recorded, and SHALL add it to its groups, creating a group that is not there. A service account SHALL follow the account rules of REQ-EXS-003: an existing account the set did not create refuses the set unless adopted. A uid that is also a cast member's SHALL refuse the set. `{{account:<key>.uid}}` SHALL fill its uid anywhere in the set.

#### Scenario: A background account is made and joins its group
- **GIVEN** a service account `background` with uid `dossiq_background` in group `dossiq-background-service`
- **WHEN** the set is installed
- **THEN** the account SHALL exist, be in that group, and no password SHALL appear in the output or the record
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAServiceAccountIsMadeWithoutAPasswordAnyoneSeesAndJoinsItsGroup}

### Requirement: A fragment may set its own app's config and undo exactly that (REQ-EXS-015)

A fragment MAY declare `appConfig`, each entry a `key` and a `value` (placeholders allowed) or `generate: true`. An entry SHALL only set config of the app that ships the fragment; naming another app SHALL refuse the set. A key the app keeps as sensitive SHALL be refused unless the set generates the value; a generated value SHALL be stored as sensitive and SHALL never be printed or recorded; the record holds only a one-way fingerprint of it, so that remove can tell the generated value from one somebody put there. Install SHALL write only a value that differs and SHALL record the old value. Remove SHALL put the old value back, or delete the key when there was none, but SHALL leave a key whose value changed after the install (a generated key whose value no longer has the recorded fingerprint included), naming it; a generated key that existed with an empty value gets that value back. Output SHALL name keys, never values.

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

### Requirement: A set finds OpenRegister organisations and creates the ones its cast needs (REQ-EXS-016)

`{{organisation:<slug or name>}}` SHALL fill the uuid of an OpenRegister organisation (the tenant entity, not an object), a slug winning over a name. The cast MAY declare `openregisterOrganisations` (key, name, slug, description). Before the check the loader SHALL create each one whose slug is not on the instance and record it; remove SHALL delete only the organisations the set created, last. Only a lookup that says the organisation does not exist SHALL read as absent (an install creates it) or as already gone (remove forgets it); any other error SHALL refuse the install (nothing is created) or leave the organisation in the record to be tried again. Remove SHALL NOT delete an organisation that has a member other than the accounts the set made or adopted (a leftover membership of an account that no longer exists does not count): it SHALL stay, stay in the record, and be named as left in place.

#### Scenario: The municipality becomes an organisation once
- **GIVEN** the cast declares organisation `zuiddrecht` and the instance has none with that slug
- **WHEN** the set is installed twice and removed
- **THEN** it SHALL be created once, fill `{{organisation:zuiddrecht}}`, and be gone after remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testTheCastsOrganisationIsCreatedOnceFoundByPlaceholderAndRemoved}

#### Scenario: An organisation somebody joined stays
- **GIVEN** an organisation the set created, to which an administrator added a real account
- **WHEN** the set is removed
- **THEN** the organisation SHALL stay and stay in the record, and the output SHALL name it as left in place
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAnOrganisationWithAMemberTheSetDidNotAddSurvivesRemoveAndIsNamed}

### Requirement: The instance's address fills a placeholder (REQ-EXS-017)

`{{instance:baseUrl}}` SHALL fill Nextcloud's `overwrite.cli.url` without a trailing slash. When the instance sets no address the placeholder SHALL be refused, never filled with nothing.

#### Scenario: A publication link points at this instance
- **GIVEN** `overwrite.cli.url` is `https://cloud.example.test/`
- **WHEN** a value is `{{instance:baseUrl}}/apps/x`
- **THEN** it SHALL be written as `https://cloud.example.test/apps/x`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testTheInstanceAddressFillsAPlaceholderAndIsNeverEmpty}

### Requirement: A change may set a link on an object written earlier in the run (REQ-EXS-018)

A change MAY name `object: <key>` of an object declared earlier in the same fragment instead of a `where`, so a later step can set a link once its target exists, such as a case's `result`. It SHALL be recorded like any change (REQ-EXS-011), and remove SHALL stay exact. A key that names no earlier object SHALL refuse the set.

#### Scenario: A case gets its result
- **GIVEN** a case and then a result for it in one fragment, and a change on the case setting `result` to `{{object:result-1.id}}`
- **WHEN** the set is installed
- **THEN** the case SHALL point at the result, and remove SHALL leave neither
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAChangeSetsALinkOnAnObjectWrittenEarlierInTheRun}

### Requirement: A moment placeholder keeps its local time once stored

`{{datetime:<n> HH:MM}}` SHALL fill the moment's UTC instant (`2026-10-12T07:12:00+00:00` for 09:12 in Amsterdam in summer time). A datetime column keeps the wall time without its offset and Nextcloud reads it back as UTC, so a moment filled in any other offset SHALL NOT be written.

#### Scenario: A claim at 09:05 reads 09:05
- **GIVEN** a fragment's task with `claimedAt` `{{datetime:-1 09:05}}` and a set whose time zone is Europe/Amsterdam
- **WHEN** the set is installed and the task's audit is read
- **THEN** the claim SHALL read 09:05 in Amsterdam, in summer and in winter time, not 10:05 or 11:05
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testAMomentKeepsItsLocalTimeThroughADatetimeColumn and ExampleSetFlowRunsTest::testAWaitingRunIsWrittenAsALiveWaitAndItsTaskFillsTheSlot}

### Requirement: A date may be pinned to a weekday (REQ-EXS-019)

`{{date:<n>@<mon..sun>}}` and `{{datetime:<n>@<mon..sun> HH:MM}}` SHALL fill the first given weekday on or after the day n days from the install day, so a council meeting stays on a Thursday.

#### Scenario: Next week's council meeting
- **GIVEN** an install on Tuesday 2026-10-13
- **WHEN** a value is `{{date:+7@thu}}`
- **THEN** it SHALL be `2026-10-22`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testFillsEveryForm}

### Requirement: Every cast member has a stable contactsUid (REQ-EXS-020)

Every cast person and organisation that declares no `contactsUid` SHALL get `example-set-<set>-<key>`, the same on every install, so an app that keeps a Contacts uid can quote `{{cast:<key>.contactsUid}}`. The loader SHALL NOT create Contacts cards.

#### Scenario: Henk's uid
- **WHEN** set `zuiddrecht` is gathered
- **THEN** `{{cast:henk.contactsUid}}` SHALL be `example-set-zuiddrecht-henk`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testEveryCastMemberHasAStableContactsUid}

### Requirement: A register or schema is named by slug and written as its id (REQ-EXS-021)

`{{register:<slug>}}` SHALL fill the numeric database id of the register with that slug, and `{{schema:<register-slug>/<schema-slug>}}` the numeric id of the schema with that slug inside that register, never one from another register. As a whole value either SHALL keep its integer type; inside a longer text it SHALL be written as digits. A slug the instance does not have SHALL refuse the set, naming the placeholder. The ids SHALL be looked up after the registers the set requires are imported (REQ-EXS-009), so a check finds them too. A fragment SHALL use these placeholders wherever the register stores an id, so the read-back proof compares an id with an id.

#### Scenario: A catalog lists its register and schema by id
- **GIVEN** register `publication` with id 31 holding schema `publication` with id 1113, and a catalog with `registers: ["{{register:publication}}"]` and `schemas: ["{{schema:publication/publication}}"]`
- **WHEN** the set is installed
- **THEN** the catalog SHALL be written with `registers: [31]` and `schemas: [1113]`, and the proof SHALL report nothing lost
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRegisterIdsTest::testARegisterAndASchemaAreWrittenAsTheirIdsAndProvedAsKept}

#### Scenario: An unknown register refuses the set
- **WHEN** a value is `{{register:nope}}` and the instance has no register `nope`
- **THEN** the check SHALL refuse the object, naming `{{register:nope}}`, and SHALL write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRegisterIdsTest::testARegisterOrSchemaTheInstanceDoesNotHaveRefusesTheSet}

#### Scenario: A register the set imports has its id in the check
- **GIVEN** a set that requires register `brp`, which is not on the instance, and a value `{{register:brp}}`
- **WHEN** the check runs
- **THEN** it SHALL import `brp` and fill its id, and refuse nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRegisterIdsTest::testARegisterTheSetImportsHasItsIdInTheCheck}

### Requirement: Remove deletes what the set wrote even in an archival schema and says why anything stays (REQ-EXS-022)

Removing an example set is an administrative act on data the set itself wrote, not a user-driven delete. The remover SHALL delete an object listed in the set's install record through OpenRegister's system delete path, the one the retention sweep uses, so a schema that declares `x-openregister-archival` does not refuse it. It SHALL use that path only for objects in the install record. As on the retention sweep, an object under an active legal hold SHALL NOT be deleted. A file the set attached SHALL be found by its id in OpenRegister's own account and deleted as that file, so remove works from `occ` without a session. Every object and file that stays SHALL be named in the output with the reason OpenRegister gave, and SHALL stay in the record so a later remove tries again. An object whose file stays SHALL stay too.

#### Scenario: An archival case the set wrote is removed
- **GIVEN** a set that wrote a dossiq `case`, whose schema declares `x-openregister-archival`
- **WHEN** the set is removed
- **THEN** the case SHALL be deleted, and a user's delete of a case SHALL still be refused with `SCHEMA_ARCHIVAL_IMMUTABLE`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetStoreTest::testARecordedRowIsDeletedThroughTheSystemPath}

#### Scenario: A held object stays and says so
- **GIVEN** an object of the set under an active legal hold
- **WHEN** the set is removed
- **THEN** the object SHALL stay, the output SHALL name it with `it is under an active legal hold`, and it SHALL stay in the record
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRemoveLiveTest::testAnObjectUnderALegalHoldStaysWithItsReason and ExampleSetStoreBehaviourTest::testAHeldRowStaysAndAnotherIsDeletedThroughTheRetentionPath}

#### Scenario: Attached files are removed from occ
- **GIVEN** a publication of the set with an attached file
- **WHEN** `occ openregister:example-set:remove` runs
- **THEN** the file and then the publication SHALL be deleted
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRemoveLiveTest::testAFileTheSetAttachedIsDeletedByItsNodeAndItsObjectGoesWithIt}

#### Scenario: A file that stays is named with its reason
- **GIVEN** an attached file that OpenRegister refuses to delete
- **WHEN** the set is removed
- **THEN** the output SHALL name the file, its object and the reason, the object SHALL stay because of it, and both SHALL stay in the record for the next remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRemoveLiveTest::testAFileThatStaysIsNamedWithItsReasonAndKeepsItsObjectForTheNextRun}

### Requirement: A kept object follows the objects it references (REQ-EXS-023)

When an install keeps an object an earlier run wrote, it SHALL resolve again every top-level field whose declared value holds an `{{object:}}` or `{{lookup:}}` placeholder and SHALL write only a field whose stored value differs AND is still the value the install wrote there (the record keeps what each object was created with in its reference fields, and a refresh keeps its newest value), so a reinstall after a partial remove does not leave a kept object pointing at an object that was deleted and written again. A field that holds any other value, or that the record holds no written value for, is somebody's edit: it SHALL be left as it is and named in the output (`Left as it is`), and it SHALL NOT make the install fail. The write SHALL be recorded as the change `<app>/<key>#references` with the value it replaced (the first replaced value is kept over later refreshes), the install SHALL prove it like any change (REQ-EXS-011), and remove SHALL stay exact. A kept object whose references already hold their values SHALL not be written.

#### Scenario: A kept publication follows its theme
- **GIVEN** a set whose publication references a theme by `{{object:theme-1.id}}` and another by a lookup, and a remove that deleted the theme but could not delete the publications
- **WHEN** the set is installed again
- **THEN** the theme SHALL be written with a new id, the publications SHALL be kept and point at the new theme, and the refresh SHALL be recorded with the old id
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetReferencesTest::testAKeptPublicationPointsAtTheThemeWrittenAgainAfterAPartialRemove}

#### Scenario: A user's edit of a reference is left
- **GIVEN** a kept publication whose theme reference a user pointed at an unrelated id after the install
- **WHEN** the set is installed again
- **THEN** the reference SHALL keep the user's value, no `#references` change SHALL be recorded, and the output SHALL name the field as left as it is
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetReferencesTest::testAUsersEditOfAKeptObjectsReferenceIsLeftAndNamed}

#### Scenario: A refreshed set installs again without writes
- **GIVEN** a set whose references were refreshed
- **WHEN** it is installed again and then removed
- **THEN** the second install SHALL write nothing, and remove SHALL leave none of the set's objects and no record
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetReferencesTest::testARefreshedSetInstallsAgainWithoutWritesAndRemovesWhole}

### Requirement: A fragment may set its own app's preferences for the set's own accounts (REQ-EXS-024)

A fragment MAY declare `userPreferences`, each entry a `user` (`{{cast:<key>.uid}}` or `{{account:<key>.uid}}`), a `key` and a scalar `value` (placeholders allowed), written with `IConfig::setUserValue`. An entry SHALL only set preferences of the app that ships the fragment; naming another app SHALL refuse the set. The account SHALL be one the set's cast declares, created or adopted; such an account MAY be in Nextcloud's administrators group. An account outside the cast SHALL be refused, with its own reason when it is an administrator, and a key whose name holds a secret (password, secret, token, credential, private, api key, session) or that Nextcloud keeps as sensitive SHALL be refused; each refusal is made by the check, before anything is written. Install SHALL write only a value that differs and SHALL record the old value. Remove SHALL put the old value back, or delete the key when there was none, but SHALL leave a value that changed after the install, naming it, and SHALL do so before it deletes the accounts it created.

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

### Requirement: A fragment may put tasks on its objects

A fragment MAY declare `tasks`, each entry a `key` unique in the fragment and `data` with the task's fields: `title`,
`description`, `objectUuid` (usually `{{object:<key>.id}}`), `state` (any state the task engine maps), `assignee`,
`candidateGroups`, `priority`, `dueAt`, `kind`, the template it follows (`templateId`, `templateVersion`,
`templateSnapshot`), its `metadata`, and for a finished task `completedAt`, `completedBy` and what it produced
(`responses`, `evidence`, `outcome`), placeholders allowed. The check SHALL refuse, before anything is written, a field outside that list, a task without a title or an
object, an `assignee` or `completedBy` that is not an account the set creates or adopts, a state the engine does not
map, and a date that is not one. Install SHALL write each task once through the task service's trusted path, keyed
`example-set:<app>/<key>` with the fragment's app as its app id, SHALL record its uuid, and SHALL report a recorded task
that is no longer there as missing.

#### Scenario: A case gets its open and its finished tasks
- **GIVEN** dossiq's fragment declares an open task assigned to `{{cast:thomas.uid}}` on `{{object:woo-lindelaan.id}}`
  and a completed one with `completedAt`
- **WHEN** the set is installed twice
- **THEN** both tasks SHALL be in the engine on that case once, the completed one with its completion moment, and the
  second install SHALL write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testOpenAndFinishedTasksAreWrittenOnceOnTheirObjectAndRemovedFirst}

#### Scenario: A task for a stranger is refused
- **GIVEN** a task assigned to an account the set does not declare
- **WHEN** the set is checked
- **THEN** the check SHALL refuse it, naming the account, and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testACheckRefusesAFaultyTaskAndWritesNothing}

#### Scenario: A finished task carries its answers
- **GIVEN** a fragment task with `kind`, `templateId`, `templateVersion`, `templateSnapshot`, `responses`, `evidence`,
  `outcome` and `metadata`, and a `completedAt`
- **WHEN** the set is checked and installed
- **THEN** the check SHALL accept those fields and the task SHALL be written with them through the trusted path
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksBehaviourTest::testAFinishedTaskMayCarryItsAnswers}

### Requirement: Remove deletes the tasks a set wrote

Remove SHALL delete the tasks the record holds, newest first and before the objects they are on, and SHALL count them.
A task already gone SHALL count as removed.

#### Scenario: Remove leaves no task behind
- **GIVEN** an installed set with two tasks
- **WHEN** the set is removed
- **THEN** both tasks SHALL be deleted from the engine and the record SHALL hold none
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testOpenAndFinishedTasksAreWrittenOnceOnTheirObjectAndRemovedFirst and ExampleSetTasksBehaviourTest::testRevertOfMissingTaskIsRemoved}

### Requirement: A fragment may declare saved views for the set's own accounts

A fragment MAY declare `views`, each entry a `key` unique in the fragment and `data` with `name`, `description`,
`owner`, `isPublic`, `query`, `presentation` and `alert`, placeholders allowed. The check SHALL refuse, before anything
is written, a field outside that list, a view without a name, an owner that is not an account the set creates or adopts,
and a `query`, `presentation` or `alert` that is not an object. Install SHALL write each view once through the view
service, which validates its presentation and alert, SHALL record its uuid, and SHALL report a recorded view that is no
longer there as missing. An OpenRegister that cannot write views SHALL refuse a fragment that declares them. Where the
set may act as an account (occ or the daily refresh), it SHALL write, refresh and remove each view as its owner, so the
view sits in the owner's active organisation as a view the owner saved would, not in the installing context's; a
refresh SHALL write a view an earlier install left in another organisation again in the owner's, under the same uuid.

#### Scenario: A seeded view is in its owner's organisation
- **GIVEN** the Zuiddrecht set declares Pieter's view "Termijn deze week" and his active organisation is Gemeente
  Zuiddrecht
- **WHEN** the set is installed from occ, or refreshed after an install that stamped the view with the default
  organisation
- **THEN** the view SHALL belong to Gemeente Zuiddrecht under its uuid, and Pieter's views list SHALL hold it
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetViewsTest::testAViewIsWrittenInItsOwnersOrganisation and ExampleSetViewsTest::testARefreshMovesAViewOfTheInstallingContextToItsOwnersOrganisation}

#### Scenario: A saved search with a count alert
- **GIVEN** dossiq's fragment declares a public view owned by `{{cast:thomas.uid}}` with query `search: "Lindelaan"` and
  `alert: {operator: "gte", threshold: 12}`
- **WHEN** the set is installed twice
- **THEN** the view SHALL exist once with that owner, query and alert, and the second install SHALL write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetViewsTest::testASavedSearchIsWrittenOnceWithItsAlertAndRemoved}

### Requirement: Remove deletes the views a set wrote

Remove SHALL delete the views the record holds, with the tasks and before the objects, newest first, and SHALL count
them. A view already gone SHALL count as removed.

#### Scenario: Remove leaves no view behind
- **GIVEN** an installed set with a saved view
- **WHEN** the set is removed
- **THEN** the view SHALL be gone and the record SHALL hold none
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetViewsTest::testASavedSearchIsWrittenOnceWithItsAlertAndRemoved and ExampleSetViewsTest::testARemoveDeletesAViewLeftInTheInstallingContext}

### Requirement: The cast carries the jeugdteam regisseur

The Zuiddrecht cast SHALL carry Fatma Kaya (`fatma.kaya`, regisseur jeugdteam, groups medewerkers and Sociaal domein),
the handler of dossiq's jeugdwet example case.

#### Scenario: The shipped set carries the jeugdteam regisseur
- **GIVEN** the shipped Zuiddrecht set
- **THEN** its cast holds Fatma Kaya in Sociaal domein
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCatalogueTest::testTheShippedZuiddrechtSetIsWhole}

### Requirement: The cast carries the handler the dossiq boards draw

The Zuiddrecht cast SHALL carry Pieter Jansen (account `pieter`, an employee in the department Vergunningen, member of
the group medewerkers), the handler dossiq's boards draw as the reader, so a fragment can give him a saved view of his own.

#### Scenario: The shipped set carries the dossiq handler
- **GIVEN** the shipped Zuiddrecht set
- **THEN** its cast holds Pieter Jansen, an employee in the department Vergunningen with the account id `pieter` and a
  member of the group medewerkers
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ZuiddrechtStaffFunctionsTest::testTheCastCarriesTheDossiqHandlerPieterJansen}

### Requirement: A fragment may give a resident a portal task

A fragment's task MAY declare `performerType` with the value `external`, with an `assignee` of the form `party:<reference>`, placeholders allowed. Such a task MAY declare `uploadRules` with the keys `required`, `maxFiles`, `maxSizeBytes` and `acceptedTypes`.

The check SHALL refuse:
- an external task whose assignee is not a `party:` reference;
- a `completedBy` on an external task;
- `uploadRules` on a task that is not external;
- an `uploadRules` key outside that list.

An external assignee SHALL NOT be checked against the set's accounts. Install SHALL write `uploadRules` as the task's `metadata.upload` and SHALL write the task as the fragment's app.

#### Scenario: Sanne is asked for a copy of her ID
- **GIVEN** portaliq's fragment declares an external task on Sanne's parking permit case, with assignee `party:{{cast:sanne.uid}}` and `uploadRules: {required: true, maxFiles: 2}`
- **WHEN** the set is installed
- **THEN** the task SHALL be in the engine with performer type `external`, assignee `party:sanne.devries` and `metadata.upload.maxFiles` 2, so the portal lists it as Sanne's open task
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testAnExternalTaskIsWrittenForItsPartyWithItsUploadRules}

#### Scenario: A misaddressed external task is refused
- **GIVEN** an external task assigned to `sanne.devries` without the `party:` prefix
- **WHEN** the set is checked
- **THEN** the check SHALL refuse it and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testACheckRefusesAFaultyTaskAndWritesNothing}

### Requirement: A fragment may give a task its checklist

A fragment's task MAY declare `checklist`, a list of items with a non-empty `id` and `label`, an optional `description` and an optional `checked`. Install SHALL write the checklist to the engine as declared, so a ticked item is ticked on the task page.

The check SHALL refuse:
- a checklist that is not a list;
- an item without an id or a label;
- an item id used twice in one checklist;
- a `checked` that is not true or false.

#### Scenario: A task with two of four items done
- **GIVEN** dossiq's fragment declares a task with a checklist of four items, the first two `checked: true`
- **WHEN** the set is installed
- **THEN** the task SHALL be in the engine with those four items, and its page SHALL show two of four done
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testATaskIsWrittenWithItsChecklist}

#### Scenario: A malformed checklist is refused
- **GIVEN** a task whose checklist item has no label
- **WHEN** the set is checked
- **THEN** the check SHALL refuse it and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testACheckRefusesAFaultyTaskAndWritesNothing}

### Requirement: A fragment may let the set's own accounts follow its objects

A fragment MAY declare `watchers`, each with a `key` and the fields `user`, `objectUuid`, and optionally `register`, `schema` and `notify`, placeholders allowed. Install SHALL subscribe the user to the object once and record the pair. A later install SHALL leave a recorded follow as it is and SHALL report one that is gone as missing.

The check SHALL refuse:
- a `user` that is not an account the set creates or adopts;
- a row without `objectUuid`;
- a `notify` that is not true or false;
- any other field.

#### Scenario: Anouk follows the Woo case
- **GIVEN** a fragment declares a watcher with user `{{cast:anouk.uid}}` on its Woo case
- **WHEN** the set is installed
- **THEN** `anouk.bakker` SHALL follow the case, and the case page SHALL show her among its followers
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetWatchersTest::testAColleagueFollowsTheCaseOnceAndStopsOnRemove}

### Requirement: Remove takes away the follows a set wrote

Remove SHALL unsubscribe each follow the record holds, and only those.

#### Scenario: Removing the set removes its follows
- **GIVEN** the set was installed with one follow
- **WHEN** the set is removed
- **THEN** the follow SHALL be gone and the report SHALL count one removed watcher
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetWatchersTest::testAColleagueFollowsTheCaseOnceAndStopsOnRemove}

### Requirement: The Zuiddrecht cast has Lars de Koning of Mobiliteit en verkeer

The Zuiddrecht cast SHALL hold the group `mobiliteit-en-verkeer`, displayed as "Mobiliteit en verkeer". It SHALL also hold the employee Lars de Koning, account `lars.dekoning`, as a member of that group.

#### Scenario: A fragment names Lars
- **GIVEN** a fragment assigns a task to `{{cast:lars.uid}}`
- **WHEN** the set is installed
- **THEN** the task SHALL belong to the account `lars.dekoning`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCatalogueTest::testTheShippedZuiddrechtSetIsWhole and ExampleSetTasksTest::testOpenAndFinishedTasksAreWrittenOnceOnTheirObjectAndRemovedFirst}

### Requirement: The Zuiddrecht cast holds the contacts, companies and second tenant the dossiq boards name

The Zuiddrecht cast SHALL hold:
- the residents Pieter Bos and Henk Visser, Henk at Beukenlaan 3;
- the companies Visser Bouw B.V. and Aannemersbedrijf Van Wijk B.V.;
- the OpenRegister organisation Gemeente Waterland;
- the employee Marieke Visser.

Each resident SHALL have a BRP entry and each company a KvK and an establishment entry. BSNs SHALL pass the eleven test and KvK numbers SHALL be example numbers.

#### Scenario: A new case finds a possible duplicate
- **GIVEN** the set is installed
- **WHEN** a handler starts a case for "Visser" at Beukenlaan 3
- **THEN** the contacts SHALL offer Henk Visser and Visser Bouw B.V.

### Requirement: The Zuiddrecht cast has the Woo en informatie team

The Zuiddrecht cast SHALL hold the group `woo-en-informatie`, displayed as "Woo en informatie", with Pieter Jansen, Thomas Kuiper and Anouk Bakker as members. Anouk Bakker SHALL be its team leader.

#### Scenario: Sharing a saved view with the team
- **GIVEN** the set is installed
- **WHEN** Pieter shares a saved view
- **THEN** the group "Woo en informatie" SHALL be offered, with three members

### Requirement: A fragment may put parties on its objects

A fragment MAY declare `parties`. Each row has a `key` and the fields `objectUuid`, `register`, `schema`, `partyUuid` and `role`, and optionally `validFrom`, `validUntil`, `note` and `primary`. Placeholders are allowed.

The check SHALL refuse:
- any other field;
- a row without an object, a party or a role;
- a `validFrom` or `validUntil` that is not a date.

Install SHALL link the party to the object in that role through the party model, with the fragment's app as the linker, and SHALL record the link. It SHALL find the object and the party without RBAC, as every other example-set read does, and without elevating to the system principal, so an install without a signed-in user (`occ`) links a party on an object whose schema refuses anonymous reads. A later install SHALL report a recorded link that is gone as missing. Remove SHALL unlink the parties the record holds, and only those.

#### Scenario: An occ install on a case anonymous users may not read
- **GIVEN** a fragment declares a party on a case whose schema refuses "Anonymous"
- **WHEN** the set is installed through `occ`
- **THEN** the party SHALL be linked and not reported as "no object to put the party on"
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetPartiesBehaviourTest::testAWriteLinksThePartyWithTheAppAsLinker}

#### Scenario: A representative with a mandate until the end of the year
- **GIVEN** a fragment declares the party J. van Wijk on the Woo case in the role `gemachtigde`, valid until 31 December
- **WHEN** the set is installed
- **THEN** the case's parties SHALL list J. van Wijk under `gemachtigde` with that end date
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetPartiesTest::testARepresentativeIsLinkedOnceAndUnlinkedOnRemove}

#### Scenario: Removing the set removes its parties
- **GIVEN** the set was installed with one party link
- **WHEN** the set is removed
- **THEN** the link SHALL be gone and the report SHALL count one removed party
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetPartiesTest::testARepresentativeIsLinkedOnceAndUnlinkedOnRemove}

### Requirement: The Zuiddrecht cast holds the parties of the Lindelaan Woo case

The Zuiddrecht cast SHALL hold:
- the person J. van Wijk, contact of Aannemersbedrijf Van Wijk B.V., with a BRP entry;
- the organisation Bewonersvereniging Lindelaan, with KvK and establishment entries.

#### Scenario: A fragment quotes the representative
- **GIVEN** a fragment refers to `{{cast:jvanwijk.bsn}}`
- **WHEN** the set is checked
- **THEN** the placeholder SHALL resolve
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCatalogueTest::testTheShippedZuiddrechtSetIsWhole}

### Requirement: A later install attaches the files an object gained

When an install keeps an object the set wrote earlier and the record holds no files for it, the install SHALL attach the files the object's declaration names and SHALL record them. A later install SHALL attach nothing more.

#### Scenario: Files added to a case after it was installed
- **GIVEN** a case written by an earlier install, with no files recorded
- **AND** its declaration now names seven files
- **WHEN** the set is installed again
- **THEN** the seven files SHALL be attached to that case and recorded, and the case SHALL not be written again
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testFilesDeclaredLaterAreAttachedToTheKeptObjectOnce}

### Requirement: The Zuiddrecht cast holds Buurtvereniging Oost and its chair

The Zuiddrecht cast SHALL hold the organisation Buurtvereniging Oost with KvK and establishment entries, and its contact Marja Verbeek with a BRP entry.

#### Scenario: A fragment quotes the association
- **GIVEN** a fragment refers to `{{cast:buurtoost.kvk}}`
- **WHEN** the set is checked
- **THEN** the placeholder SHALL resolve
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCatalogueTest::testTheShippedZuiddrechtSetIsWhole}

### Requirement: A fragment may leave notes of the set's own accounts on its objects

A fragment MAY declare `notes` rows `{ user, objectUuid, message, createdAt? }`. The installer SHALL write each as a
Nextcloud comment of object type `openregister` on the object, by the user, with the message, created at `createdAt` (or
now), once, and record it. The check SHALL refuse a row whose user is not an account the set creates or adopts, that names
no object or message, carries another field, or whose `createdAt` is not a date and time.

#### Scenario: A note of this afternoon
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNotesAndReadStatesTest::testANoteAndAReadStateAreWrittenOnceAtTheirMomentAndTakenAwayOnRemove}

- **GIVEN** a note by Esra on case-1 with `createdAt: {{datetime:0 15:40}}`
- **THEN** case-1 carries Esra's note created at 15:40 on the install day, and a second install keeps it

### Requirement: A fragment may say which objects the set's own accounts opened and when

A fragment MAY declare `readStates` rows `{ user, objectUuid, register?, schema?, seenAt? }`. The installer SHALL record
that the user opened the object at `seenAt` (or now), once, and record the pair. The check SHALL refuse a row whose user is
not an account the set creates or adopts, that names no object, carries another field, or whose `seenAt` is not a date
and time.

#### Scenario: A case opened this morning
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNotesAndReadStatesTest::testANoteAndAReadStateAreWrittenOnceAtTheirMomentAndTakenAwayOnRemove}

- **GIVEN** a read state of Esra on case-1 with `seenAt: {{datetime:0 09:12}}`
- **THEN** case-1 reads as opened by Esra at 09:12 on the install day

### Requirement: Remove takes away the notes and read states a set wrote

Remove SHALL delete every note the record holds and put every recorded object back to unread for its user. A note or
read state that disappeared SHALL be reported missing by the next install.

#### Scenario: Removing the set removes its notes and read states
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNotesAndReadStatesTest::testANoteAndAReadStateAreWrittenOnceAtTheirMomentAndTakenAwayOnRemove}

- **GIVEN** the set installed with one note and one read state
- **WHEN** the set is removed
- **THEN** the note is gone and the case is unread for Esra again

### Requirement: A cast organisation may declare its quota and its members

An `openregisterOrganisations` entry MAY declare a `quota` (`storage`, `requests`, `bandwidth`, whole numbers) and `members` (cast people's keys). An organisation the install creates SHALL carry that quota and those members' accounts. Each of those members SHALL also be a member of the default organisation, so it stays among their organisations. When the install creates the organisation named after the set (its slug is the set's id, the organisation the set's objects belong to), it SHALL make that organisation the active organisation of each of its declared members who has none stored; a member who already has one keeps it. Any other organisation the install creates SHALL leave its members' active organisation alone. The catalogue SHALL refuse an unknown quota key, a value that is not a whole number and a member that is not a cast person with an account.

#### Scenario: A second tenant Pieter can read
- **GIVEN** the cast declares Gemeente Waterland with members `marieke` and `pieter` and a storage quota of 100 GB
- **WHEN** the set is installed on an instance without it
- **THEN** Waterland SHALL be created with that quota, and Pieter SHALL find it among his organisations
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAnOrganisationIsCreatedWithItsQuotaAndMembers}

#### Scenario: A member of a new organisation keeps reading the set's objects
- **GIVEN** the cast declares Gemeente Zuiddrecht (slug `zuiddrecht`, the set's id) with the set's employees as members, among them `pieter`, Gemeente Waterland with member `pieter`, and the set's cases sit in Gemeente Zuiddrecht
- **WHEN** the set is installed and Pieter signs in for the first time
- **THEN** Gemeente Zuiddrecht SHALL be his active organisation, the default organisation and Waterland SHALL be among his organisations, and he SHALL read the cases his read rules grant
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstanceBehaviourTest::testTheSetsOwnOrganisationBecomesTheActiveOneOfMembersWithoutOne and ExampleSetInstanceBehaviourTest::testMembersOfANewOrganisationJoinTheDefaultOrganisation}

#### Scenario: A member who chose an active organisation keeps it
- **GIVEN** `marieke` already has an active organisation stored
- **WHEN** the set is installed and creates Gemeente Zuiddrecht with her as a member
- **THEN** her stored active organisation SHALL be unchanged
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstanceBehaviourTest::testTheSetsOwnOrganisationBecomesTheActiveOneOfMembersWithoutOne}

#### Scenario: An organisation created but not completed is still removed
- **GIVEN** the install created Gemeente Waterland but could not add its members to the default organisation
- **WHEN** the install reports the refusal
- **THEN** Waterland SHALL be recorded as made by the set, so removing the set deletes it
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetPrerequisitesBehaviourTest::testACreatedOrganisationIsRecordedEvenWhenCompletingItFailed and ExampleSetInstanceBehaviourTest::testAFailedJoinIsReportedWithTheCreatedOrganisation}

### Requirement: A cast organisation may declare its TOOI identifier

An `openregisterOrganisations` entry MAY declare `tooi`, a TOOI organisation identifier (`https://identifier.overheid.nl/tooi/id/<type>/<code>`). An organisation the install creates SHALL carry it. An organisation the set made that holds no TOOI identifier SHALL gain it on a later install; one it holds SHALL never change. The catalogue SHALL refuse a value that is not such an identifier. A Woo publication of the organisation names its publisher by this identifier, so a set whose publications carry a Woo category declares one. Example sets use codes no real organisation has (`gemeente/gm9999`, `ministerie/mnre9999`).

#### Scenario: The example municipality publishes its Woo documents
- **GIVEN** the cast declares Gemeente Zuiddrecht with `tooi` `https://identifier.overheid.nl/tooi/id/gemeente/gm9999` and its publications carry a Woo category
- **WHEN** the set is installed
- **THEN** Gemeente Zuiddrecht SHALL carry that TOOI identifier, and its publications SHALL be written with Gemeente Zuiddrecht as publisher
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstanceBehaviourTest::testEnsureCreatesAMissingOrganisationWithTypeContactQuotaAndMembers}

#### Scenario: An earlier install gains the identifier
- **GIVEN** the set made Gemeente Zuiddrecht before its cast declared a TOOI identifier
- **WHEN** the set is installed again
- **THEN** Gemeente Zuiddrecht SHALL carry the declared identifier
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstanceBehaviourTest::testEnsureFillsAMissingTooiOfAnOrganisationTheSetMade}

#### Scenario: A malformed identifier refuses the set
- **GIVEN** the cast declares an organisation with `tooi` `gm9999`
- **WHEN** the catalogue reads the set
- **THEN** it SHALL refuse the set, naming the organisation and that `tooi` must be a TOOI identifier
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCastOrganisationsTest::testAFaultyOrganisationIsRefused}

### Requirement: A fragment may give a task its engine key and organisation

A fragment's task MAY declare `taskKey` and `organisation`. Install SHALL write the task with `taskKey` as its engine key when declared, and with the set's own key otherwise. It SHALL write `organisation` as the task's organisation.

#### Scenario: A tenant's onboarding steps
- **GIVEN** a fragment declares seven tasks of kind `dossiq.onboarding` on tenant Waterland, keyed `contract` … `go_live`, five of them completed
- **WHEN** the set is installed
- **THEN** dossiq's onboarding progress for Waterland SHALL read 5 of 7
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testATaskKeepsTheKeyAndOrganisationItDeclares}

### Requirement: A fragment may declare flows

An example set fragment MAY declare flows of the app that ships it. Each flow MUST be checked before anything is
written, stored switched off, published unless the fragment says not to, written once, proved on reinstall and removed
with the set.

#### Scenario: A case type flow in the demo set
- GIVEN a fragment of app dossiq with a flow "Omgevingsvergunning regulier" of seven steps with canvas positions
- WHEN the set is installed
- THEN the flow is stored for dossiq, switched off, published as version 1, with the steps where the fragment put them
- AND installing again keeps it
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testAFlowIsWrittenOnceSwitchedOffAndPublishedAndTakenAwayOnRemove}

#### Scenario: A faulty flow
- GIVEN a flow with a line to a step it does not have
- THEN the check refuses it and nothing is written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testACheckRefusesAFaultyFlowAndWritesNothing}

#### Scenario: A flow whose publish is refused
- GIVEN a flow with a step the flow publish gate refuses
- WHEN the set is installed
- THEN the flow is reported failed and no draft of it is left behind
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsBehaviourTest::testARefusedPublishLeavesNoDraftBehind}

#### Scenario: Removing the set removes its flows
- WHEN the set is removed
- THEN the flow is deleted with its versions
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testAFlowIsWrittenOnceSwitchedOffAndPublishedAndTakenAwayOnRemove and ExampleSetFlowsBehaviourTest::testRevertDeletesTheStoredFlow}

### Requirement: A preference may quote a view of its fragment

A fragment's user preference value MAY contain `{{view:<key>.uuid}}`, where `<key>` is a saved view the same fragment
declares. The installer SHALL write the fragment's views before its user preferences and fill the placeholder with the
written view's uuid. The check SHALL accept the placeholder for a declared view before it is written, and SHALL refuse
the set when the key names no view of the fragment.

#### Scenario: A view in the menu
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetViewsTest::testAPreferenceQuotesAViewOfItsFragment}

- **GIVEN** a fragment declares the view `pieter-termijn-deze-week` and Pieter's preference `pref_cn_saved_view_menu`
  with `[{"id":"{{view:pieter-termijn-deze-week.uuid}}","page":"Cases","name":"Termijn deze week"}]`
- **WHEN** the set is installed
- **THEN** the preference holds the view's uuid, and the view shows in Pieter's menu

#### Scenario: An unknown view
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetViewsTest::testAPreferenceQuotingAnUnknownViewIsRefused}

- **GIVEN** a preference quotes `{{view:nope.uuid}}` and the fragment declares no view `nope`
- **THEN** the check refuses the set with "cannot resolve"

### Requirement: The Zuiddrecht cast has Kees de Wit, a contact person without a BSN

The Zuiddrecht cast SHALL hold Kees de Wit, of the organisation `buurtoost`, with an e-mail address and an address,
and with no BSN and no account.

#### Scenario: A fragment names Kees as a contact person
- **GIVEN** a fragment writes a person row from `{{cast:keesdewit.displayName}}` with no BSN
- **WHEN** the set is installed
- **THEN** the row SHALL be written, and no account SHALL be created for him
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCatalogueTest::testTheShippedZuiddrechtSetIsWhole and ExampleSetPeopleAccountsGoldenTest::testAccountsAreKeptAdoptedCreatedOrRefused}

### Requirement: A note or read state may quote a task of its fragment

A fragment's watcher, party, note, read state or flow row MAY contain `{{task:<key>.uuid}}`, where `<key>` is a task the
same fragment declares. The installer SHALL write the fragment's tasks before those parts and fill the placeholder with
the written task's uuid. The check SHALL accept the placeholder for a declared task before it is written, and SHALL
refuse the set when the key names no task of the fragment.

#### Scenario: A note on a task
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNotesAndReadStatesTest::testANoteQuotesATaskOfItsFragment}

- **GIVEN** a fragment declares the task `hoorzitting-inplannen` and Pieter's note with `objectUuid`
  `{{task:hoorzitting-inplannen.uuid}}`
- **WHEN** the set is installed
- **THEN** the note is written on that task

#### Scenario: An unknown task
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetNotesAndReadStatesTest::testANoteQuotingAnUnknownTaskIsRefused}

- **GIVEN** a note quotes `{{task:nope.uuid}}` and the fragment declares no task `nope`
- **THEN** the check refuses the set with "cannot resolve"

### Requirement: A change may quote a flow of its fragment

A fragment's change, or a row of an engine part, MAY contain `{{flow:<key>.uuid}}`, where `<key>` is a flow the same
fragment declares. The installer SHALL write the fragment's flows after its objects and before its changes, and fill the
placeholder with the written flow's uuid. The check SHALL accept the placeholder for a declared flow before it is
written, and SHALL refuse the set when the key names no flow of the fragment.

#### Scenario: The flows a case type allows
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testAChangeQuotesAFlowOfItsFragment}

- **GIVEN** a fragment declares the flow `zienswijze-derde` and a change on the Woo case type that sets
  `startableFlows` to `["{{flow:zienswijze-derde.uuid}}"]`
- **WHEN** the set is installed
- **THEN** the case type lists the written flow's uuid

#### Scenario: An unknown flow
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testAChangeQuotingAnUnknownFlowIsRefused}

- **GIVEN** a change quotes `{{flow:nope.uuid}}` and the fragment declares no flow `nope`
- **THEN** the check refuses the set with "cannot resolve"

### Requirement: A cast person may carry a function, a role, an absence and a status

A cast person's `function` SHALL be written as the profile headline of the account the set created for them, and an
optional `roles` as its profile role. An optional `absence` (`fromDay` and `untilDay` counted from the install day)
SHALL be written as the account's out of office, and an optional `status` as its user status with its message. The
status SHALL be stamped at the start of the day after tomorrow in the set's time zone, so Nextcloud does not take a
declared `online` for stale presence before the next install or daily refresh stamps it again. The
install SHALL write these at every run on accounts the set created only, and SHALL name a part it could not write
without refusing the set.

#### Scenario: A colleague away until next week
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetProfilesTest::testAProfileIsReadFromTheCastPerson and ExampleSetProfilesBehaviourTest::testAbsenceAndStatusAreWritten}

- **GIVEN** a cast person with `absence` `{"fromDay": -2, "untilDay": 7}`
- **WHEN** the set is installed
- **THEN** their account is out of office from two days before the install day until seven days after it

#### Scenario: An adopted account

- **GIVEN** a cast person whose account the administrator adopted
- **WHEN** the set is installed
- **THEN** only the profile fields the account lacks are written (see "An adopted account gains the profile fields it lacks"), and absence and status are not written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetProfilesTest::testACreatedAccountGetsItsProfileAndAnAdoptedOneWhatItLacks}

#### Scenario: A colleague at work all day
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetProfilesFromPersonTest::testAStatusIsStampedAtTheStartOfTheDayAfterTomorrow and ExampleSetProfilesBehaviourTest::testAStampedStatusIsWrittenWithItsStamp}

- **GIVEN** a cast person with `status` `{"status": "online", "message": "Aanwezig"}`, installed at 07:00 on 2 December
- **WHEN** a colleague reads their status at 16:00 that day, without the person having signed in
- **THEN** the status is `online` with the message "Aanwezig", not `offline`

### Requirement: A refresh rewrites every object the set declares

`example-set:install --refresh` SHALL rewrite every object the set's record holds to its declared values resolved
today (dates against the install day, cast, lookups, objects). Declared fields SHALL replace the stored values; fields
the declaration does not name SHALL stay. Objects the set did not write SHALL NOT be changed, and nothing SHALL be
deleted. The report SHALL count the refreshed objects per type, and the proof SHALL check them. The saved views, tasks, notes and read states the set
declares SHALL be written again from today's declaration, after the earlier one is taken away. Without `--refresh`
the install SHALL keep a held object or row as before.

#### Scenario: A date counted from the install day
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testARefreshRewritesTheDeclaredObjectsToTodaysValues}

- **GIVEN** a held case with `start` `{{date:-2}}`, installed on 13 October
- **WHEN** the set is installed with `--refresh` on 18 October
- **THEN** its `start` is 16 October, and a field the declaration does not name keeps its value

#### Scenario: Not the set's object
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testARefreshRewritesTheDeclaredObjectsToTodaysValues}

- **GIVEN** a case type the set looks up but did not write
- **WHEN** the set is installed with `--refresh`
- **THEN** the case type is unchanged

### Requirement: A group may name its sub-admins from the cast

A cast group or a fragment group MAY declare `subAdmins`, a list of cast keys of people with an account. Install SHALL make each named account a Nextcloud sub-admin of that group when it is not one yet, SHALL NOT make it a member or an administrator, and SHALL record what it made. The proof SHALL name a recorded sub-admin right that is gone. Remove SHALL take away only the sub-admin rights the record holds, before it removes memberships and accounts. A key that is no cast person with an account SHALL refuse the set before anything is written. A group that exists and that the set did not create SHALL NOT get sub-admins from the set: install SHALL skip each such grant, report it `skipped`, record it, and name it under `missing` while it is not there; the rest of the set SHALL install. Members MAY still be added to such a group.

#### Scenario: A sub-admin is made, kept and taken away
- **GIVEN** a fragment group with member Esra and sub-admin Sanne
- **WHEN** the set is installed twice and then removed
- **THEN** Sanne SHALL be sub-admin after the first install (reported created), still after the second (reported kept), and not after remove; Sanne SHALL never be a member
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGroupSubAdminsTest::testASubAdminIsMadeKeptAndTakenAway}

#### Scenario: An unknown sub-admin refuses the set
- **GIVEN** a group naming a sub-admin key that is not a cast person with an account
- **WHEN** the set is checked
- **THEN** the set SHALL be refused with that key named, and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGroupSubAdminsTest::testAnUnknownSubAdminRefusesTheSet}

#### Scenario: Sub-admins on a group the set did not make
- **GIVEN** a group `cases-handlers` that exists before the set, and a fragment naming Sanne as its sub-admin
- **WHEN** the set is installed
- **THEN** nobody SHALL be made sub-admin of `cases-handlers`, the grant SHALL be reported `skipped` and named under `missing`
- **AND** the rest of the set SHALL install
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGroupSubAdminsTest::testASubAdminOnAGroupTheSetDidNotCreateIsSkipped}

### Requirement: OpenRegister's fragment may name the destruction-list register and schema

OpenRegister's own fragment of a set MAY declare an `archival` part: rows with a key and `data` holding `destructionListRegister` and/or `destructionListSchema`. Install SHALL merge only those keys into OpenRegister's `archival` setting, SHALL keep every other key of it, and SHALL record what each key held before. The proof SHALL name a written key that no longer holds the set's value. Remove SHALL put back what each key held (or drop a key that was not there, and the whole setting when the set made it from nothing), but SHALL leave a key whose value somebody changed since. Any other key, or a value that does not resolve, SHALL refuse the set before anything is written. A fragment of another app declaring the part SHALL refuse the set.

#### Scenario: The keys are merged and put back
- **GIVEN** an `archival` setting with `notificationLeadDays` 14 and `destructionListRegister` 7
- **WHEN** the set naming the destruction-list register and schema is installed and later removed
- **THEN** after install the setting SHALL hold `notificationLeadDays` 14 and the register's and schema's ids; after remove it SHALL hold `notificationLeadDays` 14 and `destructionListRegister` 7 again
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetArchivalTest::testTheRegisterAndSchemaAreMergedAndPutBackOnRemove}

#### Scenario: An unknown key refuses the set
- **GIVEN** an `archival` part with `destructionBatchSize`
- **WHEN** the set is checked
- **THEN** the set SHALL be refused with that key named, and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetArchivalTest::testAnUnknownKeyOrAMissingRegisterIsRefused}

### Requirement: A refresh sends only what the schema lets a write change

On `--refresh` a kept object SHALL be rewritten without sending a new value for a field its schema keeps as first written (`readOnly`, `immutable`): such a field SHALL carry its stored value. A lens field SHALL NOT be sent. A row of an append-only schema SHALL be kept as written and SHALL NOT be reported as not refreshed.

#### Scenario: A readOnly field and a lens
- **GIVEN** a kept object whose schema keeps `since` readOnly and reads `objectTitle` through a lens
- **WHEN** the set is refreshed on a later day
- **THEN** the object SHALL be refreshed, `since` SHALL keep its stored value and no lens value SHALL be stored
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRefreshWritesTest::testAKeptFieldKeepsItsValueAndALensIsNotSent}

### Requirement: A refresh writes declared state as the system

The example-set store SHALL write in the system scope, so a read in the save path is never refused as an anonymous caller. An update by the store SHALL be marked as a write of declared state while it runs; the lifecycle guard SHALL let such a write set the lifecycle value the declaration names without a matching transition, and only inside the system scope.

#### Scenario: A declared status that no transition reaches
- **GIVEN** a kept advice request whose stored status is `expired` and whose declaration says `requested`
- **WHEN** the set is refreshed
- **THEN** the status SHALL be written as `requested`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by LifecycleValidationListenerTest::testADeclaredStateWriteAsTheSystemSkipsTheTransitionCheck and ExampleSetStoreTest::testAWriteRunsAsTheSystemAndAnUpdateWritesDeclaredState}

### Requirement: A refresh keeps the record of what it wrote

After a refresh rewrites a kept object, the record of its references and of its `#references` change SHALL hold the values the rewrite wrote, so the proof does not read them as lost. The proof SHALL compare a value declared as JSON text with the value the store answers decoded.

#### Scenario: A history quoting a date
- **GIVEN** a kept object with a `#references` change from an earlier run and a history field quoting a date
- **WHEN** the set is refreshed on a later day
- **THEN** the install SHALL report ok and the change's recorded value SHALL be the refreshed history
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRefreshWritesTest::testARewriteMovesTheReferencesRecordAlong}

### Requirement: A declared object may name its owner from the cast

A declared object MAY carry `owner`, which SHALL resolve to the account id of a person the set's cast declares. Install SHALL create the object owned by that account. On `--refresh` an object the record holds that another account owns SHALL be handed to the declared owner through OpenRegister's audited ownership change, as the system; an object the owner already holds SHALL NOT be handed over again. An `owner` that resolves to anything else SHALL refuse the set before anything is written.

#### Scenario: Created as the named account
- **GIVEN** a decision declaring `owner: {{cast:esra.uid}}`
- **WHEN** the set is installed
- **THEN** the decision SHALL be owned by `esra.demir`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetObjectOwnerTest::testTheObjectIsCreatedAsTheNamedCastAccount}

#### Scenario: Handed over on refresh
- **GIVEN** that decision, now owned by `__system__`
- **WHEN** the set is refreshed twice
- **THEN** it SHALL be owned by `esra.demir` after the first refresh, with one hand-over in all
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetObjectOwnerTest::testARefreshHandsAKeptObjectToTheDeclaredOwner}

#### Scenario: An owner outside the cast
- **GIVEN** a declared owner `admin`, or a placeholder that resolves to no cast account
- **WHEN** the set is checked
- **THEN** the set SHALL be refused naming the owner, and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetObjectOwnerTest::testAnOwnerOutsideTheCastIsRefused and ExampleSetValuesBehaviourTest::testOwnerOfRefusesWhatIsNoCastAccount}

### Requirement: The system scope may assign a record

`ObjectOwnershipService` SHALL let a trusted system operation (inside `SystemOperationContext`) assign or reassign a record without a session user. Outside that scope only an administrator SHALL.

#### Scenario: Assigned inside the system scope, refused outside it
- **GIVEN** no session user and a record owned by `__system__`
- **WHEN** a trusted system operation assigns it to `carol` inside `SystemOperationContext`
- **THEN** the record SHALL be owned by `carol`
- **AND** the same assignment outside the system scope SHALL be refused
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ObjectOwnershipServiceTest::testTheSystemScopeMayAssignWithoutASessionUser}

### Requirement: A change sends a text property as text

When a change, a references refresh or a remove writes an object back, a top-level property its schema types as text only (`string`, optionally nullable) whose value the store read back as a structure SHALL be validated and written as JSON text, whether or not the change names it in `jsonFields`.

#### Scenario: A case with a JSON-text geometry
- **GIVEN** a case whose `geometry` is declared as JSON text and read back as a structure
- **WHEN** a change sets another field of it, the set is checked again on the kept case, and the set is removed
- **THEN** the check SHALL pass, the change SHALL be created, and remove SHALL report no failure
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetLiveCheckTest::testAChangeSendsATextPropertyTheStoreReadsAsAStructureAsText}

### Requirement: A declared object may keep fields verbatim

A declared object MAY carry `verbatimFields`, a list of top-level field names of its `data`. Install and check SHALL write those fields exactly as declared, without filling placeholders in them. Every other field SHALL be filled as before, and a placeholder in it that cannot be filled SHALL refuse the set.

#### Scenario: A mail template with its own placeholders
- **GIVEN** an object with `subject` "Uw verzoek {{zaakNummer}} is ontvangen" and `verbatimFields: ["subject", "body"]`
- **WHEN** the set is checked and installed
- **THEN** the check SHALL pass and the subject SHALL be stored with `{{zaakNummer}}` as written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetVerbatimFieldsTest::testVerbatimFieldsAreWrittenAsDeclared}

#### Scenario: A typo elsewhere still refuses
- **GIVEN** the same object with `owner` "{{cast:esraa.uid}}" outside its verbatim fields
- **WHEN** the set is checked
- **THEN** the set SHALL be refused naming that placeholder
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetVerbatimFieldsTest::testEveryOtherFieldStillRefusesAnUnresolvedPlaceholder}

### Requirement: A refresh does not send fields the declaration leaves unset

On `--refresh` a field of the stored object that reads back as null and that the declaration does not name SHALL NOT be sent, so the refresh writes what the check validated.

#### Scenario: A string field the declaration does not name
- **GIVEN** a kept object whose schema refuses null for `intakeChannel`, which the declaration does not name and which reads back as null
- **WHEN** the set is refreshed
- **THEN** the object SHALL be refreshed and the install SHALL report ok
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRefreshWritesTest::testARefreshLeavesAFieldTheDeclarationDoesNotNameUnset}

### Requirement: A declared group without a name gets the declared one

When a group the set declares already exists and its display name is empty or equal to its id, install SHALL set the declared display name and SHALL record the name it had. A group with a name of its own SHALL be left as it is. Remove SHALL put the recorded name back while the group still carries the set's name, and SHALL NOT delete a group the set did not create.

#### Scenario: An app-made group
- **GIVEN** an existing group `behandelaars` shown as "behandelaars", declared with display name "Behandelaars"
- **WHEN** the set is installed and later removed
- **THEN** the group SHALL read "Behandelaars" after install and "behandelaars" after remove, and SHALL still exist
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGroupNamesTest::testAnUnnamedExistingGroupGetsTheDeclaredName}

### Requirement: A fragment may give an account an export it made

A fragment MAY declare `exportRuns`. Each row SHALL name an account the set creates or adopts, a plain file name, and its content as text or as `contentBase64` (at most 64 kB); it MAY name the format, row count, register and schema names, the moment it was made and its download count. Install SHALL write the file into the account's `Exports` folder and record an export run naming it (source `example-set`, actor the account), produced at the declared moment and expiring after the usual retention from then. The proof SHALL name a run or file that is gone. Remove SHALL delete the file and the run. Any other field, an account outside the set, a file name with a folder or a leading dot, or missing or oversized content SHALL refuse the set before anything is written.

#### Scenario: Pieter's export of last quarter's Woo requests
- **GIVEN** an export row for `pieter`, `woo-2026-q3.csv`, with two CSV lines and `producedAt` two days back
- **WHEN** the set is installed and later removed
- **THEN** `Exports/woo-2026-q3.csv` SHALL hold the two lines and a run SHALL name it, produced two days back; after remove neither SHALL exist
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetExportRunsTest::testAnExportIsAFileAndARunAndIsTakenAwayOnRemove}

### Requirement: A set may be refreshed every day

An administrator MAY mark a set for a daily refresh with `--daily` on the install command, and SHALL be able to stop it with `--no-daily`. A background job SHALL, once a day, refresh every marked set that is installed, against that day, exactly as `--refresh` does. A marked set that is not installed SHALL be skipped and SHALL NOT be installed by the job. No set SHALL be marked by default.

A refresh (`--refresh` and the daily job) SHALL rewrite the set's data only: it SHALL NOT create accounts, groups, memberships or sub-admin rights, so what an administrator removed after the install stays removed; the run SHALL report it as missing.

#### Scenario: Today follows the view day
- **GIVEN** an installed set with an object dated `{{date:0}}`, marked for the daily refresh
- **WHEN** the job runs the next day
- **THEN** the object SHALL carry the next day's date
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetDailyRefreshTest::testAMarkedSetIsRefreshedAgainstTheDayOfTheRun}

#### Scenario: A removed membership stays removed
- **GIVEN** an installed set that added a cast person to a group, marked for the daily refresh
- **AND** an administrator removed that person from the group
- **WHEN** the job runs
- **THEN** the person SHALL NOT be a member again, and the run SHALL name the membership as missing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetDailyRefreshTest::testTheRefreshDoesNotGiveBackAMembershipAnAdminRemoved}

### Requirement: A fragment flow may carry finished runs

A fragment's flow MAY carry runs on a subject object. A run is finished (its status is terminal) unless it is a waiting run as the requirement above describes; a queued or running run SHALL be refused, because the flow worker would execute it.

#### Scenario: a case's run history
- **GIVEN** a flow entry with a completed and a failed run on a case
- **WHEN** the set is installed
- **THEN** the case's finished runs read both, and removing the set removes them
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testAFlowCarriesFinishedRunsThatGoWithIt}

#### Scenario: a waiting run
- **WHEN** a run declares status `suspended` without a key or a user-task step
- **THEN** the check refuses it and nothing is written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowRunsTest::testACheckRefusesAFaultyWaitAndWritesNothing and ExampleSetFlowRunCheckTest::testASuspendedRunMustWaitOnAUserTaskStep}

#### Scenario: a running run
- **WHEN** a run declares status `running`
- **THEN** the check refuses it and nothing is written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowRunCheckTest::testARunningStatusIsRefused}

### Requirement: An app config entry may name its type

A fragment's app config entry MAY carry `type`: `string` (the default) or `int`. An `int` entry SHALL be written as an integer, SHALL be compared and restored as one, and its record entry SHALL keep the type. An `int` entry whose value is no integer or placeholder, or any other type, SHALL refuse the set.

#### Scenario: A sequence counter
- **GIVEN** an app's integer key `counter` holding 7, and an entry `{key: counter, value: "402", type: int}`
- **WHEN** the set is installed and later removed
- **THEN** the key SHALL hold the integer 402 after install and 7 after remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAnIntegerAppConfigEntryIsWrittenAsAnInteger and ExampleSetConfigStoreBehaviourTest::testWritesAnIntAsAnInt}

### Requirement: A fragment may put Deck cards on its objects

A fragment MAY declare `deckCards`. Each row SHALL name `object`, `board`, `list`, `title` and `owner`, and MAY give `description`, `due`, `done`, `assignees`, `labels`, `shareWith` and `color`. The owner and assignees SHALL be accounts the set creates or adopts. On install the set SHALL:
- find the board (by owner and title), the list and the labels by title, or write them;
- write the card;
- link it to the object.

A second install SHALL keep the card. Remove SHALL delete the card, its link and the labels the set wrote, and the list and board the set wrote when nothing else is on them. Without Deck, the row SHALL be reported as not written.

#### Scenario: a card on a case
- **GIVEN** a row on case 710d44a4 for board "Woo en informatie", list "Deze week", assignee Lars de Koning, label "Bezig"
- **WHEN** the set is installed
- **THEN** the case's Kaarten card lists "Lakken offerte lantaarnpalen", and removing the set removes the card and the board it wrote
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetDeckCardsTest::testACardIsWrittenLinkedOnceAndTakenAwayWithItsBoard}

#### Scenario: an existing board
- **WHEN** the board and list already exist
- **THEN** the card goes on them, and remove leaves them
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetDeckCardsTest::testAnExistingBoardIsUsedAndKept}

### Requirement: A fragment may put appointments on its objects

A fragment MAY declare `appointments`. Each row SHALL name `object`, `owner`, `summary` and `start`, and MAY give `calendar`, `end`, `location`, `description` and `attendees` (`{name?, email, status?}`). The owner SHALL be an account the set creates or adopts. On install the set SHALL write the event, with its invitees and their participation, to the owner's calendar, and link it to the object. A second install SHALL keep it, and remove SHALL delete the event and its link.

#### Scenario: an explanation at the desk
- **GIVEN** a row on case 710d44a4: "Toelichting stukken aan de verzoeker", 14 okt 10:00-10:30, Stadskantoor balie 3, Sanne de Vries invited
- **WHEN** the set is installed
- **THEN** the case's Afspraken card lists it, and Sanne de Vries is invited
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppointmentsTest::testAnAppointmentIsWrittenLinkedOnceAndTakenAway}

#### Scenario: an appointment on a task
- **GIVEN** a row whose `object` is `{{task:hoorzitting-inplannen.uuid}}`, a task the fragment declares
- **WHEN** the set is installed
- **THEN** the event is linked to the task, with the register and schema of the record the task is on, and the task page's Afspraken card lists it
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppointmentsTest::testAnAppointmentMaySitOnATask and ExampleSetAppointmentsBehaviourTest::testWriteOnATaskCreatesThePersonalCalendarAndOmitsOptionalLines}

#### Scenario: a refresh on a later day
- **GIVEN** an appointment three days after the install day
- **WHEN** the set is refreshed five days later
- **THEN** the event is written again three days after the new day, and the old event and its link are gone
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppointmentsTest::testARefreshMovesTheAppointmentToItsNewDay}

### Requirement: A fragment may put a case plan on its objects

A fragment MAY declare `casePlans`. Each row SHALL name `object` and a `definition` with at least one item, and MAY give `history`. On install the set SHALL bring the items in through the case layer's convergent import as the fragment's app, each item in the state it declares. A second install SHALL create nothing, and remove SHALL delete the items the set created.

#### Scenario: a Woo case's plan
- **GIVEN** a row on case 710d44a4 with a reached milestone, an active task, a discretionary task and a waiting one
- **WHEN** the set is installed
- **THEN** the case's Zaakplan card shows the four items in those states
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCasePlansTest::testAPlanIsBroughtInOnceAndTakenAway}

#### Scenario: a refresh after the plan moved on
- **GIVEN** a seeded plan whose waiting item a cascade activated since
- **WHEN** the set is refreshed
- **THEN** the items the set created are taken away and written again in their declared states
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCasePlansTest::testARefreshPutsThePlanBackInItsDeclaredStates}

### Requirement: A held change or preference follows its declaration

A change the record holds SHALL be proved and removed only on the fields its declaration still sets. A field its declaration gained SHALL be written on the next install and recorded, so remove can put it back. On `--refresh`, a held change SHALL write a declared field again in two cases: the field holds the value the change replaced, or it holds the value the change wrote while the declaration resolves to a new one. It SHALL leave any other value. On `--refresh`, a held user preference SHALL be written again when its declaration resolves to a value other than the one the set last wrote. The value it first replaced SHALL stay recorded.

#### Scenario: a field a job owns now
- **GIVEN** a held change that set `status`, and a declaration that no longer sets it
- **WHEN** a job changes `status` and the set is refreshed
- **THEN** the install reports nothing lost, and the job's value stays
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetHeldEntriesTest::testAFieldTheChangeNoLongerDeclaresIsNotProved}

#### Scenario: an import undid a change
- **GIVEN** a held change from name "Fase 3" to "Oplevering"
- **WHEN** an import puts "Fase 3" back and the set is refreshed
- **THEN** the name is "Oplevering" again, and the change reports refreshed
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetHeldEntriesTest::testARefreshPutsBackAChangeAnImportUndid}

#### Scenario: a view written again
- **GIVEN** a preference that quotes a view of its fragment
- **WHEN** a refresh writes the view again under a new uuid
- **THEN** the preference quotes the new uuid
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetHeldEntriesTest::testAPreferenceKeepsQuotingAViewARefreshUpdated}

#### Scenario: the declaration gains a field
- **GIVEN** a held change that sets `decisionTypes` and `rules`
- **WHEN** its declaration also sets `rightsMatrix` and the set is installed again
- **THEN** `rightsMatrix` is written and recorded with the value it replaced
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetHeldEntriesTest::testAHeldChangeWritesAFieldItsDeclarationGained and ExampleSetChangeFollowerTest::testAGainedFieldIsWrittenAndAddedToTheEntry}

#### Scenario: the declaration of a written field changed
- **GIVEN** a change wrote a list of rules to an object, and the store gives it back with the keys of each rule in another order
- **WHEN** the declaration now sets other rules and an install runs with `--refresh`
- **THEN** the field is written with the declared rules, the record holds them as its new value, and the change is reported as refreshed
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetHeldEntriesTest::testARefreshWritesAFieldWhoseDeclarationChanged and ExampleSetChangeFollowerTest::testARefreshRewritesAValueSomeoneUndid}

#### Scenario: the changed object was removed and another took its place
- **GIVEN** a held change on the portal with slug `mijn-zuidwaard`, and that portal was removed (soft-deleted) and a new one with the same slug installed
- **WHEN** the set is installed again, with or without `--refresh`
- **THEN** the change is made on the new portal, the record holds the new portal's id, and the removed portal is not written again, so exactly one live object matches the change's `where`
- **AND** when nothing took the removed object's place, the held entry is kept as it was
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetChangesReplacedTargetTest::testRefreshMakesTheChangeOnTheObjectThatTookTheRemovedOnesPlace and ExampleSetChangesReplacedTargetTest::testAnInstallWithoutRefreshAlsoMovesTheHeldEntry}

### Requirement: A fragment may write Collectives pages

A fragment MAY declare `collectivesPages`. Each row SHALL name `collective`, `title`, `content` and `owner`, and MAY give `shareWith`, a list of Nextcloud groups. The owner SHALL be an account the set creates or adopts. On install the set SHALL:
- find the collective by name, or create it with the groups in its team;
- find the page by title in it, or create it with the content.

A second install SHALL keep the page. Remove SHALL delete the page the set created, and the collective the set created, with its team. Without Collectives the row SHALL be reported as not written.

#### Scenario: a work instruction
- **GIVEN** a row for collective "Woo en informatie", page "Hoe we Woo-verzoeken behandelen", shared with the Woo team's group
- **WHEN** the set is installed
- **THEN** the page exists with its content, and the case type's `knowledgeBasePage` "Woo en informatie/Hoe we Woo-verzoeken behandelen" opens it
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCollectivesPagesTest::testAPageIsWrittenOnceAndTakenAwayWithItsCollective}

#### Scenario: an existing collective
- **WHEN** the collective already exists
- **THEN** the page goes in it, and remove leaves the collective and its other pages
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetCollectivesPagesTest::testAnExistingCollectiveIsUsedAndKept}

### Requirement: A seeded view keeps its uuid

A view an example set writes SHALL have a uuid derived from the fragment's app and the view's key. A refresh SHALL update a view the record holds in place, keeping its uuid. A held view that no longer exists SHALL be written again under its derived uuid.

#### Scenario: a refresh
- **GIVEN** an installed view "Termijn deze week"
- **WHEN** the set is refreshed with a changed name
- **THEN** the view has the same uuid and the new name, and a menu entry that names it still opens it
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetViewsTest::testARefreshUpdatesAViewInPlace and ExampleSetHeldEntriesTest::testAPreferenceKeepsQuotingAViewARefreshUpdated}

#### Scenario: remove and install
- **WHEN** the set is removed and installed again
- **THEN** the view has the uuid it had before
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetViewsTest::testAViewKeepsItsUuidAcrossARemove}

### Requirement: A fragment may put Talk conversations on its objects

A fragment MAY declare `talkConversations`. Each row SHALL name `object`, `name` and `owner`, and MAY give `participants` and `call` (`start`, `end`). The owner and participants SHALL be accounts the set creates or adopts. On install the set SHALL:
- find the owner's group conversation by name, or create it with the participants;
- write a held call into a new conversation's history, as a `call_started` and a `call_ended` message with the participants and the duration;
- link the conversation to the object.

A second install SHALL keep the conversation and SHALL NOT write the call again. Remove SHALL delete the link, and the conversation when the set created it. Without Talk the row SHALL be reported as not written.

#### Scenario: a call with the requester
- **GIVEN** a row on case 710d44a4: "Gesprek met Sanne de Vries over de stukken", Pieter and Sanne, held 10:30 to 10:42
- **WHEN** the set is installed
- **THEN** the conversation exists with both participants, its history shows a 12-minute call, and the case lists the conversation
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTalkConversationsTest::testAConversationWithAHeldCallIsLinkedOnceAndTakenAway}

### Requirement: A fragment may give its objects a history by named people

A fragment MAY declare `auditEntries`. Each row SHALL name `object`, `action`, `user` and `at`, and MAY give `changed`. The user SHALL be an account the set creates or adopts. On install the set SHALL write one audit trail entry per row, by that user, at that moment, sealed into the hash chain, with the cause `import` and the run `example-set:<app>/<key>`. A second install SHALL find the entry by its run and write nothing. Remove SHALL leave the entries.

#### Scenario: a person looked at a document
- **GIVEN** a row on case e0b306d2: `file.downloaded` by Fatma Kaya on 6 okt, `changed.data.fileName` "medisch verslag"
- **WHEN** the set is installed
- **THEN** the case's history shows "Inzage medisch verslag", by Fatma Kaya, on 6 okt
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAuditEntriesTest::testAnEntryIsWrittenOnceByThePersonAndKept}

### Requirement: An adopted account gains the profile fields it lacks

For an account the set adopted, the install SHALL write the cast person's function and role only where the account's headline or role is empty. It SHALL NOT overwrite a value the account holds, and SHALL NOT write absence or status.

#### Scenario: Pieter's function
- **GIVEN** the adopted account pieter, with role "Woo-coördinator" and no headline
- **WHEN** the set is installed with Pieter's function "Woo-coördinator"
- **THEN** his headline is "Woo-coördinator", and his role is unchanged
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetProfilesTest::testFillingInWritesOnlyEmptyProperties and ExampleSetProfilesTest::testACreatedAccountGetsItsProfileAndAnAdoptedOneWhatItLacks}

### Requirement: A refresh writes a party link again where it is

On `--refresh` the set SHALL write every party link the record holds again, in place, without removing it first. The link's cached name and e-mail address SHALL be read from the party again.

#### Scenario: an e-mail address the party gained
- **GIVEN** Marja Verbeek's link as chair, written before her person record had an e-mail address
- **WHEN** the set is refreshed
- **THEN** the link carries marja.verbeek@zuiddrecht.example

### Requirement: A fragment may give its objects timeline entries by named people

A fragment MAY declare `timelineEntries`. Each row SHALL name `object`, `kind`, `message`, `author` and `at`, and MAY give `fields` and `visibility`. The author SHALL be an account the set creates or adopts, and the kind SHALL be declared. On install the set SHALL write one entry per row, by that author, at that moment, with fields its kind accepts, and marked with the source `example-set:<app>/<key>`. A second install SHALL find it by that source and write nothing. Remove SHALL delete it.

#### Scenario: the case history
- **GIVEN** a row on case 710d44a4: kind status, "Zaak opgepakt", by Pieter Jansen, 4 okt 09:10
- **WHEN** the set is installed
- **THEN** the case's history lists it by Pieter on 4 okt, under its kind's chip
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTimelineEntriesTest::testAnEntryIsWrittenOnceByThePersonAndRemoved}

### Requirement: An install adopts the task or service account it declared when it already exists

An install SHALL point the record at an engine task that already holds a declared task's key instead of writing a second task with that key, and SHALL adopt a declared service account that already exists when the install creates it.

#### Scenario: the recorded task is gone but its key is held
- **GIVEN** an installed set whose recorded task uuid no longer exists, while an engine task holds the same task key
- **WHEN** the set is installed with `--refresh`
- **THEN** no second task is written, the record points at the task that holds the key, and the task is not reported missing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testARefreshAdoptsTheTaskThatHoldsTheKey and ExampleSetTasksWriteGoldenTest::testATaskThatHoldsTheKeyIsAdopted}

#### Scenario: the service account appeared before it was created
- **GIVEN** a declared service account the install does not see, which exists when it is created
- **WHEN** the set is installed
- **THEN** the account is reported adopted, nothing is dropped, and remove leaves the account
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAServiceAccountThatAppearedIsAdoptedNotDropped}

### Requirement: One install or removal of a set runs at a time

An install or a removal of an example set SHALL hold an exclusive lock on that set for its whole run, and SHALL release it when the run ends, whether or not the run succeeded. A run that finds the set held SHALL write nothing and SHALL say that another run holds the set.

#### Scenario: an install while another run holds the set
- **GIVEN** another run holds the set
- **WHEN** the set is installed
- **THEN** the install is refused with the reason that another install or removal is running, and no account, object or record entry is written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetOneRunAtATimeTest::testAnInstallWhileAnotherRunsWritesNothingAndSaysWhy and ExampleSetLockTest::testALockedSetIsRefused}

#### Scenario: an install lets go of the set
- **GIVEN** no other run holds the set
- **WHEN** the set is installed, and then installed again
- **THEN** the first run holds no lock after it ends, and the second run proceeds and writes nothing twice
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetOneRunAtATimeTest::testAnInstallLetsGoOfTheSetWhenItEnds}

#### Scenario: a removal while another run holds the set
- **GIVEN** an installed set that another run holds
- **WHEN** the set is removed
- **THEN** nothing is removed, the record stays as it was, and the removal names the other run as the reason
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetOneRunAtATimeTest::testARemovalWhileAnInstallRunsRemovesNothing}

#### Scenario: other sets are not held up
- **GIVEN** another run holds a different set
- **WHEN** this set is installed
- **THEN** the install proceeds
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetOneRunAtATimeTest::testOtherSetsAreNotHeldUp}

### Requirement: A refresh updates a held flow to its declaration

A refresh SHALL update a flow the record holds where it is, keeping its uuid, to the fields the set declares. It SHALL publish the flow again only when a declared field changed, SHALL leave the flow switched on or off as it is, and SHALL keep its runs. A held flow that no longer exists SHALL be written again.

#### Scenario: a changed declaration
- **GIVEN** an installed example flow
- **WHEN** the set is refreshed with the flow's steps in new places
- **THEN** the flow has the same uuid, the new places and a new published version
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testARefreshUpdatesAHeldFlowWhereItIs}

#### Scenario: the held flow is already published
- **GIVEN** an installed example flow whose current version is published, by nobody in particular
- **WHEN** the set is refreshed with a changed declaration
- **THEN** the changed flow is published as the next version, and the refresh does not refuse it as "Only a draft version can be published"
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by FlowShippedUpdatePublishTest::testAChangedShippedGraphIsPublishedAsTheNextVersion and ExampleSetFlowsBehaviourTest::testUpdateWithAChangeSavesAndPublishesTheShippedUpdate}

#### Scenario: an unchanged declaration
- **WHEN** the set is refreshed and the flow's declaration did not change
- **THEN** no new version is published
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsBehaviourTest::testUpdateWithoutChangesTouchesNothingAndKeepsRunBookkeeping and ExampleSetFlowsTest::testARefreshUpdatesAHeldFlowWhereItIs}

### Requirement: A fragment may link mail to its objects

A fragment MAY declare `emailLinks`. Each row SHALL name `object`, `subject` and either `messageId` or both `mailAccountId` and `mailMessageId`. It MAY give `sender`, `mailDate` and `linkedBy`; `linkedBy` SHALL be an account the set creates or adopts. On install the set SHALL write one email link per row, on the object's register and schema, marked with the source `example-set:<app>/<key>`. A second install SHALL write nothing new. Remove SHALL delete the link.

#### Scenario: the subsidy mail on Buurtvereniging Oost
- **GIVEN** a row on Buurtvereniging Oost: "Subsidieformulier en de lijst met documenten gestuurd.", from Fatma Yildiz's address, 6 okt 16:05, linked by Fatma
- **WHEN** the set is installed
- **THEN** the organisation's linked emails list it, and pipelinq's activity shows it as "e-mail, gekoppeld"
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetEmailLinksTest::testALinkIsWrittenOnceAndRemoved}

### Requirement: A refresh writes only an object whose values differ

On `--refresh` a kept object SHALL be written only when the update the refresh would send, after the schema's write rules, differs from the stored row in at least one field. An object whose every sent field already holds the value it would be sent SHALL NOT be updated, so no audit-trail row and no background job is made for it. The comparison SHALL be made against the stored row, so a value changed on the instance since an earlier refresh SHALL be written back. The report SHALL count such an object as `unchanged` for its type; an object that is written SHALL be counted as `refreshed` as before.

#### Scenario: A second refresh on the same day
- **GIVEN** a set refreshed on 14 October
- **WHEN** the set is refreshed again on 14 October and nothing on the instance changed
- **THEN** no kept object SHALL be updated, and every kept object SHALL be counted as `unchanged`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRefreshSkipsUnchangedTest::testASameDayRefreshWritesNothing}

#### Scenario: A declared date moves on a later day
- **GIVEN** a kept object with `reported` declared as `{{date:-1}}`, installed on 13 October
- **WHEN** the set is refreshed on 16 October
- **THEN** the object SHALL be written with `reported` 15 October and counted as `refreshed`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRefreshSkipsUnchangedTest::testAMovedDateIsStillWritten}

#### Scenario: A value changed on the instance
- **GIVEN** a kept object whose `title` an editor changed after the last refresh
- **WHEN** the set is refreshed on the same day
- **THEN** the object SHALL be written with its declared `title`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetRefreshSkipsUnchangedTest::testAnInstanceEditIsWrittenBack}

### Requirement: A fragment may give a task its requester and expiry

A fragment's task MAY declare `requester` and `expiresAt`. The check SHALL refuse a `requester` that is not an account the set creates or adopts, an `expiresAt` that is not a date or does not resolve, and an `expiresAt` before the task's `dueAt`. Install SHALL write both to the task.

#### Scenario: A hearing task asked for by a colleague
- **GIVEN** a fragment declares task "Hoorzitting inplannen" with `requester` `{{cast:anouk.uid}}` and `expiresAt` `{{datetime:9 17:00}}`
- **WHEN** the set is installed
- **THEN** the task SHALL name Anouk as its requester and expire nine days after the install day at 17:00
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testATaskKeepsItsRequesterAndExpiry}

#### Scenario: A requester the set does not know
- **GIVEN** a fragment's task declares `requester` `{{cast:nobody.uid}}` or an account the set does not create or adopt
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the task and write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testACheckRefusesAFaultyTaskAndWritesNothing}

### Requirement: A fragment's flow may quote its own uuid

Inside a fragment's flow, `{{flow:self.uuid}}` and its alias `{{flow:self}}` SHALL fill to the uuid the flow is written with, so a step can stamp it on what it makes later (a case's `handoffSource: planned-series:<uuid>`). A refresh SHALL keep the same uuid, so it counts as no change. Outside a flow the token names no flow and SHALL be refused like any unresolvable placeholder.

#### Scenario: A yearly series stamps its cases
- **GIVEN** a fragment's flow whose case-opening step sets `handoffSource` to `planned-series:{{flow:self.uuid}}`
- **WHEN** the set is installed
- **THEN** that step SHALL carry `planned-series:` followed by the flow's own uuid
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testAFlowQuotesItsOwnUuid}

### Requirement: A fragment's flow may carry the templates it fills when it runs

A flow step reads its item through templates such as `{{ assignee }}`, which the set cannot fill and so would refuse. Inside a fragment's flow, `{{runtime:<expression>}}` SHALL fill to the flow template `{{ <expression> }}`, which the flow then fills per item when it runs. Outside a flow, and with an empty expression, the token SHALL be refused like any unresolvable placeholder.

#### Scenario: A reminder to the handler
- **GIVEN** a fragment's flow whose notification step has recipients `["{{runtime:assignee}}"]`
- **WHEN** the set is installed
- **THEN** that step SHALL carry recipients `["{{ assignee }}"]`, and the flow SHALL pass the publish gate
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testARuntimePlaceholderFillsOnlyInAFlow}

#### Scenario: Outside a flow
- **GIVEN** an object of a fragment with a field `{{runtime:assignee}}`
- **WHEN** the set is checked
- **THEN** the set SHALL be refused with `cannot resolve {{runtime:assignee}}`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testARuntimePlaceholderFillsOnlyInAFlow}

### Requirement: A fragment's flow may name its application and be switched on

A fragment's flow MAY declare `applicationSlug` (text) and `enabled` (true or false, default false). Install SHALL write the slug on the flow, publish the flow, and only then switch it on when `enabled` is true. The check SHALL refuse an `enabled` or `publish` that is not true or false, an `applicationSlug` that is not text, and a flow that is switched on but not published. A refresh SHALL leave a held flow on or off as it is.

#### Scenario: A planned quarterly follow-up
- **GIVEN** a fragment declares a schedule flow with `applicationSlug` `dossiq-planned-follow-up` and `enabled` true
- **WHEN** the set is installed
- **THEN** the flow SHALL carry that slug, be published, and be switched on, and it SHALL first run at its next cron date, not at install
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowsTest::testAFlowMayNameItsApplicationAndBeSwitchedOn}

### Requirement: A fragment's task may carry the moment it was created

A fragment's task MAY declare `createdAt`. The check SHALL refuse a `createdAt` that is not a date or lies in the future, and a `claimedAt` or `completedAt` before it. Install SHALL write the task with that moment as its creation, and its create audit entry with the same moment, since the audit cannot be changed afterwards. A task created over HTTP SHALL NOT name its creation moment.

#### Scenario: A hearing task made two days before the install day
- **GIVEN** a fragment declares task "Hoorzitting inplannen" with `createdAt` `{{datetime:-2 16:20}}` and `claimedAt` `{{datetime:-1 09:05}}`
- **WHEN** the set is installed
- **THEN** the task SHALL read as created two days before the install day at 16:20, and its history SHALL list the create entry before the claim
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testATaskIsWrittenWithTheMomentItWasCreated}

#### Scenario: A claim before the task existed
- **GIVEN** a fragment's task declares a `claimedAt` that lies before its `createdAt`
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the task and write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTasksTest::testACheckRefusesAFaultyTaskAndWritesNothing and ExampleSetTaskDatesTest::testClaimedBeforeCreatedIsRefused}

### Requirement: The record lets go of a held entry the set no longer declares

When a fragment is installed, the record SHALL let go of every change and every engine row (task, view, watcher, party, note, read state, flow and the other parts) of that fragment's app that the fragment no longer declares. The proof and remove SHALL leave what such an entry wrote alone, and the install report SHALL name each entry under "Left as it is". An entry of an app whose fragment is not in the plan SHALL stay in the record.

#### Scenario: A change moved into the object's declaration
- **GIVEN** a held change that set a ticket's `slaDeadline`, and a fragment that no longer declares that change
- **WHEN** the ticket's deadline now holds another value and the set is refreshed
- **THEN** the install reports nothing lost, names the change as left, and remove does not put the old deadline back
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGoneDeclarationsTest::testAChangeTheSetNoLongerDeclaresIsLetGo}

#### Scenario: A read state replaced by another one
- **GIVEN** a held read state that the fragment no longer declares, and that is gone from the instance
- **WHEN** the set is installed
- **THEN** the install does not report it missing, and names it as left
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGoneDeclarationsTest::testAReadStateTheSetNoLongerDeclaresIsLetGo}

#### Scenario: An app outside the plan
- **GIVEN** a held change of an app whose fragment is not in the plan
- **WHEN** the set is installed
- **THEN** the record keeps the change and the report names nothing as left
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGoneDeclarationsTest::testAnEntryOfAnAppOutsideThePlanIsKept}

### Requirement: A field that reads back null is not set

A held change SHALL count a field that reads back as null as not set, the same as a field the object did not have. On `--refresh`, a held change whose field was not set before it wrote it, and reads back as null, SHALL write the field again.

#### Scenario: A field the schema gained after the change wrote it
- **GIVEN** a held change that wrote `contactRef` where the contract had none
- **WHEN** `contactRef` reads back as null and the set is refreshed
- **THEN** `contactRef` is written again, and the change reports refreshed
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGoneDeclarationsTest::testARefreshWritesAgainAFieldThatReadsBackNull}

### Requirement: An organisation the set made gains the quota it declares later

When the set finds an organisation by its slug, and the record holds that organisation as one the set created, the loader SHALL write each declared quota field (storage, requests, bandwidth, users, objects, objectsSchema) the organisation holds none of. It SHALL NOT change a quota field the organisation holds. An organisation the set did not create SHALL NOT be written. A quota write that fails SHALL be reported as a refusal for that organisation.

#### Scenario: A tenant made before its quota was declared
- **GIVEN** the record holds Waterland as created by the set, and Waterland has no object or user quota
- **WHEN** the set declares `quota { users: 50, objects: 5000, objectsSchema: case }` and is installed again
- **THEN** Waterland holds a user quota of 50, an object quota of 5000 and the object quota schema `case`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstanceTest::testAnOrganisationTheSetMadeGainsItsDeclaredQuota and ExampleSetInstanceBehaviourTest::testEnsureFillsMissingQuotaOfAnOrganisationTheSetMade}

#### Scenario: A quota somebody set stays
- **GIVEN** the record holds Waterland as created by the set, and Waterland has a user quota of 80
- **WHEN** the set declares a user quota of 50
- **THEN** Waterland keeps a user quota of 80
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstanceTest::testAnOrganisationTheSetMadeGainsItsDeclaredQuota}

#### Scenario: An organisation the set did not make
- **GIVEN** an organisation with the declared slug that the record does not hold as created
- **WHEN** the set is installed
- **THEN** its quota is not written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstanceTest::testAnOrganisationTheSetDidNotMakeKeepsItsQuota}

### Requirement: An example set's writes are caused as an import of that set

Every object write an example set install or refresh makes SHALL be recorded with the write cause `import` and the run `example-set:<set>`. An audit row the set declares itself SHALL keep the cause and run it declares. When the run ends, the cause SHALL be what it was before.

#### Scenario: The daily refresh moves a case type's relative dates
- GIVEN the Zuiddrecht set declares a case type with `validFrom` `{{date:-12}}`
- WHEN the daily refresh rewrites it the next day
- THEN the audit row of that update has cause `import` and run `example-set:zuiddrecht`
- AND the seeded row "Version 4 published" by Lars de Koning keeps its own run
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testEveryWriteOfAnInstallAndARefreshIsCausedByTheSet and ExampleSetAuditEntriesTest::testAnEntryIsWrittenOnceByThePersonAndKept}

### Requirement: A fragment's flow may carry a run that waits on a task

A fragment's flow MAY declare, besides finished runs, a waiting run: `status` `suspended`, a `key`, and a `node` that is an `openregister.user-task` step of that flow. Install SHALL write it as the user-task step leaves a live wait: parked on that step with one item, its resume slot empty until a task of the same fragment names it. The flow's record entry SHALL carry the run's uuid under its key, so a task quotes it as `{{flow:<flow>.runs.<run>}}`. The check SHALL refuse a waiting run on any other step type, a waiting run without a key, and a waiting run that no task in its fragment names.

#### Scenario: A hearing step waits on its task
- **GIVEN** a fragment declares the bezwaar flow with a waiting run `wacht` on the user-task step `hoorzitting`, and a task with `runUuid` `{{flow:bezwaar.runs.wacht}}` and `nodeId` `hoorzitting`
- **WHEN** the set is installed
- **THEN** the run SHALL be `suspended` with a token on `hoorzitting`, its slot SHALL hold the task's uuid, its heartbeat SHALL be set, and the task SHALL carry the run's uuid and the step
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowRunsTest::testAWaitingRunIsWrittenAsALiveWaitAndItsTaskFillsTheSlot}

#### Scenario: A waiting run no task names
- **GIVEN** a fragment's flow declares a waiting run and no task of the fragment quotes it
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the run and write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowRunsTest::testACheckRefusesAFaultyWaitAndWritesNothing and ExampleSetFlowRunsUnitTest::testAWaitingRunNoTaskNamesIsRefusedWithItsFile}

#### Scenario: A waiting run on a step that is not a user task
- **GIVEN** a fragment's flow declares a waiting run on a step of type `dossiq.askPerson`
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the run and write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowRunsTest::testACheckRefusesAFaultyWaitAndWritesNothing and ExampleSetFlowRunCheckTest::testASuspendedRunMustWaitOnAUserTaskStep}

### Requirement: A fragment's task may name the run it waits in and carry its claim

A fragment's task MAY declare `runUuid` and `nodeId`, always together, where `nodeId` is the step its run waits on. A task MAY declare `claimedBy`, the task's assignee, and `claimedAt`, a date that is not in the future. Install SHALL write one `claim` entry in the task's audit by `claimedBy` at `claimedAt`, after the `create` entry.

#### Scenario: A claimed task reads as picked up
- **GIVEN** a fragment's task assigned to Pieter declares `claimedBy` Pieter and `claimedAt` yesterday at 09:05
- **WHEN** the set is installed
- **THEN** the task's audit SHALL hold a `claim` entry by Pieter dated yesterday at 09:05
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetTaskClaimTest::testClaimedTaskWritesAuditEntry and ExampleSetFlowRunsTest::testAWaitingRunIsWrittenAsALiveWaitAndItsTaskFillsTheSlot}

#### Scenario: A task names a run and no step
- **GIVEN** a fragment's task declares `runUuid` and no `nodeId`
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the task and write nothing
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFlowRunsTest::testACheckRefusesAFaultyWaitAndWritesNothing}

### Requirement: An object may be a draft of a portal subject

An object's `data` MAY declare `@self` with exactly two keys: `status` with the value `draft`, and an `owner` of the form `<scope>:<reference>`, placeholders allowed. Install SHALL write such an object in status `draft`, owned by that owner. The check SHALL refuse any other `@self` key, any other status, and an owner that a scoped draft owner may not have. Nothing SHALL be written when the check refuses. The `@self` declaration SHALL NOT be validated against the object's schema.

#### Scenario: Sanne's saved Woo request
- **GIVEN** portaliq's fragment declares a Woo request case with `@self: {status: draft, owner: "portal:{{cast:sanne.uid}}"}`
- **WHEN** the set is installed
- **THEN** the case SHALL exist in status `draft`, owned by `portal:sanne.devries`, so the portal offers Sanne to continue it
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetStoreTest::testADraftIsWrittenInStatusDraftForItsScopedOwner}

#### Scenario: A published object cannot be declared this way
- **GIVEN** an object with `@self: {status: "published"}`
- **WHEN** the set is checked
- **THEN** the check SHALL refuse it and nothing SHALL be written
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetStoreTest::testAFaultyDraftDeclarationIsRefusedAndNothingIsWritten and ExampleSetDraftSplitTest::testAStatusOtherThanDraftIsRefused}

### Requirement: An integer app config entry may be a floor

An app config entry with `type: int` MAY carry `atLeast: true`. Install SHALL write the value only when the key is missing or holds a lower integer, and SHALL leave a key at or above the value as it is. The install's read-back SHALL report the entry lost only when the key holds less than the value. Remove SHALL leave a key that no longer holds the written value. `atLeast` on an entry that is generated or not of type `int` SHALL refuse the set.

#### Scenario: A counter below the floor is raised
- **GIVEN** an app's integer key `counter` holding 7, and an entry `{key: counter, value: "423", type: int, atLeast: true}`
- **WHEN** the set is installed
- **THEN** the key SHALL hold 423 and the install SHALL be ok
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testALowerCounterIsRaisedToTheFloor}

#### Scenario: A counter above the floor is never lowered
- **GIVEN** the key `counter` holding 450
- **WHEN** the set is installed
- **THEN** the key SHALL still hold 450 and the entry SHALL be reported kept
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testAHigherCounterIsNeverLowered}

#### Scenario: A counter the app moved on is not lost, and survives remove
- **GIVEN** an installed set whose floor raised `counter` to 423, after which the app moved it to 431
- **WHEN** the install's read-back runs, and later the set is removed
- **THEN** nothing SHALL be reported lost, and `counter` SHALL still hold 431 after remove
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testACounterTheAppMovedOnIsNotLost and ExampleSetAppConfigAtLeastTest::testRemoveLeavesACounterTheAppMovedOn}

#### Scenario: A counter that fell below the floor is lost
- **GIVEN** an installed floor of 423 and the key now holding 12
- **WHEN** the install's read-back runs
- **THEN** the entry SHALL be reported lost
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testACounterBelowTheFloorIsLost}

#### Scenario: Only a written integer can be a floor
- **GIVEN** an entry with `atLeast: true` that is generated or of type `string`
- **WHEN** the set is gathered
- **THEN** the set SHALL be refused, naming `atLeast`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testAFloorMustBeAWrittenInteger and ExampleSetAppConfigAtLeastTest::testAGeneratedValueCannotBeAFloor}

### Requirement: A recorded app config entry follows a floor declared later

When a fragment declares an app config entry with `atLeast` and the install record already holds that entry without `atLeast`, or with a lower value, install SHALL raise the key to the declared value when the key holds less, and SHALL leave a key at or above it as it is. The record's entry SHALL take the declared value and `atLeast`, and SHALL keep what the key held before the set, so the read-back uses the floor and remove still puts back the original value.

#### Scenario: A plain recorded counter becomes a floor
- **GIVEN** a counter that held 7 before the set, a record entry written as a plain 402, and the key now at 404
- **WHEN** the set, which now declares the counter as a floor of 423, is installed
- **THEN** the key SHALL hold 423, the report SHALL say `raised`, and nothing SHALL be reported lost
- **AND** once the app moves the key to 431, the read-back SHALL report nothing lost
- **AND** when the key holds 423 and the set is removed, the key SHALL hold 7 again
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testARecordedPlainEntryBecomesAFloor}

#### Scenario: A lower recorded floor is raised
- **GIVEN** a record entry for a floor of 400
- **WHEN** the set declares a floor of 423 and is installed
- **THEN** the key SHALL hold 423 and the report SHALL say `raised`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testARecordedLowerFloorIsRaised}

#### Scenario: A key above the floor keeps its value
- **GIVEN** a record entry written as a plain 402, and the key now at 450
- **WHEN** the set declares a floor of 423 and is installed
- **THEN** the key SHALL still hold 450 and nothing SHALL be reported lost
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAppConfigAtLeastTest::testARecordedEntryAboveTheFloorKeepsItsValue}

### Requirement: A cast value may hold a day relative to the install day

A value that is exactly one `{{cast:key.path}}` placeholder MUST have the placeholders inside the quoted value filled,
in lists and maps at any depth. A placeholder inside a quoted cast value that quotes the cast again MUST stay as
written and MUST be reported as a gap.

#### Scenario: an officer list copied from the cast carries real dates
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testFillsEveryForm}

- GIVEN a cast organisation `firm` whose `officers` holds `{"name": "Sanne", "since": "{{date:-21}}"}`
- AND the install day is 2026-10-13
- WHEN a fragment declares `"officers": "{{cast:firm.officers}}"`
- THEN the object's `officers` is `[{"name": "Sanne", "since": "2026-09-22"}]`
- AND no gap is reported

#### Scenario: a cast value that quotes the cast is a gap
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetValuesTest::testACastValueNeverQuotesTheCast}

- GIVEN a cast entry whose `loop` holds `["{{cast:sanne.bsn}}"]`
- WHEN a fragment declares `"{{cast:firm.loop}}"`
- THEN the value is `["{{cast:sanne.bsn}}"]` as written
- AND `{{cast:sanne.bsn}}` is reported as a gap

### Requirement: An app hears that a set was installed (REQ-EXS-025)

A set writes its rows inside a system operation, so no object lifecycle event is dispatched for
them and an app that keeps derived state beside its objects (per-object grants, audit anchors,
projections) never hears of them. Once an install has finished, OpenRegister SHALL dispatch one
`ExampleSetInstalledEvent` carrying the set's name, the apps whose fragments it wrote and whether
the install proved complete. A refused install wrote nothing and SHALL NOT be announced. A
listener that fails SHALL NOT fail the install.

#### Scenario: An app brings its derived state up to date after a set
- **GIVEN** an app that shares a case's private records with the people on the case when its own writers create them
- **WHEN** a set that wrote such records through OpenRegister finishes installing
- **THEN** the app SHALL receive `ExampleSetInstalledEvent` naming the set and itself among the apps
- **AND** it MAY reconcile its derived state once for the whole set
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAFinishedInstallIsAnnouncedOnceWithItsApps}

#### Scenario: A refused install is not announced
- **WHEN** an install is refused before it writes anything
- **THEN** no `ExampleSetInstalledEvent` SHALL be dispatched
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testALookupThatTwoRowsAnswerRefusesTheCheckAndWritesNothing}

### Requirement: The KvK cast places Groenwerk Van Dijk B.V. in Amersfoort

The `groenwerkbv` organisation of the `kvk` cast MUST have Veenbloemweg 5, 3812ZX Amersfoort as its address and as the
address of its main establishment, and Amersfoort as its statutory seat. The vof it continues MUST keep its own address.

#### Scenario: the mock KVK branch of the bv

- GIVEN the `kvk` example set is installed
- WHEN the KVK register is searched for vestigingsnummer 990000733101
- THEN its bezoekadres is Veenbloemweg 5, 3812ZX Amersfoort

#### Scenario: the vof keeps its address

- GIVEN the `kvk` example set is installed
- WHEN dossiq's company record for KVK number 90587214 is read
- THEN its address is Polderweg 5, 8021PD Zwolle
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; the vof's address in the cast is asserted by KvkCastTest::testTheVofKeepsItsOwnAddress}

### Requirement: The KVK set carries the BAG addresses of its registration story

The `kvk` set SHALL require the `bag` register as a mock register. It SHALL hold a
BAG nummeraanduiding, verblijfsobject and pand for Broodmarkt 12, 3811KX
Amersfoort; Zuidersingel 41, 3812KR Amersfoort; Kerkpad 7, 3814BC Amersfoort and
Korenmolenstraat 8, 3812PL Amersfoort. It SHALL hold at least two other
businesses with a branch whose bezoekadres is Broodmarkt 12, 3811KX.

#### Scenario: The bakery's address exists in the BAG
- **GIVEN** the `kvk` set is installed
- **WHEN** the BAG is searched for postcode 3811KX and huisnummer 12
- **THEN** exactly one nummeraanduiding SHALL be found, on Broodmarkt in Amersfoort
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by KvkCastTest::testTheSetCarriesTheBagAddressesAndTheirOtherBusinesses}

#### Scenario: Other businesses are registered at the bakery's address
- **GIVEN** the `kvk` set is installed
- **WHEN** the KVK branches are searched for an address with postcode 3811KX and huisnummer 12
- **THEN** at least two branches SHALL be found, none of them Bakkerij De Gouden Korst
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by KvkCastTest::testTheSetCarriesTheBagAddressesAndTheirOtherBusinesses}

### Requirement: The KvK team lead is in the reporting audience

The `ruud` person of the `kvk` cast MUST be a member of the group `controllers`, which the `kvk` cast declares, so that
fleet-wide reports such as dossiq's lead time metrics answer him.

#### Scenario: the team lead reads lead time per case type

- GIVEN the `kvk` example set is installed
- WHEN ruud.hofstede requests dossiq's `/api/doorlooptijd/metrics?period=1m`
- THEN the answer is 200, not 403
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; the cast half (ruud.hofstede in the group controllers, which names him its sub admin) is asserted by KvkCastTest::testTheTeamLeadIsInTheControllersGroup, the 200 of dossiq's metrics route is dossiq's own}

#### Scenario: an existing controllers group survives removal of the set
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetGroupNamesTest::testAnUnnamedExistingGroupGetsTheDeclaredName}

- GIVEN an instance that already has a group `controllers`
- WHEN the `kvk` example set is installed and then removed
- THEN the group `controllers` still exists

### Requirement: The kvk cast carries the team lines of board Team vandaag

The `kvk` example set SHALL give each staff member of team registratie the short line board kvk/LpTeamLead prints under
their name as `department`, and a display name without a title.

#### Scenario: Team vandaag lines
- **GIVEN** the gathered `kvk` set
- **THEN** Sanne Verhoeven reads "frontoffice · balie 2", Yusuf Demir "backoffice", Iris Brouwer "UBO-register",
  Petra Kwakman "handhaving", Lotte de Graaf "deponeringen", Noor El Idrissi "afscherming en privacy" and
  Thomas Akkerman "juridische zaken"
- **AND** no staff display name starts with "mr."
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by KvkCastTest::testTheCastCarriesTheTeamTodayLines}

### Requirement: A set's objects belong to the organisation named after the set

When the instance has an OpenRegister organisation whose slug is the set's id, an install MUST write every object
it creates for that organisation, so the object carries it. When the instance has no such organisation, the install
MUST write the object as before. Objects the install keeps or changes MUST keep their organisation.

#### Scenario: Sanne's case belongs to Gemeente Zuiddrecht
- GIVEN the set `zuiddrecht`, whose cast declares the organisation with slug `zuiddrecht`
- WHEN an administrator installs the set with occ
- THEN the case "Verlichting fietspad Lindelaan" carries the organisation `zuiddrecht`
- AND the Zuiddrecht portal lists it under Sanne's Mijn zaken
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetObjectsInTheSetOrganisationTest::testANewObjectIsWrittenForTheOrganisationNamedAfterTheSet}

#### Scenario: No organisation named after the set
- GIVEN an instance without an organisation whose slug is the set's id
- WHEN the set is installed
- THEN each object is written as before
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetObjectsInTheSetOrganisationTest::testWithoutThatOrganisationTheObjectIsWrittenAsBefore}

### Requirement: A value the store keeps in another form is kept

The install's read-back, and the remove's check that a change is still in place, SHALL count a value as kept when the store holds the same number, the same moment in another offset, or null for an empty text.

#### Scenario: A moment stored in UTC
- **GIVEN** a change sets `agendaPublishedAt` to `2026-09-15T09:00:00+02:00` and the store keeps `2026-09-15T07:00:00+00:00`
- **WHEN** the set is installed
- **THEN** the report SHALL NOT list the field as written but not kept
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetFragmentPartsTest::testAValueStoredInAnotherFormIsNotReportedLost}

### Requirement: A fragment may declare access links on its objects

A fragment MAY declare `accessLinks`. Each row SHALL name `key`, `object`, `createdBy` and `expiresAt`, and MAY give `capabilities` and `label`. `createdBy` SHALL be an account the set creates or adopts. Install SHALL mint the link through OpenRegister's access link service as that account and record it, without ever writing its anchor to the record or the report. A second install SHALL write nothing and SHALL report a held link that is gone or revoked as missing. Remove SHALL delete the links the record holds, and only those.

The check SHALL refuse a row with any other field, without an expiry, with an expiry before the install day, with a capability the link service does not accept, over an object the set does not write, or minted by an account the set does not create or adopt.

#### Scenario: Sanne's read-only link
- **GIVEN** a fragment declares a link on the Lindelaan Woo case for Sanne de Vries, read only, minted by Pieter Jansen, ending 29 days after the install day at 23:59
- **WHEN** the set is installed
- **THEN** OpenRegister SHALL hold one active access link on that case, created by Pieter, with that label, capability and expiry
- **AND** the record SHALL hold its id and uuid, not its anchor
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAccessLinksAndGrantsTest::testALinkIsMintedAsItsAccountAndRecordedWithoutItsAnchor}

#### Scenario: Removing the set removes its access links
- **GIVEN** the set was installed with one access link
- **WHEN** the set is removed
- **THEN** the link row SHALL be gone and the report SHALL count one removed access link
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAccessLinksAndGrantsTest::testRemoveDeletesExactlyTheHeldLinks}

### Requirement: A fragment may declare grants on its objects

A fragment MAY declare `grants`. Each row SHALL name `key`, `object`, `type` (`user` or `group`), `shareWith` and `sharedBy`, and MAY give `permissions`, `verbs`, `sharedAt` and `expiresAt`. `shareWith` SHALL be an account or group the set creates or adopts, and `sharedBy` an account the set creates or adopts. Install SHALL share the object's folder with that principal through OpenRegister's object sharing service, acting as `sharedBy`, with the declared share time and expiry, and SHALL record the share. When the sharing service refuses the account, the row SHALL be reported as not written with the refusal's reason. A second install SHALL write nothing and SHALL report a held share that is gone as missing. Remove SHALL delete the shares the record holds, and only those.

#### Scenario: Juridische zaken, shared by Pieter
- **GIVEN** a fragment declares a grant of the Lindelaan Woo case to the group Juridische zaken, shared by Pieter Jansen 11 days before the install day ("6 okt" on the board), ending 14 days after it
- **WHEN** the set is installed
- **THEN** the case's grants list SHALL hold a `shared` row for Juridische zaken with `sharedBy` Pieter Jansen, that share time and that expiry
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAccessLinksAndGrantsTest::testAGrantIsMadeAsItsAccountAndKeptRefreshedAndRemoved}

#### Scenario: An account that may not share
- **GIVEN** a grant declares `sharedBy` an account that neither owns the case nor holds `grant_manage`
- **WHEN** the set is installed
- **THEN** the row SHALL be reported as not written with the sharing service's reason, and the rest of the set SHALL be installed
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAccessLinksAndGrantsTest::testAGrantTheGuardRefusesIsReportedAndTheSetGoesOn}

### Requirement: A refresh makes the access links and grants of a set again

On `--refresh` the set SHALL delete every access link and grant the record holds and create it again from its declaration, so its dates follow the install day, and SHALL record the new ids. A change that quotes the link SHALL run after the new link is minted.

#### Scenario: A link revoked during a demonstration
- **GIVEN** the set's link for Sanne was revoked on the instance
- **WHEN** the set is refreshed
- **THEN** the case SHALL hold one active link for Sanne again, ending 29 days after the refresh day
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAccessLinksAndGrantsTest::testARefreshMintsTheLinkAgainFromTheRefreshDay}

### Requirement: A change may quote an access link of its fragment

A fragment's change MAY contain `{{accessLink:<key>.<field>}}` with the field `id`, `uuid` or `url`, where `<key>` is an access link the same fragment declares. The installer SHALL write a fragment's access links and grants after its objects and before its changes, and fill the placeholder from the minted link. The check SHALL accept the placeholder for a declared link before it is minted, and SHALL refuse the set when the key names no access link of the fragment.

#### Scenario: dossiq's link record names its link
- **GIVEN** a fragment declares Sanne's access link and a dossiq `caseShare` of type link, and a change that sets the share's `accessLinkId`, `accessLinkUuid` and `accessLinkUrl` from the link
- **WHEN** the set is installed
- **THEN** the Toegang card SHALL list "Link voor Sanne de Vries", and revoking it from the card SHALL revoke the minted link
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetAccessLinksAndGrantsTest::testAChangeQuotesTheMintedLink}

### Requirement: A date may be anchored to a quarter (REQ-EXS-026)

`{{date:q<±n><±d>}}` and `{{datetime:q<±n><±d> HH:MM}}` SHALL fill the day `d` days after the first day of the quarter `n` quarters from the quarter the install day falls in (`n` and `d` each carry their sign), so a set can place rows in "the last full quarter" whatever day it is installed. A weekday pin (`@<mon..sun>`, REQ-EXS-019) SHALL apply after the quarter day. A quarter without a signed day SHALL be malformed, and refused as REQ-EXS-002 refuses every placeholder that does not resolve.

#### Scenario: A row in the last full quarter
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php
- **GIVEN** an install on 2026-10-13
- **WHEN** a value is `{{date:q-1+14}}`
- **THEN** it SHALL be `2026-07-15`

### Requirement: OpenRegister ships the frankendesk cast

OpenRegister MUST ship the example set `frankendesk` with a cast, so that apps can add their fragments of it. Its
account ids MUST NOT clash with any other shipped set, every e-mail address MUST end in `.example`, and it MUST NOT
declare a BSN, KVK number or required register.

#### Scenario: the frankendesk cast gathers
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by FrankendeskCastTest::testTheCastGathers}

- GIVEN OpenRegister is enabled
- WHEN the set `frankendesk` is gathered
- THEN its cast holds the organisation `stadtfreiburg` with identifier `ORG-2026-0087`
- AND its contact `mathilde` has no account

#### Scenario: the set shares an instance with kvk and zuiddrecht
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by FrankendeskCastTest::testNoAccountIdClashesWithTheOtherSets}

- GIVEN the casts of `kvk` and `zuiddrecht`
- WHEN the account ids of `frankendesk` are compared with them
- THEN no id is shared

### Requirement: The frankendesk cast carries the case handlers of the case list

The cast MUST hold, next to Inês Carvalho, the colleagues who handle the other cases of the case list (board
DqCases): Piotr Rutkowski, Nadia Amrani and Anneli Koskinen, each with an account, so that a fragment can make them
the handler of a case and the list shows their name.

#### Scenario: the case handlers have accounts

- GIVEN the set `frankendesk` is gathered
- WHEN its people with an account are listed
- THEN they are `ines`, `jonas`, `sofia`, `piotr`, `nadia` and `anneli`, followed by the later colleagues `lukas`,
  `matteo` and `noor`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by FrankendeskCastTest::testTheCastGathers}

### Requirement: The Wilgenboom set takes its school from learniq's po set

OpenRegister SHALL ship a set `wilgenboom` ("Basisschool De Wilgenboom", Europe/Amsterdam) whose cast is empty: the school's accounts, groups and pupils come from learniq's po set, which is loaded first, so the set SHALL create and take over no account. Other apps add their part in their own `lib/Settings/example-sets/wilgenboom.json` and name the school's people by their account ids.

#### Scenario: The set gathers without accounts
- **GIVEN** OpenRegister and portaliq are enabled, each shipping a wilgenboom file, and learniq is not
- **WHEN** the set is gathered
- **THEN** its cast SHALL hold no entries, the fragments SHALL be openregister then portaliq, and learniq SHALL be named as skipped
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove; asserted by ExampleSetCatalogueTest::testTheShippedWilgenboomSetCreatesNoAccounts}

### Requirement: An administrator can run an example set over HTTP

OpenRegister SHALL serve admin-only routes that list the example sets, check one, install one (with an optional list of adopted account ids and an optional refresh) and remove one. A check, install or removal SHALL run in a background job, not in the admin's request, and its state SHALL be readable at `GET /api/example-sets/{set}/run`.

#### Scenario: an admin installs a set from the browser

- **GIVEN** an admin and an instance where set `zuiddrecht` is not loaded
- **WHEN** the admin posts `POST /api/example-sets/zuiddrecht/install`
- **THEN** the response is 202 with the run state `queued`
- **AND** after the background job ran, `GET /api/example-sets/zuiddrecht/run` reports `done` with the install report
- @e2e exclude {needs a cron run between the two calls; covered by ExampleSetAdminServiceTest and ExampleSetControllerTest}

#### Scenario: a non-admin is refused

- **GIVEN** a signed-in user who is not an admin
- **WHEN** they post `POST /api/example-sets/zuiddrecht/install`
- **THEN** Nextcloud refuses the request before any run is queued
- @e2e exclude {AuthorizedAdminSetting is Nextcloud's own middleware}

### Requirement: One run of a set at a time over HTTP

A second check, install or removal of a set SHALL be refused with 409 while a run of that set is queued or running, or while another process holds the set's lock. The refused request SHALL queue nothing.

#### Scenario: two admins load the same set

- **GIVEN** an install of `conduction` is queued
- **WHEN** another admin posts `POST /api/example-sets/conduction/install`
- **THEN** the response is 409 and names the run that holds the set
- @e2e exclude {needs two concurrent requests against one queued job; covered by ExampleSetControllerTest}

### Requirement: New passwords are shown once

The passwords an install made for new accounts SHALL be stored encrypted with Nextcloud's ICrypto, SHALL be returned by the first status read after the run, and SHALL be deleted by that read.

#### Scenario: the wizard reads the result

- **GIVEN** an install that created two accounts has finished
- **WHEN** the wizard reads `GET /api/example-sets/conduction/run` twice
- **THEN** the first response carries both passwords
- **AND** the second response carries none
- @e2e exclude {covered by ExampleSetAdminServiceTest}

### Requirement: OpenRegister's own wizard loads example sets

OpenRegister's first-time setup wizard SHALL offer an optional example-set step that lists the sets of the enabled apps by name. The step's load action SHALL take a list of sets (`sets`) or one set (`set`), queue a check for each when `dryRun` is true and an install otherwise, and answer 409 while a run of any posted set is queued or running. A remove action SHALL queue a removal per posted set. Loading or skipping SHALL answer the step, so the wizard does not reopen for it.

#### Scenario: the admin checks, then loads two sets

- **GIVEN** an admin in the setup wizard on an instance with sets `kvk` and `zuidwaard`
- **WHEN** the step posts `POST /api/setup/action/load-example-set` with `{ sets: ["kvk", "zuidwaard"], dryRun: true }`
- **THEN** a check of each set is queued and the answer is 202 with one message per set
- **AND** posting the same list without `dryRun` queues an install of each set and records the step as answered
- @e2e exclude {needs a cron run per queued set; covered by SetupControllerTest}

#### Scenario: the admin removes a loaded set

- **GIVEN** set `voorbeeldzaken` is loaded
- **WHEN** the step posts `POST /api/setup/action/remove-example-set` with `{ sets: ["voorbeeldzaken"] }`
- **THEN** a removal of that set is queued and the answer is 202
- @e2e exclude {needs a cron run; covered by SetupControllerTest}

### Requirement: Other apps use the same service in-process

`ExampleSetAdminServiceInterface` SHALL be resolvable from the server container, so another app's setup controller can list, start and poll a run without an HTTP round trip.

#### Scenario: decidiq's wizard starts an install

- **GIVEN** OpenRegister is enabled
- **WHEN** another app resolves `OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface` and calls `start('install', 'zuiddrecht')`
- **THEN** the run is queued exactly as the HTTP route queues it
- @e2e exclude {in-process PHP contract; covered by ExampleSetAdminServiceTest}

### Requirement: The occ commands share the admin runs

The occ install (also with `--check`) and remove commands SHALL ask `ExampleSetAdminServiceInterface::activeRun()` first and SHALL exit 1, writing nothing, while a run of the same set is queued or running over HTTP. The list command SHALL show such a run next to its set.

#### Scenario: a shell install while the wizard's install is queued

- **GIVEN** an admin started an install of `zuiddrecht` from the wizard and it is still queued
- **WHEN** someone runs `occ openregister:example-set:install zuiddrecht`
- **THEN** the command prints that an install of `zuiddrecht` is queued from the web and exits 1
- **AND** the queued run is the only install of the set
- @e2e exclude {occ command; covered by ExampleSetCommandsAdminBusyTest}

#### Scenario: the list shows a web run

- **GIVEN** a removal of `kvk` is running over HTTP
- **WHEN** someone runs `occ openregister:example-set:list`
- **THEN** the `kvk` line ends its state with `remove running from the web`
- @e2e exclude {occ command; covered by ExampleSetCommandsAdminBusyTest}

### Requirement: A date may be anchored to a month (REQ-EXS-027)

`{{date:m<±n><±d>}}` and `{{datetime:m<±n><±d> HH:MM}}` SHALL fill the day `d` days after the first day of the month `n` months from the month the install day falls in (`n` and `d` each carry their sign). A weekday pin (`@<mon..sun>`) SHALL apply after the month day. A month without a signed day SHALL be malformed and refused as REQ-EXS-002 refuses every placeholder that does not resolve.

#### Scenario: A row in each of the last twelve months
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php

- **GIVEN** an example set with twelve rows dated `{{date:m-1+14}}` to `{{date:m-12+14}}`
- **WHEN** it is installed on 13 October 2026
- **THEN** the rows are dated 15 September 2026 back to 15 October 2025, one in each calendar month

#### Scenario: A month without a day
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php

- **GIVEN** an example set with a value `{{date:m-1}}`
- **WHEN** it is installed
- **THEN** the placeholder does not resolve and the set is refused

### Requirement: A placeholder may name a month (REQ-EXS-028)

`{{month:m<±n>}}` SHALL fill the month `n` months from the install day's month as `yyyy-mm`. A reference of another shape SHALL not resolve.

#### Scenario: The period of last month's invoice
@e2e exclude placeholder resolution has no UI; covered by tests/Unit/Service/ExampleSet/ExampleSetMomentBehaviourTest.php

- **GIVEN** an example set whose invoice has `periodId` `{{month:m-1}}`
- **WHEN** it is installed on 13 October 2026
- **THEN** the invoice's `periodId` is `2026-09`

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
