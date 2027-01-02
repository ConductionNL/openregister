# Counting what one data source has and another lacks

A `metric` or `grouped` section can count the members of one data source that
have no match in another. A typical use is an acknowledgements report: each
request object lists the users who must read an announcement version, each
receipt object records that one user confirmed one version. "Pending" is the
expected readers minus those who confirmed.

```json
{
  "key": "pending",
  "title": "Pending confirmations",
  "type": "grouped",
  "groupBy": "version",
  "difference": {
    "from": { "schema": "request", "expand": "audience" },
    "subtract": "receipt",
    "on": [ { "from": "audience", "subtract": "user" }, "version" ]
  }
}
```

- `from` is the section's source: a schema slug, or `{schema, register, expand}`.
  The section's filters and period apply to it.
- `subtract` is a schema slug, or `{schema, register}`. The register defaults to
  the section's. It is read in full, whatever the period.
- `on` lists the key fields: a field both sources share, or `{from, subtract}`
  naming one field of each. A related object compares by its id.
- `from.expand` names a key field of `from` that holds a list; every distinct
  value is one member. An empty list has no members.

Each group counts the members whose key values no `subtract` object has. A
member with an empty key counts as missing. With `"type": "metric"` the section
gives the total.

## Overdue

Add a `condition` to count only the members of `from` objects that meet it:

```json
{ "key": "overdue", "type": "grouped", "groupBy": "version", "condition": "deadline < TODAY", "difference": { "...": "as above" } }
```

## Rights

Both sources are read with the rights of the user who renders the report:
objects the user may not read are neither counted nor used to subtract.

## Refused

A `difference` on a section that is not `metric` or `grouped`, with a `metric`
other than `count`, with `conditionalShare`, or without `from`, `subtract` or
`on`, is refused when the template is checked, before anything is read.
