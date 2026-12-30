# The empty group and the share per group

A grouped section counts objects per value of its `groupBy` field. Two options
make it read as a report people know:

- `emptyLabel`: the objects without a value in that field (missing, empty or an
  empty string) count in one group with this label, for example "Unassigned".
  Without it, they keep the key the engine gives them.
- `share: true`: every group also carries `share`, its count divided by the
  section's total, rounded to four decimals. The empty group counts too, so the
  shares add up to 1. A section without objects gives 0. Only a `count` section
  gives a share; another metric is refused, naming the section.

```json
{
  "key": "casesPerArea",
  "title": "Cases per area",
  "type": "grouped",
  "groupBy": "district",
  "metric": "count",
  "emptyLabel": "No location",
  "share": true
}
```

The share is taken before `limit` cuts the groups, so it is a share of the whole
section, not of the groups shown.
