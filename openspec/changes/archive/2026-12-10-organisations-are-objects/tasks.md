# Tasks

## 1. The projection

- [x] 1.1 `OrganisationObjectSourceProvider`, read-only, following
      `GroupObjectSourceProvider`.
- [x] 1.2 An `nc-organisation` row in `NcEntitySemanticMap` on the always
      available `directory` register.
- [x] 1.3 Property definitions in `SeedDirectoryVirtualSchemas`, kept in step
      with the provider's projected set — a property declared and not projected
      reads as permanently empty, and one projected and not declared is
      discarded by the store without a word.
- [x] 1.4 Register the provider in DI and in the provider list.

## 2. The limits

- [x] 2.1 Read-only: no write path through the object API.
- [x] 2.2 Identity facet only; no quota, users, groups or authorization.
- [x] 2.3 Scoped to the acting user, with absent and denied indistinguishable.
- [x] 2.4 A merged-away organisation is not offered: it owns nothing, and
      listing it invites a reference to a record that is not a usable target.
      `find()` still resolves one THROUGH the merge, so a reference stored
      before a merge keeps working.

## 3. Tests

- [x] 3.1 Ten unit tests covering the projected set, the omissions, the merge
      exclusion, search, and the anonymous case.

## 4. Verified live

- [x] 4.1 `GET /api/objects/{directory}/{nc-organisation}` returns the
      organisation with its identity facet.
- [x] 4.2 The same call unauthenticated returns `total: 0` — not an error, and
      not a row.
- [x] 4.3 `find` by uuid returns the organisation.
- [x] 4.4 Seeding on a clean row creates the schema WITH its properties and
      links it to the directory register.
- [x] 4.5 THE PREMISE ITSELF, which the rest of this list does not prove. A
      leaf property repointed to `{"$ref": "nc-organisation"}` resolves:
      `publication.organization` read plain returns the raw uuid, and read with
      `_extend[]=organization` inlines the organisation's identity facet from
      OpenRegister's own record. That is exactly what the leaf `organization`
      schemas were there to provide.

      Worth stating separately because everything above only proves the
      projection can be READ. A projection that reads fine and cannot be
      `$ref`'d would have satisfied every other check on this list and been
      useless for the one thing it exists to do.

⚠️ `ensureSchema()` reuses an existing schema and never updates it, by design.
A property added to `SCHEMA_PROPERTIES` therefore does NOT reach an instance
that already seeded that schema. Verified by deleting the row and re-running the
repair step. Any future property change needs its own migration.

## 5. What this unblocks, and does not do

- [x] 5.1 Repoint opencatalogi's `publication.organization` and
      `catalog.organization` at `nc-organisation`, then retire its own
      `organization` schema.
  - Done in opencatalogi (checked 5 Dec 2026, or-05, development 29e4762): `lib/Settings/publication_register.json` gives `publication.organization` and `catalog.organization` `"$ref": "nc-organisation"` (uuid, resolved against OpenRegister's shared organisation), and the register carries no `organization` schema any more; rights follow the named organisation (opencatalogi#3523, e2e #3527).
- [x] 5.2 The same for stackiq, which additionally needs a home for the nine
      properties Organisation has no column for (`xml`, `contactsUid`,
      `contactpersonen`, `deelnames`, `participants`, `samenwerkingtype`,
      `registeredBy`, `publicationDate`/`depublicationDate`).
  - Open (5 Dec 2026, or-05): where those nine properties live is a stackiq data-model decision (an extension object beside the organisation, or columns on it); stackiq's lane decides and builds it.
  - Done (8 Dec 2026): stackiq chose the extension object, `catalogOrganization` (stackiq
    stackiq-uses-the-shared-organisation 4.2, 17 properties, its identity facet a `$ref` to `nc-organisation`), and
    the migration ran on the laptop demo host (localhost-1; NC 34.0.0 + PostgreSQL 16, this repo's main 9491864d,
    stackiq development 5221dc5): profiles 5 written / 0 failed, adopt 5 skipped (already Organisations under the
    same uuids), `prune-retired --app stackiq --slug organization --apply --force` Pruned=1 (5 objects), not-found
    afterwards; stackiq's organisation source is `directory` / `nc-organisation` (stackiq#2569, #2570, #2572, #2578).
