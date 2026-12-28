## MODIFIED Requirements

### Requirement: Collection aggregation over `_ref_list`
Scenarios "SUM of a property across related objects", "AVG of a property across related objects" and "Empty collection returns zero for aggregation" are served by the engine: `_ref_list.<property>` holds the referenced objects' data, empty for an empty array.
