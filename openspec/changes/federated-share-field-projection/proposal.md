# A federated share can serve only the fields it names

## Why

A federated share serves the whole object. An app that wants to share a case with another organisation, but only some of its fields, has to build a separate redacted snapshot object and share that instead. procest did exactly this with `caseFederatedShare`. Every app that needs a partial share would repeat it (openregister#2708).

## What changes

- A share may carry `fields`, a list of property names. The serving endpoints then answer only those properties and the object's identity (`@self` and `id`), on the single-object path and the collection path alike.
- A share without `fields` serves every property, as before.
- Only a read-only share may name fields. A peer that cannot see a property should not be able to change the object it belongs to. A request for a write share with fields is refused with `400`.
- A field list is checked against the target schema when the share is made. A field the schema does not define, or a field list on a whole-register share, is refused (`403`, the same refusal path as every other grant check), naming the field.
- `openregister_federated_shares` gains a nullable `fields` column.

The field list narrows what a share serves and adds no way to reach anything. It composes with `crosses` (REQ-PCF-002): the field list narrows the object's data, `crosses` decides whether data, files and timeline go at all.

## Impact

- `lib/Db/FederatedShare.php`, its field types and a migration.
- `lib/Service/Federation/ShareFields.php` (new), `FederationShareService`, `ShareGrantor`, `FederatedShareVisibility`, `FederationController` (accepts `fields`).
- Spec: `federation-scope-enforcement`, new requirement REQ-FSE-006.
