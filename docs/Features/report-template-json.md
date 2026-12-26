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
    { "title": "Total", "period": "2026", "type": "total", "groups": [{ "key": "Total", "value": 5 }] },
    {
      "title": "Per channel",
      "period": "2026",
      "type": "grouped",
      "groups": [{ "key": "mail", "value": 4 }],
      "table": { "columns": ["channel", "Cases", "Average duration"], "rows": [["mail", 4, 2.5]] }
    },
    { "title": "Share", "period": "2026", "type": "metric", "groups": [{ "key": "Share", "value": 0.4 }], "metric": { "value": 0.4, "decimals": 1, "unit": "%", "level": "ok", "thresholds": [] } }
  ]
}
```

`version` rises only when a key is removed or changes meaning. A section that compares with the previous year appears twice, once per period. `table` is present for pivots and several metrics, and `metric` for a calculated metric.

## A widget reads a section

A widget's `endpointSource` can read a section, because the library already sends POST params as the body and shares equal requests for five minutes:

```json
{
  "url": "/apps/openregister/api/reports/generate",
  "method": "POST",
  "params": { "templateId": "<template>", "year": "@workspace.year", "format": "json" },
  "responsePath": "sections.0.groups"
}
```

The render counts with the viewer's rights.
