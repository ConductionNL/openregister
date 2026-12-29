# Classify rules read a target from a related object

A classify rule (and a condition or rows section) can name a field of a related object as `<relation>.<field>`, for example `days <= caseType.normDays`. The engine reads the related objects once per section, with the reader's rights, before the rules run, so a norm per case type stays configuration.

A relation that is empty, missing or not readable by the reader makes the comparison false for that case, and nothing of the related object appears in any output.

Closes ConductionNL/openregister#20268. Follows #17167 (relation paths in grouping) and #17163 (classify and rows sections).
