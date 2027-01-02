# The confidentiality block narrows a schema's authored read rules

The confidentiality-classification spec said an object is listed when either the classification rule or an authored read rule admits it. That is a union: a released confidential row would be visible to a caller the authored rule refuses. The code does the opposite on purpose. Every authored read rule is ANDed with the classification term in the query, so the block only narrows.

This change rewrites the scenario to say so and points it at the unit test that asserts it. No code changes: narrowing is the safe reading.

Closes ConductionNL/openregister#23380.
