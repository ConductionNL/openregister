# federated-config-sharing

## ADDED Requirements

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

#### Scenario: a package is read from the fixture server

- **GIVEN** `federated_config_api_base` is `http://store-fixtures.test:8089`
- **WHEN** a package of `acme/skill` is read anonymously
- **THEN** its tarball is read from `http://store-fixtures.test:8089/repos/acme/skill/tarball/HEAD`

#### Scenario: an unusable value keeps GitHub

- **GIVEN** `federated_config_api_base` is `file:///etc/passwd`
- **WHEN** the store searches anonymously
- **THEN** the search goes to `https://api.github.com`

#### Scenario: a brokered read keeps the broker's host

- **GIVEN** a configured API base and a broker credential
- **WHEN** the store searches with that credential
- **THEN** the broker carries the search and the configured base is not called
