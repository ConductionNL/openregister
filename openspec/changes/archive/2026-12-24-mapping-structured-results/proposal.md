# Mapping structured results and function owners

## Why

Two gaps in the mapping engine surfaced while building provider syncs as flow configuration (integriq#4986, findings 1 and 4 of `integrations-as-flow-configuration`).

- **Every Twig rule renders to a string.** A mapping function that returns a list or an object cannot land in the output as that list or object. Authors work around it with `|json_encode` plus a `jsonToArray` cast, and ints and booleans come out as `"3"` and `"1"`. A path rule already returns the native value, so the two rule kinds disagree.
- **Function names have no owner.** Every app contributes its functions to one global namespace. A second app registering a name already taken makes Twig throw while the environment is built, which stops every mapping. A name matching one of OpenRegister's or Twig's own functions silently replaces it.

## What changes

- A rule whose whole value is one `{{ }}` holding a single variable path or a single function call keeps a list or object as it is. A scalar from such a rule stays the text it renders to today. Text around the expression, a filter, an operator or a block tag still renders to a string.
- New function `structured(expr)` returns its argument. Wrapping any expression in it asks for its native value explicitly, scalars included: `{{ structured(count) }}` gives `3`, `{{ structured(tags|merge(extra)) }}` gives the list.
- The value is read by passing the expression to a capture function, so it compiles from the same source and the sandbox checks it exactly as before.
- `RegisterMappingFunctionsEvent` records an owner per function: the app id given to `registerFunction(function, owner)`, else the app read from the callable's `OCA\<App>\` namespace. OpenRegister's and Twig's names are reserved as owner `openregister`.
- A second registration of a name is refused. The first one is kept, and MappingService logs a warning naming the function and every owner. `registerFunction()` returns false on a clash, and `getOwners()` and `getClashes()` expose the record.

## Impact

- Only rules that rendered a list or object change: they printed `Array` with a PHP warning before, so nothing worked on them. Scalars stay text without `structured()`, because shipped integriq mappings feed `{{ id }}` with a numeric id into string-typed properties; typing those natively failed schema validation in five integriq set tests ("The data (integer) must match the type: string"). Existing casts (`int`, `bool`, `jsonToArray`) accept the new values unchanged.
- No schema, route or migration change. Existing function names keep working; apps need no code change, because the owner is read from the callable.
