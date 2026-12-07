## Why

Pipelinq's KCC agent panel (pipelinq change `kcc-agent-panel`, task 1a) shows,
for an incoming call, the rows elsewhere in the fleet that belong to the
caller: a requester or customer of another app whose BSN, KVK number or phone
number is the caller's. Pipelinq must not read another app's personal-data
field to find them (dossiq's `brpPerson.citizenServiceNumber` is revealed to
dossiq's own sensitive group only). Decided 29 Nov 2026 (coordinator,
delegated by Ruben, option (a)): the implementing schema names the property
that holds the number with a property-level annotation, and OpenRegister
matches on it through a seam that answers only display name, app and id.

## What Changes

- Property-level annotation `x-openregister-identifier: bsn | kvk | phone` on
  a schema that implements a semantic kind.
- New published contract `OCA\OpenRegister\Contract\IdentifierMatchInterface::findByIdentifier()`:
  given an identifier kind, a value and the semantic kinds to search, it answers `{app, register, schema, id, displayName}`
  per matching row, never the number or any other field.
- `IdentifierMatchService` implements it over the semantic provider list and
  a read of the annotated property without RBAC but with organisation scoping
  (the calling account's organisations); bound in `CoreServiceBindings`.

## Impact

- Affected specs: `semantic-schema-references` (one added requirement).
- Affected code: `lib/Contract/IdentifierMatchInterface.php`,
  `lib/Service/IdentifierMatch/*`, `lib/Service/CoreServiceBindings.php`.
- Consumers resolve the interface through the container and guard on its
  presence (pipelinq does), so an older OpenRegister answers no match.
