## Why

The historic register import (`POST /api/registers/{id}/import?historic=true`, object-lifecycle "An administrator can import historic data in its own states") lets an administrator bring data from another system in its own states. What it cannot carry is the record's own past: who changed what, and when, in the system it comes from. Every imported object starts its audit trail on the day of the import, written by the administrator who ran it.

That loses data an organisation is often obliged to keep. A Jira project moved into dossiq cases has a changelog per issue (status, assignee, priority, field edits, each with author and time); a case file moved from a legacy zaaksysteem has its own mutation history. Today a migration can only flatten that history into a text field or drop it. The audit trail is the native, sealed place for it, and the import is the only writer that knows the rows are historic.

## What Changes

- A row of a historic import MAY carry `@self.history`: a list of past changes `{action, at, user, userName?, changed?}`, oldest first.
- For each entry the import writes one audit trail row for the imported object, with the entry's action, author and field changes, and the original moment in a new `occurredAt` column. The row's own `created` stays the moment of the import, so the hash chain keeps its write order and retention runs from when the row entered the trail.
- Each such row carries `cause: "import"` and the import's `importJobId`, so the history of an object always shows that these entries were brought in, not made here, and an import rollback removes them with the objects.
- The object's history view and the audit list sort by `occurredAt ?? created` and show the original author; a historic entry is marked as imported.
- Without `historic=true`, or for a caller who is not an administrator, `@self.history` is refused with 400 (not silently ignored), so nobody can backdate a trail through an ordinary import.
- Schema change: a nullable `occurred_at` column on `openregister_audit_trails`, with a migration; `occurredAt` is part of the hashed entry data.

Dependent apps: none need to change. dossiq's and pipelinq's import routes (jira-migration, crm) can start sending `@self.history`; opencatalogi and softwarecatalog do not use the historic import.
