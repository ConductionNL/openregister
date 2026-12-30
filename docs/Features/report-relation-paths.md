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

How it works:

- The related objects are read once per section, for all objects of the section together. A render never reads them one object at a time.
- They are read with the rights of the person who renders the report.
- An object whose relation is empty, points to an object that no longer exists, or points to an object the reader may not see counts under the group `unknown`. Nothing of that related object appears in the report. The same holds when the reader may not see the related schema at all: the report still renders.
- A path reads one field of one related object in the same register:
  - `person.address.city` is refused, because the related field is itself a path.
  - A relation that holds a list of objects (one-to-many) is refused.
  - A relation whose schema lives in another register is refused.
  Each refusal names the path or relation, so the template can be corrected. Metadata of the related object, such as `person.@self.created`, is allowed.
- A section grouped by a relation path counts objects; other metrics are refused.
- A name without a dot, and metadata such as `@self.created`, keep their usual meaning.

A calculated metric can use a related date in `DATEDIFF`, for example `DATEDIFF(caseType.deadline, closedAt)`; an object without that related value is left out of the average, as an object without one of its own dates is.
