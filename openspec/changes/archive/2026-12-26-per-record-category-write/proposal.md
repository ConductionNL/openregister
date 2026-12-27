# Proposal: per-record-category-write

## Why

A schema may let one record override its selectielijst category through an object property
(`archive.classificationProperty`, or `categoryProperty` in `x-openregister-archival`), and every
save validates and re-derives that override. A records manager can only use it by editing the
record, which needs write rights on the register, and the change is not recorded as an archival
act. DocuDesk's retention engine asked for a guarded per-record category write
(ConductionNL/openregister#2030, OPENREGISTER-FIXES batch 18).

## What changes

- `PUT /api/archival/objects/{id}/classification` with `classification` and `reason`, for the
  `archivaris` group and administrators. It writes the schema's override property through
  `RecordRetentionStampsInterface::applyClassification()`, the method every save uses, stores the
  record and records an `archival.classification_set` audit row with the old and new category and
  the reason.
- No new storage and no second validation path: an unknown category is refused (422) and a record
  already nominated keeps its category (409), exactly as on a save.

## Not in this change

- A schema that declares no override property keeps refusing a per-record category (409); turning
  the override on stays a schema decision.
