# gdpr-data-subject-rights

## ADDED Requirements

### Requirement: A carried-out erasure is announced to other apps

After `POST /api/gdpr/erase` has carried out an erasure that is not a dry run, OpenRegister SHALL dispatch `DataSubjectErasedEvent` carrying the subject (trimmed), the type filter of the request (null when none), the erase mode the service carried out and the erasure summary, so that an app keeping personal data outside OpenRegister can erase its own copy. A dry run SHALL NOT dispatch the event.

#### Scenario: A carried-out erasure is announced

- **GIVEN** a data-subject erasure request for subject `bsn:123`, type `person` and mode `whole-object` that is not a dry run
- **WHEN** `POST /api/gdpr/erase` has carried it out
- **THEN** a `DataSubjectErasedEvent` is dispatched with subject `bsn:123`, type `person`, erase mode `whole-object` and the summary the service returned
- @e2e exclude covered by tests/Unit/Controller/DataSubjectRequestControllerRectifyEraseTest.php::testARealEraseDispatchesTheErasedEventWithTheSummary (phpunit)

#### Scenario: A dry run announces nothing

- **GIVEN** a dry-run erasure request
- **WHEN** it is answered
- **THEN** no `DataSubjectErasedEvent` is dispatched
- @e2e exclude covered by tests/Unit/Controller/DataSubjectRequestControllerRectifyEraseTest.php::testADryRunEraseDispatchesNoEvent (phpunit)
