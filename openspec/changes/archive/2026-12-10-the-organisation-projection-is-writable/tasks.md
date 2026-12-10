# Tasks

## 1. The provider

- [x] 1.1 `OrganisationObjectSourceProvider` implements
      `WritableObjectSourceProvider`.
- [x] 1.2 `insert()` delegates to `OrganisationService::createOrganisation()`,
      then applies the remaining projected identity fields.
- [x] 1.3 `insert()` refuses without an acting user, and refuses an empty name
      rather than defaulting one.
- [x] 1.4 `update()` writes only the projected properties; anything else is
      ignored, matching what the store does with it anyway.
- [x] 1.5 `update()` requires `isOrganisationAdmin()`, and answers a denied write
      the way it answers an absent one so the projection is not an enumeration
      oracle. The difference is logged.
- [x] 1.6 `update()` does NOT follow a merge chain, and refuses a merged-away
      organisation.
- [x] 1.7 `remove()` refuses, naming merging as the operation that retires an
      organisation.

## 2. The annotation

- [x] 2.1 `NcEntitySemanticMap` carries an optional `writable` flag; only
      `nc-organisation` sets it.
- [x] 2.2 The seed writes `readOnly: false` for a writable row on create.
- [x] 2.3 The seed RECONCILES an existing schema whose annotation disagrees.
      Without this the flag reaches fresh installs only, and the whole change is
      inert on every instance that already seeded the schema.
- [x] 2.4 A failed reconcile logs at ERROR with the consequence, rather than
      degrading into `run()`'s generic warning.

## 3. Wiring

- [x] 3.1 `Application.php` injects `OrganisationService` into the provider.

## 4. Verification

- [x] 4.1 Unit tests for each of 1.2 through 1.7, including the negative cases.
- [x] 4.2 A test that the seed flips an ALREADY-SEEDED schema, which is the
      failure mode 2.3 exists for and the one a create-path test cannot see.
- [x] 4.3 Run the repair step against a live instance and read the schema's
      annotation back, because a passing seed test proves the code and not the
      migration. Then create and update an organisation over HTTP, and confirm a
      delete leaves it standing.

## 5. Not in this change

- [x] 5.1 Each app's own migration off its `organization` schema. This unblocks (not run: each consuming app migrates in its own repo)
      them; it performs none of them.
      Blocked (or-02, 5 Dec): each consuming app's own repository; HANDOVER in COORDINATOR-QUEUE.md, 07:46:06Z.
      Survey (or-x2, 5 Dec): pipelinq, decidiq and filinq (development) ship no `organization`
      schema in their registers, so they have nothing to migrate. The migrations that do exist are
      the apps' own changes: stackiq `stackiq-uses-the-shared-organisation`, opencatalogi
      `publications-reference-the-shared-organisation` (leased there). This change is archived
      when those land; it holds no code of its own.
      Landed (10 Dec 2026, or-a5): opencatalogi repointed `publication.organization` / `catalog.organization` at
      `nc-organisation` and dropped its schema (opencatalogi#3523); stackiq moved onto `catalogOrganization` + `nc-organisation`
      (stackiq#2569, #2570, #2572, #2578; migration run on the laptop demo host 8 Dec). Archived with organisations-are-objects.
- [x] 5.2 `ObjectsController::destroy()` resolves the uuid through `MagicMapper`
      before the object-source dispatch, so a delete on ANY virtual schema
      answers 404 rather than the read-only rejection, and `remove()` is never
      reached. Pre-existing, shared with every read-only projection, and the
      reason the delete refusal is tested at the provider rather than over HTTP.
      Done 5 Oct 2026 on branch `fix/object-source-delete-reaches-provider`:
      `ObjectService::deleteObject()` sends a sourced schema straight to the
      handler's provider dispatch after the schema's delete check, so the
      organisation projection answers with `remove()`'s own refusal and a
      writable database source deletes its row
      (`ObjectServiceDeleteOnObjectSourceTest`). 5.1 stays open, so this change
      is not archived.
