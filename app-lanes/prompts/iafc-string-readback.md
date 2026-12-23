# Lane iafc-string-readback: a string property holding JSON text must read back as that string (23 Dec 2026, priority 1)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. openregister only; one small PR to main.

dossiq's case schema types `statusHistory` as `string` (nullable). integriq's Jira upsert writes it as JSON text (for example `[{"status":"Done","at":"..."}]`). OpenRegister renders that stored text as a list when the object is read, so:
- a reader gets a list where the schema says string;
- the object-write node's `compare: semantic` (type-strict for strings by design) sees list ≠ string on every run, reports `updated`, and adds a version for an unchanged source record (seen live on every Jira issue).

Find where the read path decodes JSON-looking strings (object rendering, the magic mapper's row hydration or the JSON column cast), and make a property the schema declares `string` come back exactly as stored. Properties typed `array`/`object` keep their decoding. Tests: a string property with JSON text round-trips byte-exact through save and find; semantic compare of the same write twice reports unchanged; an array-typed property still decodes. Check no other caller relies on the decoding of string-typed fields (grep, and say what you found).

When the PR is open and green, append to `iafc/RESULTS.md`, create `accounts/done/iafc-string-readback`, say finished.
