# A matrix row grants `handle` on a schema that declares it

## Why
`DepartmentMatrixCompiler::actionsOf()` resolves every row's `handle` without the verbs anyone claimed, so it always
compiles to `update` (the D-3 fallback). A schema that declares `handle` in `x-openregister-action` and answers it
under its own `authorization.handle` key (dossiq's case schema: the assignee) can therefore never admit anyone to
`handle` through its matrix, even when a rights row names the verb. Seen in the ministry demo: a case type rights row
`Directie Beleid, $ownTeam, read/update/handle` compiled to `update` only, and every dossiq gesture (lifecycle,
starting documents) answered 403 for the team's staff.

## What changes
- A schema's own declared actions count as claimed verbs when its matrix compiles: a row's `handle` compiles to
  `handle` on such a schema.
- Schemas that do not declare `handle` keep the fallback to `update`, unchanged.

## Impact
- `lib/Service/Rbac/DepartmentMatrixCompiler.php` (one call), a unit test.
- Generic: any schema that declares `handle` can grant it per matrix row. Rows that named `handle` get what they said.
