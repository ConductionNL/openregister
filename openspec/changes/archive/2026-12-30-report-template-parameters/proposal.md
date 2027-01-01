# Proposal: report-template-parameters

## Why

`ReportParameters` binds run-time parameters into a template's filters, but the `report-templates` schema declares no `parameters` property. An import keeps only declared properties, so a shipped template loses its parameters and a render with a value answers 400 "Parameter ... is not declared by the template". Found while moving shillinq's spend analytics onto the engine (shillinq#4282).

## What changes

The schema in `lib/Settings/report_templates_register.json` declares `parameters`: a list of `name`, `type` (string, integer, number, boolean, date), `required` and `default`.
