# Report templates as json

`format=json` renders a template as data, for an app screen or a dashboard widget.

```
POST /api/reports/generate
{ "templateId": "<template>", "year": 2026, "format": "json" }
```

The answer is the document itself (not a download):

```json
{
  "version": 1,
  "title": "Annual figures 2026",
  "description": "",
  "organisation": "Example municipality",
  "generated": "2026-12-25T10:00:00+00:00",
  "sections": [
    { "key": "total", "title": "Total", "period": "2026", "type": "total", "groups": [{ "key": "Total", "value": 5 }] },
    {
      "key": "channels",
      "title": "Per channel",
      "period": "2026",
      "type": "grouped",
      "groups": [{ "key": "mail", "value": 4 }],
      "table": { "columns": ["channel", "Cases", "Average duration"], "rows": [["mail", 4, 2.5]] }
    },
    { "key": "share", "title": "Share", "period": "2026", "type": "metric", "groups": [{ "key": "Share", "value": 0.4 }], "metric": { "value": 0.4, "decimals": 1, "unit": "%", "level": "ok", "thresholds": [] } }
  ]
}
```

`version` rises only when a key is removed or changes meaning. A section that compares with the previous year appears twice, once per period. `key` is the section's key in the template (empty when it has none). `period` is empty for a section counted without a date window (`dateField: none`). `table` is present for pivots and several metrics, and `metric` for a calculated metric.

## A widget reads a section

A widget's `endpointSource` reads one section by its key. `section` picks it (a key, or a position counted from 0), and `from` and `to` take the dashboard's dates:

```json
{
  "url": "/apps/openregister/api/reports/generate",
  "method": "POST",
  "params": {
    "templateId": "<template>",
    "format": "json",
    "section": "channels",
    "from": "@workspace.dateFrom",
    "to": "@workspace.dateTo"
  },
  "responsePath": "groups"
}
```

The answer is that section alone; a key the report does not have is a 404. The render counts with the viewer's rights.

## A widget reads a comparison block

A section with `compareWithPreviousPeriod`, `compareWithPreviousYear` or `years` appears once per period under the same key. Each comparison block says which comparison it is in `comparison`: `previous-period`, `previous-year`, or `earlier-year` for a year a `years` section shows ahead of the requested one. The block of the requested period has no `comparison`.

`period` picks a comparison block. Without it, the widget gets the block of the requested period:

```json
{
  "url": "/apps/openregister/api/reports/generate",
  "method": "POST",
  "params": {
    "templateId": "<template>",
    "format": "json",
    "section": "result",
    "period": "previous-year",
    "from": "@workspace.dateFrom",
    "to": "@workspace.dateTo"
  },
  "responsePath": "groups"
}
```

A period the section does not have is a 404. A position cannot be combined with a period.

## The report cache

A json render is kept for 60 seconds per reader, template content and period, so a busy dashboard does not count the report again on every load. The `X-OR-Cache` response header says `hit` or `miss`. Another reader, another period, other parameter values or an edited template always count again.
