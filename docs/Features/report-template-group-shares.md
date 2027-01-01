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

## The share of a conditional count

A grouped section with a `condition` counts only the objects that meet it. Set
`conditionalShare: true` to give each group the share of its objects that do:

- `count`: the objects of the group you may read.
- `conditionalCount`: those that meet the condition.
- `conditionalShare`: `conditionalCount` over `count`, rounded to four decimals;
  0 for a group with no objects.

`value` stays the conditional count. Both counts are over the objects the
reading user may read. The option needs a grouped section with a `condition`
and is refused together with `emptyLabel` or `limit`. The JSON output carries
the three fields; the HTML, PDF and spreadsheet writers print the group's key
and value.

```json
{
  "key": "lateConsultations",
  "type": "grouped",
  "groupBy": "advisoryBody",
  "condition": "status = 'late'",
  "conditionalShare": true
}
```

## Flagging groups above a threshold

A section with `conditionalShare: true` can add `threshold: {"app": "dossiq", "key": "lateShareLimit", "default": 0.2}`.
Each group then carries `aboveThreshold` (true when its share is above the limit), and the section names the
threshold it used. The limit is read from that app setting; the default applies when the setting is not set.
Only settings listed in the OpenRegister setting `report_readable_settings` (a JSON list such as
`["dossiq.lateShareLimit"]`) can be read. A template that names any other key is refused when the report is generated, before anything is read, with an error that names the key. The section output includes the value used (`threshold.value`), so anyone who can render the report sees the value of a listed setting: list only settings that are fine to show. A setting that is not a number from 0 to 1 is ignored and the default applies.
