# Report computed metrics

A `metric` section of a report template computes one figure from aggregations of the template's data source. The expression is parsed, never run as code: it knows numbers, `+ - * /`, brackets, `COUNT`, `SUM`, `AVG`, `MIN`, `MAX`, `DATEDIFF` and `ANNUALISE`.

```json
{
  "name": "Sales",
  "dataSource": { "register": "crm", "schema": "lead" },
  "dateField": "created",
  "sections": [
    {
      "key": "conversion",
      "type": "metric",
      "title": "Conversion per owner",
      "groupBy": "owner",
      "expression": "COUNT(status='won') / COUNT(*) * 100",
      "decimals": 1,
      "unit": "%"
    },
    {
      "key": "billable",
      "type": "metric",
      "title": "Billable amount",
      "expression": "SUM(hours) * AVG(rate)",
      "decimals": 2
    },
    {
      "key": "arr",
      "type": "metric",
      "title": "Annual recurring revenue",
      "expression": "ANNUALISE(SUM(monthlyAmount))",
      "decimals": 2
    }
  ]
}
```

- **Per group.** With `groupBy`, the expression is evaluated once for every value of that field. Each aggregation in it runs once, grouped. A group an aggregation has no row for counts as 0 there, and a division by zero leaves that group's value empty.
- **To the cent.** The result is rounded to `decimals` (0 to 6, default 1), so `decimals: 2` gives an amount to the cent.
- **A condition on a sum.** `SUM`, `AVG`, `MIN` and `MAX` take a condition after a comma, as `COUNT` does: `SUM(total, status!='refunded')` sums only the objects that meet it. `SUM(total, status!='refunded') - SUM(total, status='refunded')` is net sales, also per group in a grouped section's calculated columns. A condition on a field the section's schema does not have is refused, naming the field, before any object is read.
- **Annualise.** `ANNUALISE(expr)` multiplies a monthly figure by 12. A second argument scales from another period: `'quarter'` (4) or `'week'` (52).
- `DATEDIFF`, `SUMEXPR`, `MEDIAN`, `P<n>`, `WITHIN` and `GROUPS` have no grouped form; a section that combines one of them with `groupBy` is refused. `SUMPRODUCT` is grouped only inside a grouped section's calculated columns (below).

## Calculated columns in a grouped section

A grouped section can list several columns per group, some of them calculated. An entry of `metrics` with an `expression` is evaluated once per group, over the objects the caller may read; `decimals` rounds it and `as` names the column. A column that cannot be computed for a group (a ratio over an empty denominator) reads 0.

```json
{
  "key": "queries",
  "type": "grouped",
  "groupBy": "query",
  "metrics": [
    { "metric": "sum", "field": "clicks", "as": "clicks" },
    { "metric": "sum", "field": "impressions", "as": "impressions" },
    { "expression": "SUM(clicks) / SUM(impressions)", "decimals": 4, "as": "ctr" },
    { "expression": "SUMPRODUCT(position, impressions) / SUM(impressions)", "decimals": 1, "as": "position" },
    { "expression": "COUNT_DISTINCT(page)", "decimals": 0, "as": "pages" }
  ],
  "orderBy": [{ "as": "clicks" }, { "as": "impressions" }],
  "limit": 50
}
```

- **Ordered on columns.** `orderBy` as a list names columns by their `as` key; each entry sorts descending unless it says `"direction": "asc"`. A tie falls to the next entry, then to the group key ascending.
- **Cut.** `limit` keeps the first groups after that order, and the section reports `groupCount`, the number of groups before the cut.
