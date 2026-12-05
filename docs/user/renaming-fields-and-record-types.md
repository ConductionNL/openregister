# Renaming fields and record types

A field or a record type can get a new name without losing a single value. You do it on the schema page, in the **Migrations** tab. Every rename is previewed first, runs as a recorded migration, and can be rolled back once.

## Rename a field

1. Open **Schemas** and pick the schema.
2. Open the **Migrations** tab.
3. Choose **Rename a field**.
4. Pick the field under **Current name** and type the **New name**.
5. Press **Preview**. The line under the form says how many objects in a sample change, for example "18 of 20 sampled objects change".
6. Press **Run migration**.

The objects are migrated in the background, in batches. The run appears under **Runs** with the state **Running**, and **Completed** when every object is done.

What happens to the schema:

- Before any value moves, the schema declares the new name with the definition of the old field. A value needs a declared field to be stored, so this comes first.
- When the run completes without a failure, the old field is removed from the schema.
- If you declared the new field yourself before the rename, the schema is left as you made it.

## Rename the record type

1. Open the **Migrations** tab of the schema.
2. Choose **Rename the record type**. The current name is the schema's slug.
3. Type the new slug and press **Preview**. The line under the form says how many objects belong to the record type. Objects do not change: they point at their schema by id.
4. Press **Run migration**.

The rename runs at once. The old slug is kept in the schema's former slugs, and every other schema that links to this one (a `$ref` or `items.$ref` naming the old slug) is rewritten to the new slug.

### The old address keeps working

An app or link that still uses the old slug keeps getting answers. For example, after renaming `melding` to `signaal`:

```http
GET /index.php/apps/openregister/api/objects/meldingen/melding
```

still answers with the objects, and adds two headers that tell the caller to move:

```http
Deprecation: true
Link: </api/objects/meldingen/signaal>; rel="successor-version"
```

A register import that still names the old slug updates the renamed schema and creates nothing new.

## What the preview warns about

A rename changes data and schemas. It does not rewrite text that names the old field or slug somewhere else. The preview lists those places under **Still named here, not rewritten**:

- flows (their trigger, nodes and annotations),
- notification rules on a schema,
- saved views (their query and presentation).

Update them yourself after the run.

## Roll back

Each completed or failed run has a **Roll back** button under **Runs**.

- A field rename puts every object back as it was before the run, and the schema gets the old field back. An object somebody changed after the run is left alone and counted as a conflict.
- A record-type rename restores the slug, the former slugs and the rewritten links. A link somebody changed since is left alone and counted as a conflict.

A run can be rolled back once.

## Through the API

The tab drives these routes, which you can call yourself:

| What | Route |
| --- | --- |
| List runs | `GET /api/schemas/{id}/runs` |
| Preview | `POST /api/schemas/{id}/migrations/preview` with `{"plan": [...]}` |
| Run | `POST /api/schemas/{id}/migrations` with `{"plan": [...]}` |
| Roll back | `POST /api/schemas/{id}/runs/{run}/rollback` |

A field rename is the plan `[{"op": "rename", "from": "straat", "to": "straatnaam"}]`. A record-type rename is `[{"op": "renameSchema", "from": "melding", "to": "signaal"}]`, and it must be the only step in its plan.
