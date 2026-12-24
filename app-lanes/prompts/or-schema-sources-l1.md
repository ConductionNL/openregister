# Lane or-schema-sources-l1: schema import from external sources, backend core

## The change
Repository ConductionNL/openregister. The design is the OpenSpec change `openspec/changes/schema-import-external-sources/` (proposal.md, design.md, specs/schema-import/spec.md, tasks.md, boards/), pushed on branch `feature/schema-import-external-sources` (design commit 9fb7eb36131, designed 22 Dec 2026, decisions by Ruben in design.md section 15). Read proposal, design and the spec delta in full, then your section of tasks.md. The design is binding; where the code disagrees with it, follow the code's reality and write the deviation in the PR body.

Summary: admins configure schema providers (presets: schemas.developer.overheid.nl "DON", GGM v3.0.0 from Gemeente-Delft, schema.org; custom: JSON Schema URL or GitHub folder, OpenAPI document, Objecttypen API, Turtle/JSON-LD/SHACL), users import a schema through a wizard as a local copy that keeps its provenance in `configuration.importSource`, and "Update from source" merges upstream changes (three-way merge, breaking-change gate). Fetching is live only (no snapshot fallback), always through `SafeFetchUrl`.

## Rules
- Own clone, one agent per clone. Kill processes by PID only, never `pkill -f`.
- While building: `hydra/scripts/diff-check.sh` only (NEW findings count, INHERITED do not). Before push, once: `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` and `npm run lint`. Every changed method gets unit tests and an `@spec openspec/changes/schema-import-external-sources/...` tag.
- OpenRegister traps the mapping must respect (they are REQ-SIE-004): a `"type": ["string","null"]` union silently drops the whole schema; an unknown `format` rejects the schema (only formats in `PropertyValidatorHandler::STRING_FORMATS`); adding a `format` to an existing property is a breaking change; schema.org markers use `x-schema-org`; undeclared properties are dropped on save; no presentation hints on schemas. Count schemas in vs out on every batch.
- Code is generic, named by what it does (no source-specific names outside the adapters). User-facing copy follows hydra `.claude/skills/writing/references/voice.md` (no em-dashes, no Title Case); Dutch and English l10n.
- Commits: Conventional Commits, NO trailers of any kind (no Co-Authored-By, no Assisted-by). Write `Refs #n`, never `Closes`.
- Branch model (accounts/BRANCH-MODEL.md, WORKER.md): PR to `main` from the branch named below, no `[skip ci]`, non-draft, `MERGE PLEASE` in the body. Never merge it yourself.

## Your work: tasks.md section L1
Providers store and controller, `SchemaDocumentFetcher`, the changed dialect interface, the reference resolver, mapper guard rails, provenance, routes (with the deprecated aliases for one release), the repair step `MigrateImportSourceSnapshots`, snapshot retirement, the nightly check job (L1.10), slug prefixes. The design lands separately in openregister#16753 (docs only, Ruben 22 Dec 2026): merge origin/main into your branch after #16753 merges so your PR shows only code. Your PR body carries a review map: one short section per tasks.md item (L1.1 to L1.10) naming its files and tests, so a reviewer can take the roughly 7,000 lines in slices. Publish the API contract exactly as design.md section 11 says, because lanes L2 to L7 build on it.

Branch: `feature/schema-import-external-sources (already exists with the design commits; check it out, build on top of it, merge origin/main in before opening the PR)`.

## Hand back
Append `<UTC> or-schema-sources-l1 (pool <worker>) READY openregister#<pr> <sha> (<one line: what landed, check:strict result>)` to accounts/COORDINATOR-QUEUE.md.
Then say finished (the worker creates accounts/done/or-schema-sources-l1).
