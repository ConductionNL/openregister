# A demo import fills the app's own schemas

## What was wrong

Fleet apps ship their demo data as a mock register (`x-openregister.type: mock`)
and import it on request under their own app id with `.demo` appended
(`<app>.demo`), so the demo import's version gate stays apart from the app's
own configuration. A generated mock register names the app's register by slug
and lists no schema ids; its `components.schemas` repeat the app's schemas.

Without a schema list on the register, `ImportHandler` resolved every schema by
application. No schema belongs to `<app>.demo`, so it created a copy of each
one (filinq: 24 copies, `template` among them) and the register update linked
the copies into the app's real register. The demo objects landed in the copies,
which the app's configured `<x>_register` / `<x>_schema` never read: filinq's
render endpoint answered 404 for the learniq templates, learniq's results
overview stayed empty. The same import also rewrote the app's register type
to `mock` (the configuration's type is inherited by its register), so the app's
real register read as demo data.

## What changes

When a `type: mock` configuration names only registers that already exist, the
import:

- finds each shipped schema among those registers' own schemas by slug, and
  creates or updates no schema;
- leaves the registers as they are (no type, version or schema-link write);
- reports a schema slug the registers do not hold as skipped, and does not
  import its objects, so they cannot fall back to another app's same-slug
  schema.

A mock configuration for a register that does not exist yet imports as before:
it creates its own register and schemas. The demo import keeps its own app id
and version key.

Decision: coordinator, 29 Nov 2026 08:05Z (option a of the filinq finding of
07:56Z). Removing twin schemas an earlier demo import left behind is a runbook
step; this change deletes nothing.
