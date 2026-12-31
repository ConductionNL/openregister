# Descriptors list reports a register that misses a schema its app ships

## Why

`occ openregister:descriptors:list` compared register versions only. OpenRegister 2.2.0-beta.4 refused pipelinq's `lead` and `ticket` for an authorization action it did not know, carried on with the rest, and the listing still said `current`. Nobody saw it before data was loaded into the register (ConductionNL/pipelinq#6562).

## What changes

- The inventory compares the schema slugs an app ships (its `<app>_register.json` plus the `register.d` fragments, read the way the import reads them) with the schemas the instance's register holds.
- A register that misses one is listed as `incomplete`, and its row carries `missingSchemas`.
- The command prints the missing slugs, counts incomplete registers in its summary line, and `--problems-only` includes them.

## Out of scope

Re-importing the missing schemas (the existing `--import` does that).

Story: ConductionNL/openregister#22798
