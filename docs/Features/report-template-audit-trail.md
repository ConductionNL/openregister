# A report template over the audit trail

A report template normally counts stored objects. Set `dataSource.type` to `auditTrail` and its sections count audit trail entries instead: who changed what, and when.

```json
{
  "name": "Changes per month",
  "dataSource": {
    "type": "auditTrail",
    "register": "zaken",
    "schema": "meldingen",
    "filters": { "action": "create,update,delete" }
  },
  "sections": [
    { "key": "byAction", "title": "Changes by action", "type": "grouped", "groupBy": "action", "rows": ["create", "update", "delete"] },
    { "key": "perMonth", "title": "Changes per month", "type": "series", "interval": "month" },
    { "key": "all", "title": "All changes", "type": "total" }
  ]
}
```

- `register` and `schema` are optional (slug, uuid or id). Leave both out to count the trail of every register you can read.
- `filters` may name `action`, `user`, `object` and `cause`. `action` takes a comma-separated list or a prefix such as `portaliq.*`. Any other filter is refused (400), so a typo never counts the whole trail.
- A `grouped` section groups by `action`, `user`, `userName`, `register`, `schema`, `object`, `objectUuid` or `cause`. A `series` section counts per interval of the entry's `created`. A `total` section counts every entry. A `metric` section is refused for this source.
- The report period narrows the entry's `created`.

## Rights

The count runs with the rights of whoever renders the report, and a scheduled report runs as its owner. It reads the same scoped trail a non-admin user gets from `GET /api/audit-trails/readable`. An entry about an object you may not read is not counted, so two users can get different counts from the same template. An anonymous render is refused.

A period and filters that would need a very long walk of the trail are refused (400) with a request to narrow them. The report is never cut short, because a partial count would look complete.

Every output format renders these sections, because they answer in the same shape as sections over objects.
