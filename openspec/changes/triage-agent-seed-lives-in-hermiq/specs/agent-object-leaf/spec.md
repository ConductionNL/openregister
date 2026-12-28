## MODIFIED Requirements

### Requirement: A seeded read-only triage agent, as data
The seed is an idempotent repair step that lives in Hermiq (`lib/Repair/SeedHydraTriageAgent.php` in the hermiq repository), not in OpenRegister. All other text of the requirement stays.

#### Scenario: Seeding twice creates one agent
- **GIVEN** the repair step has already run and created the Hydra Triage agent
- **WHEN** the repair step runs again on upgrade
- **THEN** exactly one agent named "Hydra Triage" MUST exist
- **AND** its stored configuration MUST NOT be overwritten
