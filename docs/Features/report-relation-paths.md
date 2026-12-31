# Report relation paths

A report section can read a field of a related object. Write the field as `<relation>.<field>`: the first part is a property of the source schema that references another schema, the rest is a field of the related object.

Count registrations per department of the person they belong to:

```json
{
  "name": "Registrations per department",
  "dataSource": { "register": "hr", "schema": "registration" },
  "sections": [
    { "key": "perDepartment", "type": "grouped", "title": "Per department", "groupBy": "person.department" }
  ]
}
```

Here `person` is a property of `registration` with a `$ref` to the person schema, and `department` is a field of the person.

Sum ledger line amounts per task field of the line's account:

```json
{ "key": "perTaskField", "type": "grouped", "title": "Per task field", "groupBy": "accountRef.taskField", "metric": "sum", "field": "amount" }
```

`amount` is read from the line itself; only the group key comes through the relation. Lines whose account is empty, gone or hidden from the reader are summed under `unknown`.

Add `"columnBy": "side"` to split each task field into a debit and a credit sum. The section then returns a pivot like any section with `columnBy`: a cell per task field and side, a total per task field and a total per side. `columnBy` may be a plain field or a relation path itself, and listed `rows` come first, as elsewhere.

How it works:

- The related objects are read once per section, for all objects of the section together. A render never reads them one object at a time.
- They are read with the rights of the person who renders the report.
- An object whose relation is empty, points to an object that no longer exists, or points to an object the reader may not see counts under the group `unknown`. Nothing of that related object appears in the report. The same holds when the reader may not see the related schema at all: the report still renders.
- A relation may point at a schema in another register, for example case types kept in a catalogue register. The related objects are then read in the first register holding that schema that the reader may see, still with the reader's rights. A related object the reader may not read matches no rule and counts under `unknown`.
- A path reads one field of one related object:
  - `person.address.city` is refused, because the related field is itself a path.
  - A relation that holds a list of objects (one-to-many) is refused.
  Each refusal names the path or relation, so the template can be corrected. Metadata of the related object, such as `person.@self.created`, is allowed.
- A section grouped by a relation path counts objects, or sums, averages, or takes the minimum or maximum of a field of its own objects (`metric` `sum`, `avg`, `min` or `max` with a `field`). Values of that field that are not a number are left out; a group without a number has `0` as its sum and no value for the others. Any other metric, a missing `field`, or a `field` that is itself a relation path is refused before anything is read.
- A name without a dot, and metadata such as `@self.created`, keep their usual meaning.

## Filter and date through a relation

A filter and the `dateField` can read a related object too. Sum the sales lines of settled transactions in the period, per department, when only the transaction carries the status and the date:

```json
{
  "name": "Sales per department",
  "dataSource": { "register": "sales", "schema": "line", "filters": { "transaction.status": "settled" } },
  "dateField": "transaction.settledAt",
  "sections": [
    { "key": "perDepartment", "type": "grouped", "groupBy": "person.department", "metric": "sum", "field": "amount" }
  ]
}
```

- A filter on a relation path takes a value (equal), a list (one of) or the operators `eq`, `ne`, `gt`, `gte`, `lt`, `lte` and `in`. Any other operator is refused, naming the path.
- A line counts in the period by its related object's date.
- A line whose relation is empty, points to an object that no longer exists or to one the reader may not see is left out, not counted under `unknown`.
- A `series` section counts the rows per interval of the related date, with every interval of the period present.
- It works in a series, a total and a grouped section, with or without `columnBy`. In a grouped section on a plain field, a line without a value for that field counts under `unknown`.
- A calculated metric is answered from the kept rows too, with or without `groupBy`, for `COUNT`, `SUM`, `AVG`, `MIN` and `MAX` with their own conditions. Other calls (`DATEDIFF`, `MEDIAN`, `SUMEXPR` and the like) and other section types, such as a histogram, are refused for now, with a message saying so.

A calculated metric can use a related date in `DATEDIFF`, for example `DATEDIFF(caseType.deadline, closedAt)`; an object without that related value is left out of the average, as an object without one of its own dates is.
