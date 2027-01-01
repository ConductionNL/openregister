# Proposal: report-parameter-in-expression

## Why

A report template can bind a run-time parameter into a filter (`{"$param": "<name>"}`), but not into a metric. A loyalty report that prices points (`SUM(points) * pointValue`) therefore has to keep the price in the template text, and a change of price means a new template. `ConductionNL/openregister#22703` asks for the same parameters inside metric expressions, which `ConductionNL/pipelinq#5660` needs before it can move its csv downloads onto the engine.

## What changes

- An `expression` string of a section, a metric or a grouped-table column may name a declared parameter as `$param.<name>`, for example `SUM(points) * $param.pointValue`.
- At render time the engine writes the bound value into the string as a plain decimal literal, so the existing expression grammar reads it. A value is never spliced as text.
- A parameter used in an expression MUST be declared with type `number` or `integer`; an undeclared, non-number or unbound parameter is refused with a message naming it.

Out of scope: parameters of other types in an expression, and a parameter used outside an `expression` string.

## Impact

Templates that use no `$param.<name>` in an expression render exactly as before.
