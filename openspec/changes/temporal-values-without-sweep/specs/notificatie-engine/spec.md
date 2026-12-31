# Notificatie engine: no temporal sweep

## MODIFIED Requirements

### Requirement: Periodic sweeps are bounded and watermarked

Periodic object-sweep jobs SHALL bound per-run work with a batch cap and a
watermark/cursor, and SHALL NOT load a full object/case set into memory on every
tick. This covers DPIA detection and name warmup. Temporal calculations are not
swept: their crossings fire at moments armed when the object is saved (computed-fields).

#### Scenario: Temporal crossings are read from an index of due moments
@e2e exclude a server-side rule (computation, validation, authorisation or storage) with no screen of its own

- **WHEN** the moment worker runs on an instance with a large temporal schema
- **THEN** it reads only the moments whose instant has passed, through an index on that instant
- **AND** it does so in bounded batches, not a full-table load
