## ADDED Requirements

### Requirement: A form field may answer a definition of an extending form

When the destination schema declares `x-openregister-extends-form.values` with
mode `array` on one of its properties, a form field or a fixed value that
names no top-level property MUST be accepted and its answer MUST be stored as a `{nameKey, valueKey}`
entry in the declared array property. Schemas without such a declaration MUST
keep refusing an unknown property.

#### Scenario: A business reports a move through the portal

- GIVEN a case schema whose `caseType` declares values `{mode: array, arrayKey: properties, nameKey: name, valueKey: value}`
- AND a form bound to it with fixed `caseType` and a field mapped to `nieuwePostcode`
- WHEN the binding is validated
- THEN no `property-unknown` finding is raised for `nieuwePostcode`
- WHEN the form is submitted with `nieuwePostcode = 3812PL`
- THEN the created case carries `{name: nieuwePostcode, value: 3812PL}` in `properties`

#### Scenario: A schema without the declaration is unchanged

- GIVEN a schema without a values declaration and without additional properties
- WHEN a field is mapped to a property the schema does not have
- THEN the binding gets a `property-unknown` finding, as before

#### Scenario: A fixed value answers a definition

- GIVEN the same case schema and a binding whose fixed values carry `kvkNummer`
- WHEN the binding is validated
- THEN no `property-unknown` finding is raised for `kvkNummer`
- AND the submitted case carries `{name: kvkNummer, value: <the fixed value>}` in `properties`
