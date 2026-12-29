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
- **Annualise.** `ANNUALISE(expr)` multiplies a monthly figure by 12. A second argument scales from another period: `'quarter'` (4) or `'week'` (52).
- `DATEDIFF`, `SUMPRODUCT`, `SUMEXPR`, `MEDIAN`, `P<n>`, `WITHIN` and `GROUPS` have no grouped form; a section that combines one of them with `groupBy` is refused.
