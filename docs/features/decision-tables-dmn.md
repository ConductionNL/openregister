# Decision tables in DMN

A decision table in the `decision-tables` register can leave OpenRegister as a DMN 1.3 file and come back from one. Use it to draw or review a table in a DMN modeler (Camunda Modeler, for example), or to move a table between instances.

## Export a table

`GET /api/decision-tables/{id}/dmn` returns the table as a `.dmn` file. `{id}` is the table's key or uuid.

- You need read access to the table. A table you cannot read answers 404, the same as one that does not exist.
- The file holds one `decision` with one `decisionTable`, and validates against the OMG DMN 1.3 schema.
- A set written `in ("NL", "BE")` is written the DMN way, `"NL", "BE"`.
- The table's own JSON rides along in `extensionElements`, so importing the file here gives back exactly the same table.

## Import a file

`POST /api/decision-tables/import/dmn` with the file in `xml` (or as a `file` upload, or as the raw body). A file with more than one decision needs `decision`: the id or name of the one to import.

| Answer | When |
| --- | --- |
| 201 | The table is stored. The body holds its `uuid`, the `table` and the `report`. |
| 422 | Something in the file cannot be run. Nothing is stored; the `report` names each element and why. |
| 409 | A table you can read already has that key. Change the decision id, or update that table. |
| 403 | The register does not let you create tables. |

The import takes what the evaluator runs: hit policy UNIQUE, FIRST, PRIORITY, ANY or COLLECT (without aggregation), unary tests on the inputs, plain values (text, a number, true, false or null) as outputs, and the types string, number, integer, boolean and date. A DMN list of values (`"NL","BE"`) becomes the set `in ("NL", "BE")`.

Everything else is refused by name, never dropped: an aggregation, RULE ORDER and OUTPUT ORDER, annotation columns, input values, default outputs, input data and requirement links, and an output that is an expression. The table then goes through the same check as a save, so the import refuses exactly what saving the table would. The diagram layout of the file is skipped with a note.

A file exported here and edited elsewhere no longer matches its OpenRegister copy. The import then reads the DMN elements and says so in the report.

The file is read without the network: a file with a document type declaration is refused, and no external entity is ever resolved.

## A round trip

1. `GET /api/decision-tables/parcel-carrier/dmn` and save `parcel-carrier.dmn`.
2. Open it in a DMN modeler, add a rule, save.
3. Change the decision id (two tables cannot share a key), then `POST /api/decision-tables/import/dmn` with the file.
4. A flow's decision-table step can name the new key straight away.
