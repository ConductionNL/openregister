# example-sets

## MODIFIED Requirements

### Requirement: A set may change an object it did not create and undo exactly that (REQ-EXS-011)

A fragment MAY declare `changes`: each with a `key`, a `register`, a `schema`, a `where` that finds exactly one existing object by business key, and `set` (dot path to value) and/or `append` (dot path to one value added to the list there). The check SHALL refuse a change whose `where` finds no object or more than one (naming the count; two organisations may hold the same business key) or whose result its schema refuses. When the check finds no object on the instance, it SHALL look among the objects the set declares in earlier fragments of the same install, in the same register and schema, with the same matching as a lookup. One such object SHALL satisfy the change, the change SHALL be validated against that object as declared, and the install SHALL make the change on the object once the earlier fragment has written it. Install SHALL write only what differs, SHALL record the previous value of every path it set, the values it appended, and any map it created on the way to a path. A change already fully present SHALL NOT be recorded. Remove SHALL put back exactly the recorded values and leave every other part of the object as it is then. A path whose value is no longer the one the change wrote (somebody edited it after the install) SHALL be left as it is and named in the output as left in place, as for app config and user preferences. A change MAY declare `lookups`, in the same shape as an object's (a name, the `register` it reads, its own when not named, a `schema` and a `where`); they SHALL be resolved before the change's `where`, `set` and `append` are filled, so those may quote `{{lookup:<name>}}`. A change marked `optional: true` whose lookup finds no row SHALL be left out with a note naming the lookup, and the rest of the set SHALL install. Any other lookup that does not find exactly one row SHALL refuse the change.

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

#### Scenario: A change fills a value from another app's object
- **GIVEN** a change on an event that sets `externalReference` to `{{lookup:client}}`, and a lookup `client` that finds one `crm` client by `customerNumber`
- **WHEN** the set is checked and installed
- **THEN** the check SHALL NOT refuse the change, and the event SHALL carry the client's id in `externalReference`
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAChangeFillsAValueFromAnotherAppsObject}

#### Scenario: An optional change whose lookup finds nothing is left out
- **GIVEN** the same change marked `optional: true`, on an instance where the lookup finds no client (the app that holds it is not installed)
- **WHEN** the set is checked and installed
- **THEN** the change SHALL be skipped with a note naming the lookup, and the rest of the set SHALL install
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAnOptionalChangeWhoseLookupFindsNothingIsLeftOut}

#### Scenario: A change whose lookup finds nothing refuses when it is not optional
- **GIVEN** the same change without `optional`, and no matching client
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the change, naming the lookup
- @e2e exclude {no screen: an example set is gathered, checked, installed and removed only by the occ commands openregister:example-set:install/list/remove, no page shows or drives it; asserted by ExampleSetInstallerTest::testAChangeWhoseLookupFindsNothingRefusesWhenNotOptional}
