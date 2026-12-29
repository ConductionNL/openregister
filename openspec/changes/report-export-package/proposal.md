# Rows mapped to an export package

## Why
Feeds such as a publication package or a subsidy register feed prescribe their own structure and required fields. Apps build them in their own code today. Engine extension E9 of the report inventory (story ConductionNL/openregister#17483, split from #17171).

## What changes
- A template MAY carry an `export` mapping: `elements`, keyed by element path, each naming the row field it is filled `from` and whether it is `required`. A path with dots nests (`meta.date`).
- Rendering a template with format `package-json` reads the objects of the template's data source, narrowed to the period, with the caller's rights and only the mapped fields. It answers one mapped element per object, in a JSON list.
- Before anything is produced, every required element is checked on every row. A row without one refuses the render, naming each such row and its missing elements.
- Rendering with format `package-xml` writes the same mapping as XML (story ConductionNL/openregister#17484). The mapping's `xml` block names the `root` element, the `row` element written once per row and an optional default `namespace`. Each element is a child element of the row, nested by its path, or, with `attribute: true`, an attribute of its parent element. Values are escaped, and the same required-field check refuses an incomplete package.
- A mapping in which one path is a value and also the parent of another (`meta` and `meta.date`), or a path with an empty step, is refused for both formats.

## Out of scope
A schema file the package is validated against, and paging very large packages.
