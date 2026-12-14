# Design: form-answers-land-in-the-extending-array

`ExtendingFormValues` (lib/Service/Form) is built from a schema's top-level
properties. It finds the first property whose `x-openregister-extends-form`
carries `values.mode === "array"` with a non-empty `nameKey`/`valueKey` and an
`arrayKey` that names an array property; otherwise there is no reader and
nothing changes.

- `accepts(name)`: true for a non-empty name that is no top-level property and
  does not start with `@` or `_` (reserved keys).
- `fold(object)`: moves every accepted key into `object[arrayKey]`, replacing
  the value of an entry with the same name and appending otherwise. When the
  item schema types the value key as `string`, scalars are stringified and
  arrays JSON-encoded, as the declaring schema documents.

The validator consults it only after the existing `additionalProperties` check,
so schemas without the declaration keep today's findings. The submit service
folds after the nested-identity strip and before validation, so draft and full
submissions see the same object.
