# Proposal: notification-object-reference

## Why

A citizen who calls about a request needs a number to quote. A notification template can name an object's data, but a uuid-valued data field renders as the related object's display name, so `{{ uuid }}` is not a safe way to show the object's own id, and there is no short reference at all. `ConductionNL/openregister#21396` asks for both; pipelinq's `callback-citizen-notifications` change needs the reference in its "callback scheduled" mail.

## What changes

- `{{ _uuid }}` renders the firing object's own uuid, as written, and is never looked up as a relation.
- `{{ _reference }}` renders the first eight hex characters of that uuid in upper case (`3F2A9C1E`).
- Both are reserved: they are answered from the render context only, so an object property named `_uuid` or `_reference` never fills them. Placeholder names that start with an underscore are reserved for the templating.
- Every renderer that renders a template for an object puts the object's uuid in the context as `_uuid`.

## Impact

Templates that do not use the two names render as before. A template without an object (no `_uuid` in the context) keeps the placeholder as written, as for any key nothing answers.
