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
- **Paths.** A path may not have an empty step (`meta..date`), and a path that holds a value may not also be the parent of another (`meta` and `meta.date`).

## As XML

Add an `xml` block to the same mapping and render with `format=package-xml`. It names the `root` element, the `row` element written once per object and, optionally, a default `namespace`. An element marked `"attribute": true` becomes an attribute of its parent element: of the row element for a path without dots, of `meta` for `meta.office`.

```json
"export": {
  "xml": { "root": "publications", "row": "publication", "namespace": "https://example.org/publications" },
  "elements": {
    "id": { "from": "@self.uuid", "attribute": true },
    "title": { "from": "title", "required": true },
    "meta.date": { "from": "publishedAt", "required": true },
    "meta.office": { "from": "office", "attribute": true }
  }
}
```

```xml
<?xml version="1.0" encoding="UTF-8"?>
<publications xmlns="https://example.org/publications">
  <publication id="5f0c...">
    <title>Decision A &amp; B</title>
    <meta office="North">
      <date>2026-12-01</date>
    </meta>
  </publication>
</publications>
```

Every value is escaped, and characters XML cannot carry are left out, so the file is always well-formed. A list of plain values repeats its element (an attribute joins them with spaces), `true` and `false` are written as words, and any other structure is written as JSON text. The required check is the same as for JSON: an object without a required element refuses the whole file. A mapping without `xml.root` or `xml.row`, or with a name that is not an XML name, is refused before anything is read.
