# example-sets

## ADDED Requirements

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
