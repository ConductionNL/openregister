# Report template parameters

One report template can serve every organisation or case type. A template declares parameters, and a filter names one with a marker. The caller supplies the values when it renders.

```json
{
  "name": "Cases per case type",
  "parameters": [
    { "name": "caseType", "type": "string", "required": true },
    { "name": "year", "type": "integer", "default": 2026 }
  ],
  "dataSource": {
    "register": "cases",
    "schema": "case",
    "filters": { "caseType": { "$param": "caseType" } }
  },
  "sections": [
    { "key": "total", "type": "total", "title": "Cases" }
  ]
}
```

A parameter has a `name`, a `type` (`string`, `integer`, `number`, `boolean` or `date`), `required` and a `default`. A filter value of the form `{"$param": "<name>"}`, in the data source, in a section or in a section's `rollUp` filters, is replaced by the typed value. The value is never pasted into text, so it cannot change the shape of the filter.

Render with values:

```
POST /api/reports/generate
{ "templateId": "<template>", "year": 2026, "format": "pdf", "parameters": { "caseType": "complaint" } }
```

A missing required parameter, a value of the wrong type or a name the template does not declare is refused with a message that names the parameter.

A scheduled report keeps the values in its options (`"parameters": { "caseType": "complaint" }`) and every run uses them.
