# register-descriptor-admin Specification

## Purpose
Make every app-declared register descriptor visible in one place — present or absent, current or behind — and let an administrator re-import one on demand and be told what happened. Seeding remains the job of the Repair steps ADR-005 assigns it to; this capability supplies the trigger and the visibility that decision left out.

## Requirements

### Requirement: The inventory lists every declaring app, including those whose register is absent

The system SHALL enumerate every app that declares a register descriptor and report a row for each, regardless of whether the register resolves. An app whose descriptor never landed SHALL appear, marked absent.

This is the requirement the capability exists for. An inventory that lists only registers that already resolve reproduces exactly the silence it was built to break: the absent register is invisible in both, and the reader cannot tell "this app declares nothing" from "this app's seed never ran".

#### Scenario: An app whose register was never imported

- **WHEN** an app declares a register descriptor and no register with that slug exists
- **THEN** the inventory includes a row for that app
- **AND** the row's state is `absent`
- **AND** the row reports the version the app currently ships
- **AND** the row reports no installed version
- @e2e exclude {inventory computation asserted in unit tests; asserted by phpunit:Service\RegisterDescriptorServiceTest::testAnAppWhoseRegisterNeverLandedIsReportedAbsent (one row, state absent, shippedVersion 1.3.0, installedVersion null) and ::testARowIsAttributedToTheAppThatDeclaresIt}

#### Scenario: An app whose register is present and current

- **WHEN** an app declares a descriptor and a register with that slug exists at the same version the app ships
- **THEN** the row's state is `current`
- **AND** the row reports the same value for installed and shipped version
- @e2e exclude {inventory computation asserted in unit tests; asserted by phpunit:Service\RegisterDescriptorServiceTest::testAMatchingVersionIsReportedCurrent (state current, installed equals shipped)}

#### Scenario: An app whose register is behind the shipped descriptor

- **WHEN** an app declares a descriptor at a version higher than the installed register's version
- **THEN** the row's state is `behind`
- **AND** the row reports both versions, so the reader can see the size of the gap
- @e2e exclude {inventory computation asserted in unit tests; asserted by phpunit:Service\RegisterDescriptorServiceTest::testAnOlderInstalledVersionIsReportedBehindNotAbsent (state behind, installed 1.3.0, shipped 1.4.0)}

#### Scenario: An app that declares no descriptor

- **WHEN** an app declares no register descriptor
- **THEN** the inventory omits it entirely rather than listing it as absent
- @e2e exclude {inventory computation asserted in unit tests; asserted by phpunit:Service\RegisterDescriptorServiceTest::testAnAppShippingNoDescriptorIsOmittedNotListedAbsent (empty inventory)}

### Requirement: The inventory distinguishes absent from behind from current

The system SHALL report the three states as distinct values and SHALL NOT collapse them into a single boolean.

An `absent` register and a `behind` register need different actions from an administrator and carry different risk: absent means a code path is dead, behind means it is running against an older contract. A capability that reports only "needs attention" forces the reader back to the diagnosis this one exists to replace.

#### Scenario: The three states are separately addressable

- **WHEN** the inventory contains one register in each state
- **THEN** each row carries its own state value
- **AND** a consumer can select rows by state without inspecting version strings
- @e2e exclude {inventory computation asserted in unit tests; asserted by phpunit:Service\RegisterDescriptorServiceTest::testEachOfThreeRegistersCarriesItsOwnState (three registers, one absent, one current, one behind; each selected by its state field alone)}

### Requirement: Re-import bypasses the version gate

The system SHALL re-import a descriptor with the version comparison forced, so that a descriptor whose shipped version equals the installed version is still written.

Without forcing, the import short-circuits whenever the shipped version is not greater than the installed one. That is the precise condition under which an administrator presses the button — a register that is absent or that failed to write while the version counter says it is current — so an unforced re-import would be a no-op in every case that motivates the action.

#### Scenario: Re-importing a register whose versions already match

- **WHEN** an administrator re-imports a descriptor whose shipped version equals the installed version
- **THEN** the descriptor is written
- **AND** the outcome reports that it was imported, not that it was skipped
- @e2e exclude {re-import outcome asserted in unit tests; asserted by phpunit:Service\RegisterDescriptorServiceTest::testReimportForcesPastTheVersionGate (importFromApp called once with force at the equal version 1.3.0, outcome imported)}

#### Scenario: Re-importing an absent register

- **WHEN** an administrator re-imports a descriptor for a register that does not exist
- **THEN** the register is created
- **AND** a subsequent inventory reports the row as `current`

### Requirement: Re-import reports its outcome

The system SHALL report the result of a re-import as one of imported, unchanged, or failed, and SHALL include the reason when it failed.

The Repair steps this capability complements are documented to never throw — a failure logs a warning and leaves the instance looking healthy. That is a defensible trade at boot, where the alternative is an app that will not install. It is not defensible for an action an administrator just took: an operation that reports nothing is indistinguishable from one that did nothing, which is the state this capability exists to end.

#### Scenario: The import fails

- **WHEN** a re-import fails
- **THEN** the response reports the failure
- **AND** the response includes the reason
- **AND** the failure does not leave the panel reporting the register as current

#### Scenario: The import succeeds

- **WHEN** a re-import succeeds
- **THEN** the response reports success
- **AND** a subsequent read of the inventory reflects the new installed version

### Requirement: Re-importing a base schema does not disturb schemas that extend it

The system SHALL preserve extending schemas across a forced re-import of the schema they extend.

An extension refers to its base — `allOf` holds schema ids, uuids or slugs, not copied definitions — so updating the base row leaves the extension resolving against the new base. This requirement pins that property rather than assuming it: were an extension ever materialised as a copy at import time, a re-import would silently revert somebody's customisation, and it would revert it through the very button offered as a repair.

#### Scenario: A customised extension survives a forced re-import of its base

- **WHEN** a schema extends a base schema shipped by an app
- **AND** an administrator forces a re-import of that app's descriptor
- **THEN** the extending schema still exists
- **AND** its own properties are unchanged
- **AND** it still resolves against the base
- @e2e exclude covered by tests/Unit/Service/Configuration/ImportHandlerReimportKeepsExtensionTest.php::testAForcedReimportOfTheBaseLeavesItsExtensionAlone (phpunit), which runs the forced schema import the descriptor re-import runs over a table holding the base and an administrator's extension, and asserts the extension is never written, keeps its own properties and still names the base by an id the re-import updated in place

### Requirement: Only administrators may read the inventory or re-import

The system SHALL restrict both the inventory and the re-import action to administrators.

The inventory names every app installed on the instance and the state of its data model, and the action rewrites schema definitions instance-wide.

#### Scenario: A non-administrator requests the inventory

- **WHEN** a signed-in non-administrator requests the inventory
- **THEN** the request is refused
- @e2e exclude {an admin API refusal asserted in unit tests; asserted by phpunit:Controller\RegisterDescriptorControllerTest::testANonAdministratorIsRefusedTheInventory (403, inventory never computed)}

#### Scenario: A non-administrator attempts a re-import

- **WHEN** a signed-in non-administrator attempts a re-import
- **THEN** the request is refused
- **AND** no descriptor is written
- @e2e exclude {no screen: the panel's Import/Re-import buttons render only from inventory rows, and the inventory read is refused first for a non-administrator, so no screen ever offers them the re-import; asserted by RegisterDescriptorControllerTest::testANonAdministratorImportsNothing and RegisterDescriptorControllerA24GoldenTest::testRefusals}

### Requirement: The inventory is available without a browser

The system SHALL expose the same inventory through a command-line command.

The condition this capability diagnoses is most often met on an instance being set up or repaired, where reaching the admin UI may itself depend on the thing that is broken. A diagnosis reachable only through the surface under repair is not reliably reachable.

#### Scenario: Reading the inventory from the command line

- **WHEN** an operator runs the inventory command
- **THEN** the output lists the same rows as the API, with each row's state and both versions
- @e2e exclude {no screen: occ openregister:descriptors:list prints the inventory to a terminal, a command line has no browser; asserted by DescriptorListCommandGoldenTest::testFullListingOutput and DescriptorListCommandTest::testItListsEveryRowAndCountsTheStates and RegisterDescriptorControllerTest::testTheInventoryAnswersWithRowsAndCounts}

### Requirement: Re-import imports the app's real register configuration (REQ-RDA-010)

`occ openregister:descriptors:list --app=<app> --import=<slug>` SHALL import the app's real register configuration, forced. That is `lib/Settings/<app>_register.json` with its `lib/Settings/register.d/*.json` fragments, the same configuration an install or upgrade imports. It SHALL run through the app's own SettingsService when that has a forced entry point. Otherwise OpenRegister SHALL import those files itself and SHALL say the app's own post-import steps did not run. A mock descriptor SHALL NOT be imported by `--import` alone. Of OpenRegister's own descriptors, the ones whose install and upgrade steps import under a configuration id of their own (`openregister.decision-tables`, `openregister.dismissed-pair`, `openregister.edepot-transfers`, `openregister.merge-operation`, `openregister.trust-configuration`, `openregister.vocabulary`, `openregister.dsar-cases`, `openregister.dsar-policy-packs`) SHALL be re-imported under that same id, read from the one map the install steps read, so the re-import moves no version gate another descriptor shares under `openregister`; the others import under `openregister`. The result SHALL carry the import job and the configuration id it ran under when the import recorded one. An instance that re-imported one of those eight descriptors under the shared `openregister` id before this was true is not repaired by an upgrade: only a development instance can carry that (the `beta` release never had the re-import of a real descriptor), and its shared `openregister` configuration then holds the version of whichever descriptor was imported last. Importing a descriptor that does share the id (for example `--import=flow`) sets that version again.

#### Scenario: The app ships both a mock and a real descriptor for the same register

- **GIVEN** portaliq ships `portaliq_mock_register.json` (version 0.27.0, demo objects) and `portaliq_register.json` (version 0.97.0), both declaring register `portaliq`
- **WHEN** an administrator runs `occ openregister:descriptors:list --app=portaliq --import=portaliq`
- **THEN** the configuration of version 0.97.0 is imported under configuration id `portaliq`
- **AND** no demo object from the mock is imported
- @e2e exclude {no screen: which descriptor file, version and configuration id the import ran with is passed to ConfigurationService::importFromApp and printed by occ, the panel's outcome note only reads '{register} was imported from {app}.'; asserted by RegisterDescriptorServiceTest::testTheRealConfigurationIsImportedNotTheMock and DescriptorListCommandTest::testImportRunsTheRealReimportAndReportsWhatChanged}

#### Scenario: A core descriptor keeps its install-time configuration id

- **GIVEN** OpenRegister ships `merge_operation_register.json`, which its repair step imports under `openregister.merge-operation`
- **WHEN** an administrator re-imports register `merge-operation` of `openregister`
- **THEN** the import runs under configuration id `openregister.merge-operation`, not `openregister`
- @e2e exclude {no screen: the configuration id is an argument to ConfigurationService::importFromApp and an importAppId field of the result that the panel never renders; asserted by RegisterDescriptorServiceTest::testACoreDescriptorIsReimportedUnderItsInstallTimeConfigurationId}

#### Scenario: Fragments are part of the configuration

- **GIVEN** an app ships `register.d/10-extra.json` adding a schema
- **WHEN** the administrator re-imports the app's register
- **THEN** the imported configuration contains that schema
- **AND** the imported version carries the fragment signature
- @e2e exclude {no screen: the merged register.d data and the '<version>+frag.' signature go only into the import call and the occ output, the panel's outcome note shows neither; asserted by RegisterDescriptorServiceTest::testRegisterDFragmentsAreImportedWithTheBase}

#### Scenario: The app's own forced entry point runs

- **GIVEN** the app's SettingsService has `loadSettings(bool $force)`
- **WHEN** the administrator re-imports the app's register
- **THEN** `loadSettings(force: true)` runs once
- **AND** OpenRegister does not import the files a second time
- **AND** the output names the method that ran
- @e2e exclude {no screen: which SettingsService method ran is the result's via field, printed by occ and never rendered by the panel; asserted by RegisterDescriptorServiceTest::testTheAppsOwnForcedEntryPointRunsUnderTheDecision and DescriptorListCommandTest::testImportRunsTheRealReimportAndReportsWhatChanged}

#### Scenario: An app without a forced entry point

- **GIVEN** the app's SettingsService has no forced entry point
- **WHEN** the administrator re-imports the app's register
- **THEN** OpenRegister imports `<app>_register.json` with its fragments, forced
- **AND** the output says the app's own post-import steps did not run
- @e2e exclude {no screen: the fallback import path and the 'post-import steps did not run' line exist only in the import call and the occ output, the panel's outcome note shows neither; asserted by RegisterDescriptorServiceTest::testTheRealConfigurationIsImportedNotTheMock and DescriptorListCommandTest::testTheFallbackPathSaysTheAppsOwnStepsDidNotRun}

#### Scenario: An app without one base document

- **GIVEN** an app ships no `<app>_register.json` and one non-mock descriptor declares the slug
- **WHEN** the administrator re-imports that slug
- **THEN** that descriptor is imported, forced
- **AND** a mock descriptor declaring the same slug is not
- @e2e exclude {no screen: which descriptor file was imported is the result's via/path fields, printed by occ and never rendered by the panel; asserted by RegisterDescriptorServiceTest::testAnAppWithoutABaseDocumentImportsTheDescriptorDeclaringTheSlug}

#### Scenario: A slug the configuration does not declare

- **WHEN** the administrator re-imports a slug no non-mock descriptor of the app declares
- **THEN** the command exits 1
- **AND** the message lists the registers the configuration declares and points to `--mock`
- @e2e exclude {an occ command with no screen; asserted by phpunit:Command\DescriptorListCommandTest::testAFailedImportExitsNonZeroAndPrintsTheReason (exit 1, the reason printed) and Service\RegisterDescriptorServiceTest::testReimportingASlugTheAppDoesNotDeclareFails (outcome failed; the reason names the slug, lists it declares: flows and points to --mock)}

### Requirement: Sample data is imported only when asked for (REQ-RDA-011)

`--import=<slug> --mock` SHALL import the app's descriptor marked `x-openregister.type: mock` that declares the slug, under configuration id `<app>.mock`, and SHALL report the demo objects imported. The help text SHALL say that `--import` imports the real configuration and that `--mock` imports sample data.

#### Scenario: The mock import never picks the real descriptor

- **GIVEN** the real descriptor's file name sorts before the mock's
- **WHEN** the administrator runs `--import=<slug> --mock`
- **THEN** the mock descriptor is imported
- **AND** the output counts the demo objects imported and skipped
- @e2e exclude {no screen: --mock exists only on occ openregister:descriptors:list, the panel has no sample-data import; asserted by RegisterDescriptorServiceTest::testTheMockImportNeverPicksTheRealDescriptor and DescriptorListCommandTest::testAPartialSeedNamesBothNumbers}

#### Scenario: The help says which is which

- **WHEN** the administrator reads `occ openregister:descriptors:list --help`
- **THEN** `--import` is described as the real register configuration including `register.d`
- **AND** `--mock` is described as sample data
- @e2e exclude {no screen: occ openregister:descriptors:list --help is terminal output, a command line has no browser; asserted by DescriptorListCommandTest::testTheHelpSaysWhichIsTheRealConfigurationAndWhichTheSample}

### Requirement: The re-import reports what changed (REQ-RDA-012)

The real re-import SHALL report registers and schemas as created, updated and unchanged, measured from the database before and after the import. It SHALL report how many authorization blocks it took from the file over a change made on the instance, and name each. The administrator panel (Register descriptors) SHALL ask for confirmation before it runs a re-import, saying that the app's schema authorization is taken from the file over any local change and that the app's other registers may be re-imported with it, and SHALL show the response's count and every replaced block (schema and path) in its outcome note, as a warning and not as a plain success when any block was replaced.

#### Scenario: Counts come from the database

- **GIVEN** register `flows` holds schemas 1 and 2 before the import
- **WHEN** the import changes schema 1, leaves schema 2, adds schema 3 and raises the register version
- **THEN** the output reads registers 1 updated, 0 created, 0 unchanged
- **AND** schemas 1 updated, 1 created, 1 unchanged
- @e2e exclude {no screen: the created/updated/unchanged register and schema counts are printed by occ only, the panel's outcome note shows just the replaced-authorization count; asserted by RegisterDescriptorServiceTest::testTheCountsComeFromTheDatabase and DescriptorListCommandTest::testImportRunsTheRealReimportAndReportsWhatChanged}

#### Scenario: Replaced authorization is listed

- **WHEN** the re-import takes `portalAccount`'s authorization from the file over a local change
- **THEN** the output counts 1 replaced block and names `portalAccount: authorization`
- **AND** the panel's outcome note shows the count and `portalAccount: authorization` as a warning, after the administrator confirmed the re-import

### Requirement: A flow authored in the flows register reaches the flow table when it is written (REQ-RDA-013)

A flow saved as an object in register `flows`, schema `flow`, SHALL be copied into the flow table (`openregister_flows`) when it is created or updated, with the same uuid, so it can be listed, run and bundled like a flow saved through `/api/flows`. A new copy SHALL take the object's owner and organisation and SHALL arrive disabled. An update SHALL refresh the copied definition fields (name, description, trigger, trigger register and schema, cron, execution mode, nodes, edges, limits, annotations) and SHALL NOT change the copy's enabled flag, owner or organisation. An object that is not a flow definition (no nodes, no edges and no trigger) SHALL NOT be copied. A copy that cannot be made SHALL NOT fail the register write; the upgrade's migration step retries it.

#### Scenario: A register-authored flow can be bundled

- **GIVEN** an administrator saves a flow with a manual trigger and an end step as an object in register `flows`
- **WHEN** they bundle its uuid with `POST /api/federated-config/bundle` (type `openregister.flows`)
- **THEN** the bundle holds 1 flow with that name
- **AND** `GET /api/flows` lists the uuid, disabled
- @e2e exclude {no screen: POST /api/federated-config/bundle has no caller in src/, no screen bundles a flow; asserted by RegisterFlowWriteThroughListenerTest::testACreatedRegisterFlowIsCopied and MigrateRegisterFlowsToTableCopyOneTest::testANewRegisterFlowIsInsertedDisabledWithItsUuidAndTenant and FlowShareableConfigTypeTest::testSerialiseKeepsPortableFieldsAndDropsInstanceFields}

#### Scenario: An edit in the register keeps the flow switched on

- **GIVEN** the table copy of a register-authored flow is enabled
- **WHEN** the register object's name and description are edited
- **THEN** the table copy carries the new name and description
- **AND** it is still enabled
- @e2e exclude covered by tests/Unit/Repair/MigrateRegisterFlowsToTableCopyOneTest.php::testAnEditRefreshesTheDefinitionAndKeepsEnabledAndTenant (phpunit), which edits the name and description of an enabled table copy through copyOne, the call RegisterFlowWriteThroughListener makes on an update, and asserts the new name and description and that the copy is still enabled
