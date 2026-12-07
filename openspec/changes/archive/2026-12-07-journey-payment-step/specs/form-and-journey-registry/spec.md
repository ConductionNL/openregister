# form-and-journey-registry (delta)

## MODIFIED Requirements

### Requirement: A journey MUST declare steps, branching, writes and access

A `journey` SHALL declare an ordered `steps[]` of `form` | `review` |
`confirmation` | `payment`; optional per-step `next` rules whose conditions
`$ref` the canonical `$defs.visibleWhen`; optional per-step `writes[]` of
`{ register, schema, mapping }`; and a required `access` of `anonymous` |
`authenticated` | `minTrust`. A `payment` step (ADR-085 Decision 8) SHALL
name the app that owns the money in `provider` and, in `subject`, the name
(`as`, else `write<index>`) of a write a step before it makes; it MAY declare
a `gate` of `required` (the default) or `optional`; it SHALL NOT carry an
`amount`, `currency`, `fee` or `price`, because the amount is the provider's
published fee schedule.

#### Scenario: A branching rule using an unknown operator is rejected on write

- **GIVEN** a `next` rule declaring `op: "contains"`
- **WHEN** the journey is written
- **THEN** the write is rejected naming the accepted operators

#### Scenario: A write mapping is validated against the target schema

- **GIVEN** a `writes[]` entry whose mapping names a property absent from the
  target schema
- **WHEN** the journey is written
- **THEN** the write is rejected naming the property and the target schema

#### Scenario: A journey with no declared access is rejected

- **GIVEN** a journey object with no `access`
- **WHEN** it is written
- **THEN** the write is rejected — access is never inferred

#### Scenario: A payment step after the write of its subject is accepted

- **GIVEN** a step writing `{ ..., as: "aanvraag" }` and a later step
  `{ type: "payment", provider: "shillinq", subject: "aanvraag", gate: "required" }`
- **WHEN** the journey is written
- **THEN** it is saved

#### Scenario: A payment step without an earlier-written subject is rejected

- **GIVEN** a `payment` step whose `subject` no step before it writes
- **WHEN** the journey is written
- **THEN** the write is rejected naming the step, the subject and the writes
  made before it — nothing is charged before there is something to charge for

#### Scenario: A payment step with an amount of its own is rejected

- **GIVEN** a `payment` step declaring `amount: 125`
- **WHEN** the journey is written
- **THEN** the write is rejected — the amount is the provider's fee schedule

#### Scenario: A payment step with an unknown gate is rejected

- **GIVEN** a `payment` step declaring `gate: "always"`
- **WHEN** the journey is written
- **THEN** the write is rejected naming `required, optional`
