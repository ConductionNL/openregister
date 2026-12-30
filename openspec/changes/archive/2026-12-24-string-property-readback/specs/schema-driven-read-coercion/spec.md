# Delta: schema-driven-read-coercion

## MODIFIED Requirements

### Requirement: `string` properties always return PHP `string`

When the schema declares a property as `type: string`, the converter SHALL return a PHP `string` for any non-null value. Numeric, boolean, and other scalar inputs MUST be cast via `(string) $value`. Inputs that are already strings MUST be returned unchanged, including text that begins with `[` or `{` and parses as JSON. A property without a declared type, and a translatable property (stored as its locale map), SHALL read through the `DECODED_STRING` read type, which decodes such text for backward compatibility.

#### Scenario: Numeric DB value coerces to string
@e2e exclude a data rule (SchemaTypeConverter casts integer 45 to string 45 under type string) with no screen of its own; asserted by PHPUnit

- **WHEN** the schema property is `{ "type": "string" }` and the row contains the integer `45`
- **THEN** the returned property value is the string `"45"`

#### Scenario: Array-shaped string reads back as stored
@e2e exclude a data rule (a string property holding JSON text reads back byte-exact) with no screen of its own; asserted by PHPUnit

- **WHEN** the schema property is `{ "type": "string" }` and the row contains the string `'[{"status":"Done"}]'`
- **THEN** the returned property value is that string, byte-exact
- **AND** an object-write with `compare: semantic` of the same value twice reports `unchanged`

#### Scenario: An untyped or translatable property still decodes
@e2e exclude a data rule (an untyped or translatable property decodes JSON container text) with no screen of its own; asserted by PHPUnit

- **WHEN** the schema property has no `type`, or is `{ "type": "string", "translatable": true }`, and the row contains `'{"nl":"Titel"}'`
- **THEN** the returned property value is the array `{"nl": "Titel"}`
