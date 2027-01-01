# Report engine: store a run's result as an object

## Why
Some reports are records in their own right: a daily closing report, or a governance report that has to be kept as it was sent. Apps that build reports as templates (pipelinq first) need the engine to keep each run's figures as data, with their history, so none of them copies the figures into its own schema.

## What changes
A template takes an optional `result` block: `{"register": "<ref>", "schema": "<ref>"}` (the register defaults to the template's data source register). When it is set, every render stores one object in that schema with:

- `template`: the template's id and name,
- `period`: `from` and `to`, both inclusive dates, and its label,
- `parameters`: the run-time parameters the run was given (empty until run-time parameters exist),
- `format`: the format the run was written in,
- `figures`: per section, its title, type, period label and groups (`key`, `value`), as the writers received them,
- `generated`: the moment of the run.

The figures are copied into the object, never referenced, so a later change to the underlying data does not change a stored result. The object is written through the normal save path with the caller's rights (for a schedule, the schedule owner's), so a caller who may not write the result schema gets the same refusal as any other write, and the report is not handed out.

Both routes use it: `POST /api/reports/generate` and scheduled template reports both call `ReportTemplateGenerator::generate()`, which stores the result after the sections are resolved and before the bytes are written.

## Out of scope
Updating or deleting stored results (they are ordinary objects; their schema decides who may), and a result schema shipped by OpenRegister (each app declares the schema that fits its record).

Story: ConductionNL/openregister#17180
