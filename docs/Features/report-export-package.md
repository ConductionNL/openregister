# Report export packages

A feed such as a publication package prescribes its own structure and the fields every entry must have. A report template can produce one with an `export` mapping, without app code.

```json
{
  "name": "Publications December",
  "dataSource": { "register": "publications", "schema": "publication", "filters": { "status": "published" } },
  "dateField": "publishedAt",
  "export": {
    "elements": {
      "title": { "from": "title", "required": true },
      "meta.date": { "from": "publishedAt", "required": true },
      "meta.office": { "from": "office" },
      "meta.created": { "from": "@self.created" }
    }
  }
}
```

Render it with `POST /api/reports/generate` and `format=package-json`. The answer is a JSON list with one element per object of the data source in the period, for example `{"title": "Decision A", "meta": {"date": "2026-12-01", "office": "North"}}`.

- **Elements.** Each key is an element path, and a dot nests (`meta.date`). `from` names the object's field, or `@self.<name>` for its metadata. An element without a value is left out of that entry.
- **Required.** Every element marked `required` is checked on every object before anything is written. If an object lacks one, the render is refused with a message such as `row 2 lacks title, meta.date`, so a package is never silently incomplete.
- **Rights.** The objects are read with the rights of whoever renders the report, and only the mapped fields are read.
- XML output of the same mapping is planned separately.
