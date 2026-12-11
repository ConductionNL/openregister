# Tasks: query-referenced-schema-rows

- [x] Direction on `RelatedRowFilter`; parser reads `_referenced`
- [x] Clause joins forward; applier and search handler apply both keys
- [x] Camel-case property to snake-case column in the clause
- [x] Unit tests: parse, forward join (columns and JSON), camel case, applier with the referenced schema's RBAC
- [x] nextcloud-vue: no change needed; (verified 2026-11-30 in dossiq, sandbox NC 34 + PostgreSQL 16, OpenRegister main 12774b4c with the unrelated #11489/#11490 applied, dossiq development 370a20ed built: the case page of the grant case "Subsidie buurtfeest Oosthaven" sends `GET /api/v1/objects/dossiq/subsidieBeschikking?…&_referenced[subsidieAanvraag][subsidieaanvraag][case]=<case uuid>` exactly as dossiq's manifest writes the key, OpenRegister answers 200 with total 1, and the Grant decisions card lists the one beschikking (EUR 2,000.00) reached through its application.) a filter key `_referenced[...]` passes through as written (verify in the consuming app)
