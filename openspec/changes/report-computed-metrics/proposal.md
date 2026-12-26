# Computed metrics between metrics and groups

## Why
Derived figures such as conversion rates, costs per unit or annual recurring revenue need arithmetic between aggregations, per group, and a way to annualise a monthly amount. Today a calculated metric is one number over the whole source, and apps compute the rest in their own code. Engine extension E14 of the report inventory (story 17178).

## What changes
- A `metric` section MAY name `groupBy`: its expression is then evaluated once for every value of that field, each aggregation in it run once, grouped. A group an aggregation has no row for counts as 0 there; a division by zero is empty (null) for that group.
- A new function `ANNUALISE(expr [, 'month'|'quarter'|'week'])` multiplies its expression by 12, 4 or 52.
- An amount times a rate (`SUM(hours) * AVG(rate)`) rounds to the section's `decimals`, so `decimals: 2` is to the cent.
- The expression stays a parsed grammar: nothing is evaluated as code.

## Out of scope
DATEDIFF per group (refused with a clear message), and references from one metric section to another section by key: a section's expression repeats the aggregations it needs. If that is needed later it becomes its own story.
