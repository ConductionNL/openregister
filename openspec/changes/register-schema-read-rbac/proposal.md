# Reading a register or a schema checks the reader's role

## Why

`openspec/specs/authorization-rbac/spec.md` says read-path RBAC on registers and
schemas is enforced by default. The code does not do it. `RegisterMapper::find()` and
`SchemaMapper::find()` accept `_rbac` (default `true`) and pass it into
`RegisterLookup` / `SchemaLookup`, but nothing reads the flag: only create, update and
delete call `verifyRbacPermission()`. `ApplicationMapper` already checks reads.

A user whose organisation restricts reading registers or schemas to some groups can
still load every definition today.

## What changes

- `find()` on both mappers calls `verifyRbacPermission('read', 'register'|'schema')`
  when `_rbac` is true, before the request cache is consulted, so a cached row never
  skips the check.
- Every caller that reads a definition only to do other work (serve or authorize an
  object, run a job, import a configuration) passes `_rbac: false` with a one-line
  comment that says why. The inventory of those callers is `callers.md`.
- The definition endpoints (`RegistersController`, `SchemasController`) keep the
  default and so refuse with 403.

## Impact

- Who is affected: only organisations that configure a `read` rule for `register` or
  `schema`, and anonymous callers without a `public` grant. With enforcement off, no
  active organisation or no rule, a signed-in user is allowed as today
  (`EntityRbacTrait::organisationPolicyAllows`). Admins and CLI are always allowed.
- Risk: a caller left on the default inside an object read would refuse that object
  read for such users. That is why the callers are flipped first (design.md).
