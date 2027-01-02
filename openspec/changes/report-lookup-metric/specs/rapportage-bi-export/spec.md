## ADDED Requirements

### Requirement: A report metric MUST sum the objects of another schema that share a key

A grouped section SHALL accept a lookup metric that names another schema, a key field on the counted object, a key field on the other schema's objects, a number field to sum, and optionally a weight field on the counted object, a divisor and its own filters. Each counted object SHALL add the sum of the number field over the other schema's objects whose key equals its own, times its weight divided by the divisor when a weight is declared. The other schema's objects SHALL be read once per section, inside the lookup's filters and with the reader's rights.

#### Scenario: Sum over the objects that share a key

- GIVEN mapping objects with `glAccountNumber` and `allocationPercentage`, and ledger line objects with `accountNumber` and `amount` in the same register
- WHEN a grouped section over the mappings declares a lookup metric: the ledger lines whose `accountNumber` equals the mapping's `glAccountNumber`, summing `amount`, weighted by `allocationPercentage / 100`, grouped by the mapping's `programmeCode`
- THEN each group shows the weighted sum of the matching lines' amounts

#### Scenario: The lookup honours the template's filters and the reader's rights

- GIVEN a lookup with its own filters (an administration, a date window from a parameter)
- WHEN the template renders for a user who may not read some of the matching lines
- THEN only lines inside the filters that the user may read are summed

#### Scenario: No matching objects

- GIVEN a counted object whose key matches nothing
- WHEN the template renders
- THEN the lookup adds 0 for it and the render does not fail
