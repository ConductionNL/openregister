# Lane or-schema-sources-l3: GGM v3.0.0 adapter with relations and inheritance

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

## Your work: tasks.md section L3
Precondition: L1 and L5 merged on origin/main (`RdfGraphMapper` exists). If not, write `accounts/waiting/or-schema-sources-l3` and end. Source: github.com/Gemeente-Delft/Gemeentelijk-Gegevensmodel, `v3.0.0/jsonschema/` (146 files, classes in `$defs`, no relations) plus Turtle for relations, cardinality and `rdfs:subClassOf` (model-wide `Linked Data.ttl`, 28.9 MB, streamed, never into an EasyRdf graph; shapes file preferred when present). Paths contain spaces and commas: URL-encode. Measure and report peak memory on the shapes file.

Branch: `feature/schema-import-external-sources-l3 (from origin/main)`.

## Hand back
Append `<UTC> or-schema-sources-l3 (pool <worker>) READY openregister#<pr> <sha> (<one line: what landed, check:strict result>)` to accounts/COORDINATOR-QUEUE.md.
Then say finished (the worker creates accounts/done/or-schema-sources-l3).
