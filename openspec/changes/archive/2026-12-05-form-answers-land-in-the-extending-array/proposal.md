---
kind: code
---

# Proposal: form-answers-land-in-the-extending-array

## Summary

A published form maps each field to a top-level property of its destination
schema. Some schemas keep part of their answers elsewhere: a schema whose
property carries `x-openregister-extends-form` with a `values` block
(`mode: array`, `arrayKey`, `nameKey`, `valueKey`) stores the answers to the
definitions its extending form adds as `{name, value}` entries in one array
property. Dossiq's case does this (`caseType` declares it, `properties` holds
the entries). Until now a form field naming such a definition was refused at
binding time (`property-unknown`) and dropped at submit time, so a portal form
could not start a case of a configured type with its own answers.

This change reads the existing `values` declaration in two places:

- `FormDestinationValidator` accepts a field that names no top-level property
  when the destination schema declares a values array;
- `FormSubmitService` folds every such answer into that array as a
  `{name, value}` entry before validation and save (text when the entry's value
  property is a string).

Generic: any app whose schema declares an extending form gets it; no app is named.

## Out of scope

- Checking at binding time that the field names a definition of the chosen
  type (the type is often a fixed value, and the definitions live in another
  schema). The app's own save path may still refuse an unknown name.
- Filling the entry's definition reference (`definitionRef`); the owning app
  resolves it from the name, as its own intake does.
