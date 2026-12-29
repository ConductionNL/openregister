## Why

A platform overview counts registers, schemas, sources, configurations, organisations and webhook logs. Today an app writes its own SQL for it. The report engine should count them, so the overview runs as a template.

## What changes

- A report template data source of type `entities`, with a section key `entity` naming one of `register`, `schema`, `source`, `configuration`, `organisation` or `webhookLog`.
- A section of that source is a total: the number of entities of that kind the reader may read.
- An unknown or missing kind is refused when the template is built, naming the allowed kinds.

## Impact

`ReportSectionSource`, `ReportTemplateGenerator`, new `ReportEntityCounts`, `WebhookLogMapper::countAll()`, the report-templates register schema. No stored data changes.

Tracking issue: ConductionNL/openregister#21180.
