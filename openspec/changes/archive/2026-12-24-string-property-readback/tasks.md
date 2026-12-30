# Tasks

- [x] 1. Return a declared `type: string` value exactly as stored in `SchemaTypeConverter::convertValue()`.
- [x] 2. Add `PropertyReadTypeTrait::propertyReadType()`; untyped and translatable properties read as `DECODED_STRING`.
- [x] 3. Use it in `MagicRowHydrator::propertyColumnMap()` and `MagicSearchHandler::schemaColumnMaps()`.
- [x] 4. Tests: byte-exact round trip of JSON text in a string property, semantic compare unchanged on the same write, array/untyped/translatable still decode.
