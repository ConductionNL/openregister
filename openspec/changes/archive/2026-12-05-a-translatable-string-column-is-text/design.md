# Design

`MagicSchemaColumns::stringColumn()` returns `['type' => 'text']` (nullable unless required) for a property with
`translatable: true`, before the format and `maxLength` mapping. A language map can never fit a column sized by the
length of one text, so no length is derived. Searching and ordering a translatable column already read it as text
(`buildTranslatableSortSql`), so nothing else changes.
