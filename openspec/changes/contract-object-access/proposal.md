# Contracts take an ObjectAccess value instead of two boolean flags

## Why

The object contracts in `lib/Kernel/Contracts/Objects` take the pair `bool $_rbac, bool $_multitenancy`. A call such as `renderEntity(entity: $e, _rbac: true, _multitenancy: false)` does not say what it means, and phpmd reports every such pair as a boolean flag argument.

## What changes

- The Kernel enum `ObjectAccess` (`Scoped`, `RbacOnly`, `TenancyOnly`, `Unscoped`) names the four combinations, with `fromFlags()` to map the old pair.
- `ObjectRenderingInterface::renderEntity` takes `?ObjectAccess $access = null` as its last parameter. When it is given, it decides the checks; the two flags keep working until every fleet app calls the new form.
- OpenRegister's own callers pass `access:`.
- Later stories move the other contracts the same way, and the last one removes the flags.

## Impact

No behaviour change. Fleet apps that call `renderEntity` with the flags keep working.
