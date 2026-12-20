## ADDED Requirements

### Requirement: A store MUST be able to offer configuration, not only objects

A leaf app SHALL be able to declare `store.types`, a list of shareable
configuration type ids. When it does, the marketplace surface SHALL list what
`FederatedConfigService::discover()` returns for each declared type's topic,
and each card SHALL carry the type id that produced it.

A marketplace item found this way MAY contain registers, schemas, objects, views,
flows, sources and mappings together, because that is what a configuration set
is. The plane SHALL NOT flatten such an item into objects of one schema.

#### Scenario: A configuration set reaches the store surface

- **GIVEN** an app declaring `store.types: ["openregister.config-set"]`
- **AND** a published configuration set tagged with that type's topic
- **WHEN** an administrator opens the app's store
- **THEN** the set is listed as one card naming its type and publisher
- @e2e exclude the store's card list read below the page; asserted by phpunit:AppHost\Store\FederatedStoreCatalogTest::testDiscoveredSetBecomesACard (one discovered set is one card with its type, type name and publisher)

#### Scenario: An app that declares no types keeps the object store

- **GIVEN** an app declaring only `store.schema` and `store.register`
- **WHEN** the store is searched
- **THEN** the remote objects API is used exactly as before
- **AND** no discovery call is made
- @e2e exclude a store routing rule with no screen of its own; asserted by phpunit:AppHost\Store\FederatedStoreCatalogTest::testNoDeclaredTypesIsNotFederated (a store with only a schema is not federated, so discovery is never reached) and phpunit:AppHost\Service\GenericStoreServiceTest::testDescriptorDrivesTheRemoteUrl (the remote objects API is used)

### Requirement: A schema MUST decide whether it may be shared

A schema carrying `x-openregister-shareable` in its configuration SHALL be
offered as a shareable type by `SchemaShareableConfigScanner`, and the store
surface SHALL list it for any app that declares its type id.

A schema without that marker SHALL NOT be offered, even when the app's
`installable` allowlist names it. The marker governs whether the schema may
travel at all, which is a different question from what an install may write.

The `installable` allowlist SHALL NOT gate a configuration install, and this is
deliberate. A configuration set exists to introduce registers, schemas and
flows the instance does not have yet, so a list of schemas the app already owns
cannot express whether that set may be applied: it would refuse exactly the
sets worth installing. The trust boundary for a bundle is its PUBLISHER, and it
is enforced by `isSourceAllowed()` and the trusted-key check. The allowlist
keeps its meaning for the objects path, where an item names a schema the app
does own.

#### Scenario: A set may introduce a schema the app does not own

- **GIVEN** a configuration set carrying a schema absent from `installable`
- **AND** a publisher this organisation trusts
- **WHEN** an administrator installs it
- **THEN** the schema is created

#### Scenario: An unmarked schema is not offered

- **GIVEN** a schema absent `x-openregister-shareable`
- **AND** an app whose `installable` list names that schema
- **WHEN** the store is searched
- **THEN** the schema is not listed as a shareable type

### Requirement: A configuration install MUST run through its owning type

Installing a card that carries a type id SHALL fetch the bundle and call
`FederatedConfigService::install()`, which routes to that type's
`deserialise()`. The plane SHALL NOT write the bundle's contents directly.

The install SHALL refuse a source that `isSourceAllowed()` rejects, and SHALL
report the refusal rather than installing part of the bundle.

#### Scenario: An untrusted publisher is refused

- **GIVEN** a card published by a source outside the org allowlist
- **WHEN** an administrator installs it
- **THEN** the install is refused and names the source
- **AND** nothing is written
- @e2e exclude an install refusal with no screen of its own; asserted by phpunit:AppHost\Store\FederatedStoreCatalogTest::testUntrustedSourceIsRefused (refused, the message names the source, install is never called)

#### Scenario: A flow arrives as a flow

- **GIVEN** a published bundle of type `openregister.flows`
- **WHEN** an administrator installs it
- **THEN** the flow exists on this instance
- **AND** it is not written as an object of some other schema

#### Scenario: Installing the same set again keeps one record of it

- **GIVEN** a configuration set already installed from the store
- **WHEN** an administrator installs the same set (same app, same title) again
- **THEN** the install is tracked on the Configuration the first install created, at the new version
- **AND** no second Configuration for that set is created
- @e2e exclude an install's bookkeeping with no screen of its own; asserted by phpunit:Service\Config\Types\ConfigSetShareableConfigTypeTest::testInstallingTheSameSetAgainReusesItsConfiguration (the earlier store Configuration of that app and title is updated to the new version and imported into; createFromArray is never called)

#### Scenario: A type that wrote nothing is not reported as installed

- **GIVEN** a bundle whose owning type returns an empty `installed` list
- **WHEN** an administrator installs it
- **THEN** the report names the type with status `nothing-installed` and the message `The install ran, but the bundle wrote nothing.`
- **AND** it does not report the type as `installed`
- @e2e exclude an install report with no screen of its own; asserted by phpunit:AppHost\Store\FederatedStoreCatalogTest::testInstallWithNoReportedComponentsSaysNothingWasInstalled (status nothing-installed and the exact message)

## MODIFIED Requirements

### Requirement: A store descriptor MUST carry every per-app parameter

`StoreDescriptor` SHALL be an immutable value object holding the `appId` whose
`IAppConfig` carries the registry connection (`registry_url`, `registry_token`,
`registry_register`), the remote `schema` slug, the `defaultRegister` used when
`registry_register` is unset or empty, and a `cardFields` map of card field name
to remote object property. The default `cardFields` map SHALL be `slug`, `title`,
`description`, `category`, `version`. No other per-app parameter may be read by
the generic service.

It SHALL additionally carry the declared shareable type ids. A descriptor with
type ids selects federated discovery; a descriptor with none keeps the remote
objects API, so an app that has not moved is unaffected.

#### Scenario: Two apps reach two different remote schemas

- **GIVEN** descriptors without shareable type ids for
  `openbuild`/`application-template` and `openconnector`/`catalog_item`
- **WHEN** each is passed to `GenericStoreService::search()`
- **THEN** the outbound URL MUST be
  `<base>/index.php/apps/openregister/api/objects/<register>/<schema>` with the
  register and schema of that descriptor
- **AND** the register segment MUST come from the app's `registry_register`
  config, falling back to the descriptor's `defaultRegister` when that value is
  absent or empty
- **AND** both segments MUST be `rawurlencode`d
- @e2e exclude the outbound store URL with no screen of its own; asserted by phpunit:AppHost\Service\GenericStoreServiceTest::testDescriptorDrivesTheRemoteUrl (openconnector/catalog_item reaches its own objects route), phpunit:AppHost\Service\GenericStoreServiceTest::testTheRemoteUrlIsTheObjectsRouteWithBothSegmentsEncoded (base + /index.php/apps/openregister/api/objects/<register>/<schema>, both rawurlencoded) and phpunit:AppHost\Service\GenericStoreServiceResolveEdgesTest::testABlankRegisterSettingFallsBackToTheDefaultRegister

#### Scenario: A descriptor names its types

- **GIVEN** a manifest declaring two shareable type ids
- **WHEN** the descriptor is built
- **THEN** it carries both ids in declaration order
- @e2e exclude a manifest read with no screen of its own; asserted by phpunit:AppHost\Store\FederatedStoreCatalogTest::testDeclaredTypesAreCarried (two declared type ids carried in declaration order)
