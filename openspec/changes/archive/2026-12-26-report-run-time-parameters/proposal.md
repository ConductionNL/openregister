# Report templates take run-time parameters

## Why
One report template should serve every organisation, administration or case type. Today a template's filters are fixed values, so apps keep one copy per value. Engine extension E12 of the report inventory (story 17169).

## What changes
- A template declares `parameters` (name, type, required, default).
- A filter value `{"$param": "<name>"}` stands for a parameter; a render supplies the values and the engine binds them, as typed values, never spliced into text.
- `POST /api/reports/generate` accepts `parameters`; a scheduled report stores them in its options and every run uses them.

## Out of scope
Parameters in the metric expressions and in the period. Both keep their current declarations.
