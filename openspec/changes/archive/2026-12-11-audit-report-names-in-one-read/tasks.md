# Tasks

- [x] 1.1 AuditReport reads the names of up to MAX_NAME_LOOKUPS objects in one cross-table read; a gone object stays nameless
- [x] 1.2 A failing cross-table read falls back to one find per object
- [x] 1.3 Unit tests: one read, no find per object, same names; fallback
- [x] 2.1 Live: before/after timing and a byte-identical csv on the reference stack (PR body)
