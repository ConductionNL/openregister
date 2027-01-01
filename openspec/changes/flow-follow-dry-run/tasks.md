# Tasks

- [x] 1. `ObjectFollowNode::simulate()`: same checks as a run, no `restoreFollow`, `_write` per item.
- [x] 2. Tests in `ObjectFollowNodeTest`: a dry run writes nothing and marks followed/present/refused as created/unchanged/skipped; the same node writes again on a later real run; a run that may not change the object still fails the dry run.
