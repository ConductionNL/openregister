# Report metric: SUM, AVG, MIN and MAX over the rows that meet a condition

`SUM|AVG|MIN|MAX(field, condition)` already parses with the condition syntax `COUNT(field='value')` takes (commit 205fa2f4b), and plain sections answer it. This change records it as requirements and adds the tests that prove it for relation-path sections, plain or grouped by a relation path.

Story: ConductionNL/openregister#22782.
