# Computed fields: aggregate over `_ref_list`

An array property whose items are references (`$ref` or uuid) resolves into `_ref_list.<property>`, a list of the referenced objects' data. An empty or missing array gives an empty list. The sandbox allows the `map` and `reduce` filters (arrow functions only) so SUM and AVG can be written as in the spec.

Story: ConductionNL/openregister#18115. The audit-source and nesting scenarios of that story follow in later slices.
