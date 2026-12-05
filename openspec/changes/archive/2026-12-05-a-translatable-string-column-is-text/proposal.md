# A translatable string column is text

## Why
A translatable string property is stored as a language map, `{"nl":"Stichting of vereniging"}`. Its column was sized by the
property's `maxLength`, which bounds each text, not the stored map. On PostgreSQL a value near the limit is refused:
Dossiq's `caseType.shortName` (`maxLength: 30`) made a case-type package with the short name "Stichting of vereniging"
fail with `value too long for type character varying(30)`. MySQL in strict mode refuses it the same way.

## What changes
- The magic-table column of a string property with `translatable: true` is TEXT, whatever its `maxLength` or `format`.
- `maxLength` keeps validating each text.

## Out of scope
- Widening an existing VARCHAR column of a translatable property in place. A fresh table, or a new column, gets TEXT.
