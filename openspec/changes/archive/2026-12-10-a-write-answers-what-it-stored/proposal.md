## Why

A create or update with a property the schema does not declare answered
201/200 with that property in the body, while the row never stored it and the
next read did not return it: the caller was told a write succeeded that did
not (#3673, verified on NC 34.0.6 + PostgreSQL 16, OpenRegister main 354f9006).
The mapper already logs the discard (silent-field-loss); the returned entity
still carried the key.

## What Changes

- After a single-object insert or update, the mapper removes from the entity
  the user-data keys its schema does not declare, so the answer, and every
  listener handed the entity, holds what the row holds. Identifier, `@` and
  `_` keys stay. A schema that declares no properties is left alone.

## Impact

- Affected specs: `silent-field-loss` (one requirement added).
- Affected code: `lib/Db/MagicMapper/MagicDroppedProperties.php` (`forgetOn()`),
  `lib/Db/MagicMapper.php` (`insertObjectIn()`, `updateObjectIn()`).
- API: the create and update answers no longer echo undeclared keys.
