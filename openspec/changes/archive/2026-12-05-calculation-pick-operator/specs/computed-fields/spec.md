# Computed Fields Specification (delta)

## ADDED Requirements

### Requirement: An item is picked out of a list by one of its keys (REQ-PICK-01)

The calculation engine MUST provide a `pick` operator taking `{from, where, equals, take?}`. `from` and `equals` MUST be evaluated as expressions; `where` and `take` MUST be key names. The result MUST be the first item of the list `from` whose key `where` equals the value of `equals`, under the same equality as `eq`, or that item's `take` key when `take` is given (null when the item lacks it). Items that are not objects, or lack the key `where`, MUST be skipped. When `from` resolves to null, or no item matches, the result MUST be null. The list property `from` reads MUST count as a dependency of the calculation.

#### Scenario: A case's answered property is read by name
- **GIVEN** a case with `properties` `[{name: procedureSoort, value: "Europees openbaar, diensten"}, {name: geraamdeWaarde, value: "€ 1.840.000 over 4 jaar"}]`
- **WHEN** `{pick: {from: {prop: properties}, where: name, equals: geraamdeWaarde, take: value}}` is evaluated
- **THEN** the result MUST be "€ 1.840.000 over 4 jaar"

#### Scenario: A live value compares with the published one
- **GIVEN** the same case with `published` `[{name: geraamdeWaarde, value: "€ 1.500.000 over 4 jaar"}]`
- **WHEN** `ne` is evaluated over the `pick` of geraamdeWaarde from `properties` and from `published`
- **THEN** the result MUST be true

#### Scenario: Nothing matches
- **GIVEN** the same case
- **WHEN** the `pick` of drempel from `properties` is evaluated
- **THEN** the result MUST be null

### Requirement: A malformed pick is refused (REQ-PICK-02)

A `pick` operand that is not an object, lacks `from`, `where` or `equals`, carries another key, or names `where` or `take` with anything but a non-empty string MUST raise an evaluation error. A `from` that resolves to anything but a list or null MUST raise an evaluation error. A malformed pick MUST NOT be read as null.

#### Scenario: A list operand is refused
- **WHEN** `{pick: [{prop: properties}, name, cpv]}` is evaluated
- **THEN** an evaluation error MUST be raised
