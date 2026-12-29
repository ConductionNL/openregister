# Keeping a report run as data

Some reports are records in their own right: a daily closing report, or a governance report that has to be kept as it was sent. Give the template a `result` block and every run of it, rendered or scheduled, is stored as one object.

```
{
  "name": "Daily closing report",
  "dataSource": { "register": "cases", "schema": "case" },
  "result": { "schema": "report-result" },
  "sections": [
    { "key": "per-status", "type": "grouped", "groupBy": "status" }
  ]
}
```

`result.schema` is required. `result.register` is optional; without it the data source's register is used. A block without a schema is refused before anything is read.

## What the object holds

- `template`: the template's id and name.
- `period`: `from`, `to` and the period's label.
- `parameters`: the parameters the template declares.
- `format`: the format the run was written in.
- `figures`: for each section, its title, type, period label and groups (`key`, `value`).
- `generated`: the moment of the run.

The figures are copied into the object, so a later change in the data leaves a stored result as it was. Every run creates a new object and never updates an earlier one.

The object is saved with the rights of the person who runs the report. For a scheduled report that is the schedule's owner. Someone who may not write the result schema gets the normal refusal, and the report is not handed out.

A template without a `result` block stores nothing.
