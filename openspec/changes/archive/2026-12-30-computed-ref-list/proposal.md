# Computed fields: aggregate over `_ref_list`

An array property whose items are references (`$ref` or uuid) resolves into `_ref_list.<property>`, a list of the referenced objects' data. An empty or missing array gives an empty list. The sandbox allows the `map` and `reduce` filters (arrow functions only) so SUM and AVG can be written as in the spec.

The save's audit entry names the stored computed fields it rewrote under `computedFields`, and the two nesting scenarios describe the one level of `_ref` the engine resolves. The scenarios this change rewrites use English schema and property names, as the story decided.

Story: ConductionNL/openregister#18115.
