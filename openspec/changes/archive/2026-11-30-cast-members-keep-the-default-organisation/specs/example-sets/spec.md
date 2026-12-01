# Example sets

## MODIFIED Requirements

### Requirement: A cast organisation may declare its quota and its members

An `openregisterOrganisations` entry MAY declare a `quota` (`storage`, `requests`, `bandwidth`, whole numbers) and `members` (cast people's keys). An organisation the install creates SHALL carry that quota and those members' accounts. Each of those members SHALL also be a member of the default organisation, so it stays among their organisations. When the install creates the organisation named after the set (its slug is the set's id, the organisation the set's objects belong to), it SHALL make that organisation the active organisation of each of its declared members who has none stored; a member who already has one keeps it. Any other organisation the install creates SHALL leave its members' active organisation alone. The catalogue SHALL refuse an unknown quota key, a value that is not a whole number and a member that is not a cast person with an account.

#### Scenario: A second tenant Pieter can read
- **GIVEN** the cast declares Gemeente Waterland with members `marieke` and `pieter` and a storage quota of 100 GB
- **WHEN** the set is installed on an instance without it
- **THEN** Waterland SHALL be created with that quota, and Pieter SHALL find it among his organisations

#### Scenario: A member of a new organisation keeps reading the set's objects
- **GIVEN** the cast declares Gemeente Zuiddrecht (slug `zuiddrecht`, the set's id) with the set's employees as members, among them `pieter`, Gemeente Waterland with member `pieter`, and the set's cases sit in Gemeente Zuiddrecht
- **WHEN** the set is installed and Pieter signs in for the first time
- **THEN** Gemeente Zuiddrecht SHALL be his active organisation, the default organisation and Waterland SHALL be among his organisations, and he SHALL read the cases his read rules grant

#### Scenario: A member who chose an active organisation keeps it
- **GIVEN** `marieke` already has an active organisation stored
- **WHEN** the set is installed and creates Gemeente Zuiddrecht with her as a member
- **THEN** her stored active organisation SHALL be unchanged

#### Scenario: An organisation created but not completed is still removed
- **GIVEN** the install created Gemeente Waterland but could not add its members to the default organisation
- **WHEN** the install reports the refusal
- **THEN** Waterland SHALL be recorded as made by the set, so removing the set deletes it
