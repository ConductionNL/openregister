# Proposal: write-rule-refusal-names-its-property

## Why

An update that changes a `readOnly` or an `immutable` property is refused with a `ValidationException` whose only signal is its message ("Cannot change immutable property: supersededBy"). An app that answers the refusal its own way has to parse that text. dossiq needs it: a signed beschikking whose successor pointer is written a second time must answer 409 with the successor message (REQ-BES-012), and `decision-lifecycle-on-the-register` 2.1b moves that rule from dossiq's PHP onto the schema's `immutable` keyword.

## What changes

- `WriteRuleRefusedException extends ValidationException`, with `getViolations()`: `[{property, rule: readOnly|immutable, message}]`.
- `ObjectService::enforceReadOnlyOnUpdate()` throws it. Every handler of a ValidationException (the object API's 400) is unchanged.
