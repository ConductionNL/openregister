# Hide small groups in a report

A report on people can name one person when a group is small. Add `minGroupSize` to a grouped section that counts:

```json
{
  "type": "grouped",
  "groupBy": "channel",
  "minGroupSize": 5
}
```

- A group with fewer than 5 objects shows `< 5` instead of its number. Every writer (csv, xlsx, ods, html, pdf) prints it as given.
- When exactly one group is hidden, the smallest other group with a count is hidden too. Otherwise the hidden number could be worked out from a total by subtraction.
- A group with 0 stays 0. A listed row with no objects is not a person.
- `minGroupSize` is a whole number of 1 or more.

The option is refused (the render fails, naming `minGroupSize`) on any section that cannot honour it, so a template never looks protected when it is not: a pivot (`columnBy`), a status history, a series, a total, a metric, and a section that sums, averages or takes a minimum or maximum.

One limit: when the only counted group is the hidden one, nothing else can be hidden. A report total shown next to it would still reveal that count.
