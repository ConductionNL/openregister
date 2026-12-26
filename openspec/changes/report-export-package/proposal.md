# Rows mapped to an export package

## Why
Feeds such as a publication package or a subsidy register feed prescribe their own structure and required fields. Apps build them in their own code today. Engine extension E9 of the report inventory (story ConductionNL/openregister#17483, split from #17171).

## What changes
- A template MAY carry an `export` mapping: `elements`, keyed by element path, each naming the row field it is filled `from` and whether it is `required`. A path with dots nests (`meta.date`).
- Rendering a template with format `package-json` reads the objects of the template's data source, narrowed to the period, with the caller's rights and only the mapped fields. It answers one mapped element per object, in a JSON list.
- Before anything is produced, every required element is checked on every row. A row without one refuses the render, naming each such row and its missing elements.
- The XML output of the same mapping is story ConductionNL/openregister#17484.

## Out of scope
XML (its own story), a schema file the package is validated against, and paging very large packages.
