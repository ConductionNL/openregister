## ADDED Requirements

### Requirement: The length operator counts characters or items
The `CalculationEvaluator` SHALL support the operator `length` with one operand, evaluated as a sub-expression. It SHALL return the number of characters of a text (counted per character, not per byte), the number of items of a list, the number of characters of the text form of a number or boolean, and 0 when the operand is missing or null. It SHALL be listed in `CalculationEvaluator::OPERATORS` (category `string`, result `integer`), so a schema that uses it passes annotation validation. It MUST be additive: no existing operator's name, arity or behaviour changes.

#### Scenario: length counts the characters of a text
- **WHEN** `{ "length": [ { "prop": "description" } ] }` is evaluated against an object where `description = "Café"`
- **THEN** the result MUST be `4`

#### Scenario: length of a missing text is 0
- **WHEN** `{ "gt": [ { "length": [ { "prop": "description" } ] }, 100 ] }` is evaluated against an object without `description`
- **THEN** the result MUST be `false`

#### Scenario: length counts the items of a list
- **WHEN** `{ "length": [ { "prop": "tags" } ] }` is evaluated against an object where `tags = ["a", "b", "c"]`
- **THEN** the result MUST be `3`

#### Scenario: a schema using length validates
- **WHEN** a schema declares a calculation whose expression uses `length`
- **THEN** the annotation validator reports no unknown-operator error
