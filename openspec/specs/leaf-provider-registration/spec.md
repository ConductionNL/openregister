# leaf-provider-registration Specification

## Purpose

TBD - created by archiving change app-leaf-provider-registration. Update Purpose after archive.

## Requirements

### Requirement: Sibling apps register leaves through a typed collect-event

A sibling Nextcloud app SHALL contribute a leaf to OpenRegister by listening for
`RegisterLeafProvidersEvent` and calling its register method, the same idiom used
by `RegisterMcpToolProvidersEvent` for MCP tool providers and by the flow-node
registry.

The event SHALL be dispatched once, lazily, when the leaf catalogue is first
read in a request. There SHALL be no other server-side seam for a sibling app to
contribute a leaf.

#### Scenario: An announced leaf reaches the catalogue

- **GIVEN** an app listening for the event and registering a leaf descriptor
- **WHEN** the leaf catalogue is built
- **THEN** that app's leaf is present in the catalogue
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testAnnouncedLeafReachesCatalogue

#### Scenario: The built-in leaves still register

- **GIVEN** the five built-in leaves that register in OpenRegister boot
- **WHEN** the leaf catalogue is built
- **THEN** the built-in leaves are present alongside any announced leaves
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by IntegrationRegistryLeafLoaderBehaviourTest::testAThrowingLeafLoaderIsLoggedAndTheBuiltInsRemain and LeafRegistryTest::testABuiltInLeafIsNotRefused

### Requirement: A leaf descriptor declares capability metadata not components

A contributed leaf descriptor MUST carry a stable kebab-case id, a label, an
icon, an optional required app id, the render surfaces it targets, an optional
reference-type marker, an optional required-permission string, and a non-empty
set of kinds.

The descriptor MUST NOT carry Vue components; render components are supplied on
the JS layer under the same id. The id on the descriptor MUST equal the id used
in the JS registration.

#### Scenario: A descriptor without a kind is rejected

- **GIVEN** a leaf descriptor whose kinds set is empty
- **WHEN** the app registers it on the event
- **THEN** the registration is rejected and the rest of the catalogue is unaffected
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testEmptyKindsIsRejected and ::testUnknownKindIsRejected

#### Scenario: A descriptor carries availability metadata

- **GIVEN** a descriptor declaring a required app that is not installed
- **WHEN** the catalogue reports the leaf
- **THEN** the leaf is reported as present but not currently usable
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafDescriptorTest::testAccessorsRoundTripMetadata and ::testToArrayCarriesMetadataNotComponents

### Requirement: A leaf declares which kinds it offers

A leaf descriptor MUST declare its kinds as a subset of render-surface,
data-provider, and agent-runner, with at least one present.

A leaf declaring the data-provider kind SHALL contribute an integration provider
instance on the same registration. The agent-runner kind SHALL be reserved by
this change and defined by a separate change; a descriptor MAY declare it but
this change assigns it no behaviour.

#### Scenario: A data-provider leaf contributes a provider

- **GIVEN** a descriptor whose kinds include data-provider
- **WHEN** the app registers it
- **THEN** an integration provider is required on the same registration and is added to the registry
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testDataProviderLeafLandsOnIntegrationRegistryViaLoaderHook

#### Scenario: A render-only leaf contributes no provider

- **GIVEN** a descriptor whose only kind is render-surface
- **WHEN** the app registers it
- **THEN** no integration provider is required and the descriptor is accepted
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testRenderOnlyLeafNeedsNoProvider

### Requirement: A broken listener costs only its own leaf

A failure raised while collecting an announced leaf SHALL be logged and
swallowed so that the rest of the catalogue is still built.

An app with a throwing listener SHALL cost its own leaf and nothing else; the
alternative is one bad app removing leaves from the instance.

#### Scenario: A throwing listener does not break discovery

- **GIVEN** a listener that throws during collection
- **WHEN** the leaf catalogue is built
- **THEN** the built-in leaves and every other announced leaf are still present
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\Integration\LeafRegistryTest::testThrowingListenerDoesNotBreakDiscovery


### Requirement: A leaf declares how its render bundle reaches the page (REQ-LPR-021)

A leaf descriptor MAY declare a load strategy: the shared `leaves` entry, its own
script, or already present. A leaf declaring the shared entry SHALL be refused
when its app ships no such bundle, and the refusal SHALL name the file. A leaf
declaring any other strategy, or declaring none, SHALL NOT be refused for a
missing bundle.

#### Scenario: a claimed shared entry with no bundle is refused

- **GIVEN** a leaf declaring the shared entry
- **AND** an app shipping no leaf bundle
- **WHEN** it is contributed
- **THEN** it is refused, naming the file
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testALeafClaimingTheSharedEntryWithNoBundleIsRefused

#### Scenario: an app that loads its own bundle is trusted

- **GIVEN** a leaf declaring its own script
- **AND** an app shipping no leaf bundle
- **WHEN** it is contributed
- **THEN** it registers
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testALeafThatLoadsItsOwnScriptIsNotRefused and ::testALeafThatLoadsItsOwnScriptIsNotReportedAsSilent

#### Scenario: silence is not a claim

- **GIVEN** a leaf declaring no strategy
- **WHEN** it is contributed
- **THEN** it registers
- **AND** the missing bundle is reported
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testALeafThatHasNotSaidHowItLoadsIsNotRefused and ::testALeafThatHasNotSaidHowItLoadsIsStillReported

### Requirement: A render leaf whose app ships no bundle is reported (REQ-LPR-020)

A contributed leaf declaring the render-surface kind whose providing app ships no
leaf bundle (`js/<app>-leaves.js`) SHALL be reported, naming the leaf, the
providing app and the file the app must build. It SHALL still register, unless it
declares the shared `leaves` entry (REQ-LPR-021): whether a bundle reaches the page
is a fact about the page, and an app may load its own script on every page. A leaf
that declares no render surface, a leaf provided by OpenRegister itself, and a leaf
whose providing app is disabled or unresolvable SHALL NOT be reported for this reason.

#### Scenario: a render surface with no bundle is reported

- **GIVEN** an enabled app that ships no `js/<app>-leaves.js`
- **WHEN** it contributes a render-surface leaf that declares no load strategy
- **THEN** the leaf registers
- **AND** the report names the leaf, the app and the file the app must build
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testARenderSurfaceWithNoBundleIsReportedNotRefused

#### Scenario: a data provider needs no bundle

- **GIVEN** the same app
- **WHEN** it contributes a data-provider leaf
- **THEN** the leaf registers and nothing is reported
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testADataProviderIsNotRefusedForHavingNoBundle

#### Scenario: a built-in leaf rides the platform's own bundle

- **GIVEN** a leaf whose providing app is not named
- **WHEN** it is contributed
- **THEN** it registers
- @e2e exclude no screen: a leaf is contributed by another app's event listener when the catalogue is built, and its registration and report have no OpenRegister page; asserted by LeafRegistryTest::testABuiltInLeafIsNotRefused

#### Scenario: a disabled app is reported unusable

- **GIVEN** a render-surface leaf whose providing app is disabled
- **WHEN** it is contributed
- **THEN** it registers and is reported unusable
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Integration\LeafRegistryTest::testLeafWithDisabledRequiredAppReportsUnusable

### Requirement: A leaf descriptor takes the flat named arguments the apps are written against (REQ-LPR-022)

`LeafDescriptor` SHALL accept, beside its identity, availability and rendering value objects, the flat named arguments `id`, `label`, `icon`, `kinds`, `requiredApp`, `group`, `surfaces`, `referenceType`, `requiresPermission`, `renderMode` and `loadStrategy`, and build the same descriptor from them. A value object, when given, SHALL win over the flat fields of its face. A descriptor with neither an identity nor an id, a label and an icon SHALL be refused with an `InvalidArgumentException`.

Why: the apps' leaf listeners call `new LeafDescriptor(id: ..., label: ..., ...)`. When the constructor took only value objects, each call threw "Unknown named parameter", the apps caught and logged it, and their leaves silently never registered.

#### Scenario: an app's leaf registers through the flat form

- **GIVEN** hermiq's leaf listener builds its descriptor with `id`, `label`, `icon`, `kinds`, `requiredApp`, `group` and `surfaces`
- **WHEN** OpenRegister collects the leaf providers
- **THEN** the descriptor equals the one built from the value objects, and the leaf is registered
- @e2e exclude leaf discovery with no screen of its own; asserted by phpunit:Service\Integration\LeafRegistryTest::testAFlatFormLeafIsRegisteredAsItsValueObjectForm (hermiq's flat-form leaf reaches the registry and equals the value-object descriptor) and Service\Integration\LeafDescriptorFlatFormTest::testHermiqsCallBuildsTheSameDescriptorAsTheValueObjects
