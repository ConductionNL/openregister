# Design: lifecycle edges pin and defaults

## Pin

`LifecycleEdgeResolver::transitionsFor()` reads `object[pin]`. A string or an
integer is the pin; a related object `{id}` or `{uuid}` gives its id. An empty
value means no pin, and `match`/`where` select as before.

With a pin, the read is `findAll(filters: {schema, register}, ids: [pin])` as the
system, and only candidates whose uuid or id equals the pin count. The second
check keeps the rule correct if a store ignores `ids`. One match is the
definition; none refuses with `lifecycle-edges-no-definition`. The pin is part
of the memo key, so objects on the same version share one read.

Why no fallback: an object pinned to a version that is gone has lost its routes.
Moving it along another version's edges would be a silent change of procedure.
The refusal names the cause, and the app can repair the pin.

## Defaults

`LifecycleEdgeList::read()` fills `label`, `authorization`, `requires` and
`actions` from `defaults` when the edge does not set the key (after `keys`
renaming). `id`, `from` and `to` cannot be defaulted: an edge without them is
skipped, as before.

## Validation

`pin`: a non-empty string. `defaults`: an object whose keys are among `label`,
`authorization`, `requires`, `actions`; `label` and `requires` non-empty strings;
`actions` a list. Anything else: `lifecycle-edges-malformed`.
