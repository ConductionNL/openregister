## ADDED Requirements

### Requirement: A register that misses a shipped schema is reported incomplete (REQ-RDA-014)

The inventory MUST report a register as `incomplete`, naming the missing schema slugs in `missingSchemas`, when the configuration its app ships declares a schema the register on the instance does not hold. An absent register stays `absent`. A register that holds every shipped schema keeps its `current` or `behind` state.

#### Scenario: A shipped schema is missing from the register
- GIVEN an app whose shipped configuration (the `<app>_register.json` plus `register.d`) declares the schemas `lead` and `ticket`
- AND the instance's register holds `lead` only
- WHEN `occ openregister:descriptors:list` runs
- THEN the register is listed with the state `incomplete` and `ticket` named as missing
- AND `--problems-only` includes it
- AND the summary line counts it as incomplete

#### Scenario: A register holds every shipped schema
- GIVEN a register that holds every schema its app ships
- WHEN the command runs
- THEN its state is `current` or `behind`, as before, and its row has no `missingSchemas`
