# Tasks

## 1. Server

- [x] 1.1 Migration `Version1Date20261129070000`: index `or_audit_reg_schema_size` on `openregister_audit_trails (register, schema, size)`; skipped when present or when a column is missing.

## 2. Verification

- [x] 2.1 PHPUnit: `Version1Date20261129070000Test` (adds the index in column order, name within 30 characters; a second run, a missing column and a missing table change nothing).
- [x] 2.2 Live on the sandbox reference stack: the upgrade creates the index; grouped read and endpoint TTFB with and without it, answers identical, in the PR body.
