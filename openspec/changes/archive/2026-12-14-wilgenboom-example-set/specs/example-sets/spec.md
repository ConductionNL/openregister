## ADDED Requirements

### Requirement: The Wilgenboom set takes its school from learniq's po set

OpenRegister SHALL ship a set `wilgenboom` ("Basisschool De Wilgenboom", Europe/Amsterdam) whose cast is empty: the school's accounts, groups and pupils come from learniq's po set, which is loaded first, so the set SHALL create and take over no account. Other apps add their part in their own `lib/Settings/example-sets/wilgenboom.json` and name the school's people by their account ids.

#### Scenario: The set gathers without accounts
- **GIVEN** OpenRegister and portaliq are enabled, each shipping a wilgenboom file, and learniq is not
- **WHEN** the set is gathered
- **THEN** its cast SHALL hold no entries, the fragments SHALL be openregister then portaliq, and learniq SHALL be named as skipped
