# Proposal: a repeat step reads its slice size from its input

## Why
A sliced repeat step takes `passesPerRun` and `maxSecondsPerRun` as literal whole numbers only. A package that ships a backfill therefore fixes the slice size in its flow. When an instance has less memory per process than the package author measured, the only way to make slices smaller is to edit the flow, and a re-import of the package puts the old size back. integriq#5281 is that case: cloud.conduction.nl needed 5 pages per slice where the package ships 20.

## What changes
- `passesPerRun` and `maxSecondsPerRun` MAY be one whole `{{ path }}` placeholder instead of a number.
- The step resolves it on the first item that enters it, the same way every node resolves authored values (`FlowValueTemplate`). A package that sets its settings on the item before the repeat step can then expose the slice size as a setting.
- A placeholder that resolves to anything but a positive whole number fails the step with a message naming the field. The step never runs unsliced because a setting is missing.
- On save, only a whole placeholder is accepted; other text stays refused, as today.

## Out of scope
- Changing integriq's flows to use it: that is integriq#5281.

Story: ConductionNL/openregister#17519
