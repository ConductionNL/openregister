# Rapportage templates and the aggregations they expect

The two dashboard templates in this folder are object-only configuration bundles.
Import `../report-bundle.json` first (the `reports` register and its `dashboard`
schema), then a template with `POST /api/configurations/import`.

Most widgets read a **named aggregation** (`dataSource.mode: "aggregation"`) from
the target schema's `x-openregister-aggregations` annotation. A template does not
declare those aggregations: the schema they read from belongs to someone else. Until
the target schema declares a name, its widget shows "No data available". The
dashboard still renders.

This page pairs each widget with a declaration that feeds it.

## The declaration grammar, in short

```json
"x-openregister-aggregations": {
  "<name>": {
    "metric": "count | sum | avg | min | max | count_distinct",
    "field": "<property>",
    "filter": { "<property>": "<value>" },
    "groupBy": ["<property>"]
  }
}
```

- `field` is needed for every metric except `count`.
- `filter` uses the object-collection filter vocabulary. A plain value or a list
  matches by equality. `{ "gte": … }`, `{ "lt": … }` and friends compare.
  Filter values are fixed in the declaration: a window relative to "now" (the last
  30 days, say) cannot be declared, so a widget that needs one reads a stored flag
  or the ad-hoc endpoint (see below).
- `groupBy` groups by the stored value of one or more properties. A named
  declaration cannot bucket by date interval. Monthly series use the ad-hoc
  `GET /api/objects/aggregations/{register}/{schema}/timeseries?field=…&interval=MONTH&from=…&to=…`,
  documented in `docs/technical/aggregation-api.md`.

Results are served from `GET /api/objects/aggregations/{register}/{schema}/{name}`
and cached for 60 seconds. The caller's RBAC and organisation apply before
anything is counted.

## `woo.json`: Woo transparency (register `publication`, schema `publication`)

| Widget | Aggregation | A declaration that feeds it |
|---|---|---|
| Publicaties (totaal), kpi | `totalPublished` | `{ "metric": "count", "filter": { "status": "published" } }` |
| Gepubliceerd per maand, bar chart | `publishedPerMonth` | Not expressible as a named declaration (needs a month bucket). Either store the month on the object (e.g. a `publishedMonth` property, `YYYY-MM`) and declare `{ "metric": "count", "groupBy": ["publishedMonth"], "filter": { "status": "published" } }`, or point the widget at the ad-hoc `timeseries` endpoint with `field=publishedAt&interval=MONTH`. |
| Per publicatiecategorie, chart | `byPublicationCategory` | `{ "metric": "count", "groupBy": ["publicationCategory"], "filter": { "status": "published" } }` |
| Per organisatie, table | `byOrganization` | `{ "metric": "count", "groupBy": ["organization"], "filter": { "status": "published" } }` |
| Zonder recente actualisatie, kpi | `withoutRecentActivity` | The SLA window is relative to now, so declare it over a stored flag the publishing app keeps current, e.g. `{ "metric": "count", "filter": { "status": "published", "isStale": true } }`. |
| Tijd sinds laatste publicatie, stats | `daysSinceLastPublication` | `{ "metric": "max", "field": "publishedAt", "filter": { "status": "published" } }` gives the date of the last publication. The widget shows that value; the number of days since then is not computed server-side. |

Use the property names of your own publication schema: `status`,
`publicationCategory`, `organization` and `publishedAt` above are the ones the
template's widget titles assume.

## `audit-trail.json`: audit-trail summary (register `openregister`, schema `audit-trail`)

The first two widgets use `dataSource.mode: "statistics"`. They call the live
audit-trail endpoints (`audit-trail/statistics`, `audit-trail/action-chart-data`)
and need no declaration. Server-side renders (xlsx, pdf) leave them empty, because
those endpoints are multi-call. The other four read named aggregations:

| Widget | Aggregation | A declaration that feeds it |
|---|---|---|
| Events per register, chart | `byRegister` | `{ "metric": "count", "groupBy": ["register"] }` |
| Events per schema, chart | `bySchema` | `{ "metric": "count", "groupBy": ["schema"] }` |
| Events afgelopen 30 dagen, kpi | `eventsLast30Days` | A rolling window cannot be declared (see the grammar above). Declare a fixed period, `{ "metric": "count", "filter": { "created": { "gte": "2026-01-01" } } }`, and update it, or read the ad-hoc `timeseries` endpoint with `dateField=created&from=…&to=…`. |
| Top auteurs, table | `byActor` | `{ "metric": "count", "groupBy": ["user"] }` |

`register`, `schema`, `created` and `user` are the columns of OpenRegister's audit
trail (`lib/Db/AuditTrail.php`). Note that OpenRegister keeps the audit trail in its
own table, not as objects of a register schema, and ships no `audit-trail` schema in
an `openregister` register. These four widgets therefore stay empty until an
operator creates that register and schema (mirroring those columns) and declares the
aggregations on it. The two `statistics` widgets work without it.

## Related

- `openspec/specs/rapportage-bi-export/spec.md`: the dashboard and template contract.
- `docs/technical/aggregation-api.md`: the named and ad-hoc aggregation surfaces.
