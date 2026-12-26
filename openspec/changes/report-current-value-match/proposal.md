# Report: count a row only when it meets a related object's current value

## Why

A report section counts rows of one schema. An app such as hermiq's literacy report must leave out a completion of an outdated lesson version, which means comparing each completion with the current `version` of its lesson. The engine has no way to look at a second schema, so the app keeps its own report code.

## What changes

- A `total` or `grouped` section may carry `currentValue`: the related `schema` (and optional `register`), the `match` of key fields (section field to related field), and the `compare` of `field`, `relatedField` and `operator` (`>=` or `=`).
- A row counts only when its related object exists and the row's value meets the related object's value.
- The related objects are read once per render, and both schemas go through the same read guard as every other section row.
- A section without `currentValue` is unchanged.

## Impact

`ReportCurrentValueFilter` (new), `ReportSectionQuery` (counts the kept rows), `ReportTemplateGenerator` (validates the declaration). No schema or data change.
