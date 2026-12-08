# first-time-setup Specification

## Purpose
The setup wizard helps an administrator start with OpenRegister. This spec covers how it stays out of the way once closed, how each example data card loads its own dataset, and how the setup status reports every step the wizard shows.

## Requirements

### Requirement: Closing the setup wizard is remembered on the server

When an administrator closes or finishes "Set up Open Register", the app
SHALL record it on the server through the `dismiss-setup` setup action, and
the setup status SHALL then report the example data step done, so the wizard
does not open again in another browser or on another device. The manifest
SHALL name the action as `setup.dismissAction`, so the shared setup wizard
posts it; the app SHALL NOT watch the wizard's internal state for this. The
action SHALL NOT overwrite a dataset that was picked or loaded.

#### Scenario: Closed in one browser, closed everywhere

- GIVEN an instance where no example data was picked
- WHEN the administrator closes the setup wizard
- THEN the wizard posts `/api/setup/action/dismiss-setup` once
- AND `GET /api/setup/status` reports `demo-data` as done
- AND the wizard does not open on the next page load in another browser

#### Scenario: Closed after loading example data

- GIVEN the administrator loaded the example data
- WHEN they close the wizard
- THEN the recorded load stays as it was
- @e2e exclude with example data loaded the demo-data step is done, so the wizard does not open on its own, and loading it in the shared e2e instance would plant 57 objects in every other test's lists; PHPUnit SetupControllerTest::testClosingAfterALoadKeepsTheLoad keeps demo_dataset and demo_data_decided as they were

#### Scenario: The manifest names the dismiss action

- GIVEN `src/manifest.json`
- THEN `setup.dismissAction` is `dismiss-setup`
- AND `SetupController::runAction` handles `dismiss-setup`
- @e2e exclude a static property of src/manifest.json and the controller, no runtime outcome; jest tests/unit/wizardDismissAction.spec.js ('names dismiss-setup as the setup dismiss action', 'is an action SetupController answers'); the runtime effect is the e2e of 'Closed in one browser, closed everywhere'

### Requirement: Each example data card loads itself

The `demo-data` setup step MUST be a cards choice step with `loadAction: load-demo-data`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-demo-data`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds
- @e2e exclude the card and its spinner are CnSetupWizard UI, tested in nextcloud-vue; the posted body is covered by tests/Unit/Controller/SetupControllerTest.php

#### Scenario: An unknown dataset is refused

- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-demo-data`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e exclude the card offers only known datasets, so an unknown id reaches the server only from an API call; PHPUnit SetupControllerTest::testAnUnknownPostedDatasetIsRefusedAndNothingLoads (400, success false, nothing installed or stored); an API check is Newman's job

#### Scenario: A call without a body keeps working

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-demo-data` is called without a body
- THEN the stored dataset is loaded
- @e2e exclude a bodyless call is how a script or runbook calls the action, never the wizard (its card posts the dataset); PHPUnit SetupControllerTest::testLoadReportsHowMuchLanded (no posted dataset, the stored 'demo' is installed and recorded) and ::testTheLegacyActionStillImportsTheShippedDataset

#### Scenario: A failed load leaves the step open

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored
- @e2e exclude needs a load that fails on a live instance; covered by tests/Unit/Controller/SetupControllerTest.php

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest

- GIVEN the OpenRegister manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e exclude a status document compared with the bundled manifest, no screen of its own; PHPUnit SetupControllerTest::testStatusReportsEveryManifestStepId reads src/manifest.json and asserts every step id and the absence of load-demo-data; the browser half (the page carries the same status) is the e2e of 'Example data was declined'

### Requirement: The page and the endpoint report the same setup status

The setup status document an administrator's page carries as `setup_status`
SHALL be identical to the answer of `GET /api/setup/status` for the same
configuration, so the wizard behaves the same whether it read the status from
the page or from the endpoint.

#### Scenario: Example data was declined

- **GIVEN** an administrator declined the example data
- **WHEN** they open an OpenRegister page
- **THEN** `setup_status.steps["demo-data"].done` is true, as `GET /api/setup/status` answers
