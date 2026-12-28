## MODIFIED Requirements

### Requirement: Collection aggregation over `_ref_list`
Scenarios "SUM of a property across related objects", "AVG of a property across related objects" and "Empty collection returns zero for aggregation" are served by the engine: `_ref_list.<property>` holds the referenced objects' data, empty for an empty array.

### Requirement: Cross-Object Reference Lookups
References resolve one level deep. Scenarios "Nested cross-reference within depth limit" and "Cross-reference exceeding MAX_REF_DEPTH" now say so: a nested value is readable when the referenced object stores it itself, and a reference held by the referenced object is not followed.

### Requirement: Audit Trail for Computed Values
The audit entry of a save lists the stored computed fields whose value changed under `computedFields`. Scenario "Computed value change recorded in audit trail" says so instead of a `computed` source, which no entry carries.
