# Objects can be created in a schema that defines its own id property

A schema may define a property named `id`. Creating an object in it used to fail with a database error on PostgreSQL, because the object's UUID was written into the schema's own `id` column. A posted `id` was also read as the object's identifier and dropped from the data.

The identifier is now only `@self.id`, `@self.uuid` or the UUID in the URL when the schema owns an `id` property. The top-level `id` is data, is stored in the schema's column and is returned as posted. The UUID is never written to that column.

Spec: `specs/object-create/spec.md`. Story: ConductionNL/openregister#17203.
