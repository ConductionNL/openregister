# A string property holding JSON text reads back as that string

## Why
A magic-table read decoded every `type: string` value that looked like a JSON array or object. dossiq's case schema types `statusHistory` as a nullable string, and integriq's Jira sync writes it as JSON text. So:
- a reader got a list where the schema says string;
- the object-write node's `compare: semantic` (type-strict for strings) saw list against string on every run, reported `updated` and added a version for an unchanged source record.

A blob-stored object already returned the string as written, so the two storage modes disagreed.

## What changes
- A property that declares `type: string` reads back exactly as stored (`SchemaTypeConverter`, `string` arm).
- A property without a declared type, and a translatable property (stored as its locale map), keep the old decode, through the read type `SchemaTypeConverterInterface::DECODED_STRING` that `PropertyReadTypeTrait::propertyReadType()` picks.
- `array`, `object`, `number`, `integer` and `boolean` are unchanged.
- `restoreStringTypedValues()` stays: it still restores the untyped values the read decodes.

## Impact
- `lib/Service/Object/SchemaTypeConverter.php`, `SchemaTypeConverterInterface.php`, new `lib/Db/MagicMapper/PropertyReadTypeTrait.php`.
- `lib/Db/MagicMapper/MagicRowHydrator.php` and `MagicSearchHandler.php` take the read type from `PropertyReadTypeTrait`.
- A schema that declares `string` but stores array data now reads the text. Such a schema should declare `array` or `object`.
