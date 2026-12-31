---
status: in-progress
---

# federated-config-sharing Specification

## Purpose

How a store reads and installs configuration bundles from a federated source:
where anonymous reads go, and how an installed configuration set is tracked.
The rest of the capability is still being specified in the open change
`federated-config-sharing`.

## Requirements

### Requirement: An installed configuration set is tracked on a Configuration of its own

Installing a bundle of the `openregister.configset` type SHALL create a
Configuration named after the bundle (its `info.title`, `info.description` and
`info.version`, and the app in `x-openregister.app`, `openregister` when
absent) with source type `store`, and SHALL import the bundle into that
Configuration. A configuration with source type `store` SHALL NOT be treated as
a remote source.

#### Scenario: a skill set from the store is installed

- **GIVEN** a trusted store source publishes a configuration set titled `Fantasy basisregels` at version `2.1.0` for the app `larpinq`
- **WHEN** an administrator installs it
- **THEN** a Configuration `Fantasy basisregels` version `2.1.0` with source type `store` exists
- **AND** the set's objects are imported into it
- @e2e exclude covered by tests/Unit/Service/Config/Types/ConfigSetShareableConfigTypeTest.php::testDeserialiseImportsTheSetIntoANewConfiguration (phpunit; the install creates the `Fantasy basisregels` 2.1.0 Configuration with source type `store` for `larpinq` and imports the set into it)

#### Scenario: a bundle without info still installs

- **GIVEN** a configuration-set bundle with no `info` block
- **WHEN** it is installed
- **THEN** it is tracked on a Configuration titled `Installed configuration set` at version `1.0.0`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Config\Types\ConfigSetShareableConfigTypeTest::testDeserialiseWithoutInfoUsesDefaults

### Requirement: An administrator can name the API base the store reads from

Anonymous discovery and anonymous bundle and package reads SHALL go to the API
base named in the app-config key `federated_config_api_base`, with the same
paths as on GitHub. When the key is empty, or its value is not an absolute
http or https URL with a host, or carries a query, fragment or credentials, the
reads SHALL go to `https://api.github.com`. Brokered reads and publishing SHALL
NOT use the configured base. Bundle signature checks SHALL apply unchanged.

#### Scenario: a test stack discovers bundles on a fixture server

- **GIVEN** `federated_config_api_base` is `http://store-fixtures.test:8089`
- **WHEN** the store searches for the topic `larpinq-skill` anonymously
- **THEN** the search goes to `http://store-fixtures.test:8089/search/repositories`
- @e2e exclude covered by tests/Unit/Service/Config/FederatedConfigDiscoveryOutcomeTest.php::testAnAnonymousSearchGoesToTheConfiguredApiBase (phpunit; the anonymous search goes to the configured base's /search/repositories, a brokered one does not)

#### Scenario: a package is read from the fixture server

- **GIVEN** `federated_config_api_base` is `http://store-fixtures.test:8089`
- **WHEN** a package of `acme/skill` is read anonymously
- **THEN** its tarball is read from `http://store-fixtures.test:8089/repos/acme/skill/tarball/HEAD`
- @e2e exclude covered by tests/Unit/Service/Config/GitHubRepoReaderTest.php::testTheServiceReadsAPackageFromTheConfiguredApiBase (phpunit; the tarball is read from http://store-fixtures.test:8089/repos/acme/skill/tarball/HEAD)

#### Scenario: an unusable value keeps GitHub

- **GIVEN** `federated_config_api_base` is `file:///etc/passwd`
- **WHEN** the store searches anonymously
- **THEN** the search goes to `https://api.github.com`
- @e2e exclude covered by tests/Unit/Service/Config/GitHubApiBaseTest.php::testAnUnusableBaseFallsBackToGitHub (phpunit)

#### Scenario: a brokered read keeps the broker's host

- **GIVEN** a configured API base and a broker credential
- **WHEN** the store searches with that credential
- **THEN** the broker carries the search and the configured base is not called
- @e2e exclude covered by tests/Unit/Service/Config/FederatedConfigDiscoveryOutcomeTest.php::testABrokeredSearchIgnoresTheConfiguredApiBase (phpunit; with a configured base the brokered search goes through the broker to /search/repositories and the anonymous client is not called)
