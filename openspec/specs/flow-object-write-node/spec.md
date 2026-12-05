# flow-object-write-node Specification

## Purpose

How a flow's object-write step builds the object it writes from its `fields` template: placeholders are resolved in nested maps too, a missing value is handled by the step's `onMissing` policy, and the payload is cast to the schema's scalar types before the write.

## Requirements

### Requirement: A nested field map is templated

An object-write step SHALL resolve placeholders inside a nested map in `fields`
key by key, under the step's `onMissing` policy, and SHALL omit a nested map
whose every value is missing.

#### Scenario: an address is written from case answers
- GIVEN fields `address: {streetName: "{{answers.straat}}", houseNumber: "{{answers.nr}}"}`
- AND an item whose answers hold straat "Korenmolenstraat" and nr "8"
- WHEN the step writes
- THEN the payload's address is `{streetName: "Korenmolenstraat", houseNumber: 8}`

#### Scenario: a missing nested value fails with its path
- GIVEN `onMissing: fail` and a nested placeholder that resolves to nothing
- WHEN the step writes
- THEN it fails naming `address.houseNumber`

### Requirement: The payload is cast to the schema's scalar types

The step SHALL cast a text value to the target property's declared `integer`,
`number` or `boolean` type when the text is exactly such a value, and SHALL
leave any other value unchanged.

#### Scenario: text that is not a number stays text
- GIVEN an integer property and the value "acht"
- WHEN the payload is built
- THEN the value stays "acht" and the save's validation decides
