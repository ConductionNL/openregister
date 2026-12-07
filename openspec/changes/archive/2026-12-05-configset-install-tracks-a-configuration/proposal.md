---
kind: code
---

## Why

Installing a configuration set from the store always failed. The
`openregister.configset` type handed the bundle to the configuration importer
without a Configuration entity, and the importer refuses that by design ("must
be called with a Configuration entity", it tracks what an import created on
it). Every store install of a configuration set therefore ended as "Some parts
were not installed: openregister.configset", found live by larpinq
admin-configuration-store 1.3 (install a seeded skill set into one world)
against a fixture store (federated-store-api-base).

## Decision

The type creates the Configuration an installed set is tracked on, named after
the bundle (`info.title`, `info.description`, `info.version`, the
`x-openregister.app`), and imports into it. Its `sourceType` is `store`: it is
not a remote source, so the hourly configuration update check leaves it alone.
The crossing guard still runs first, and the signature and source checks before
it (FederatedConfigService::install) are unchanged.

## What Changes

- `ConfigSetShareableConfigType::deserialise()` creates the Configuration and passes it to `importFromJson()`.

## Impact

- A store install of a configuration set works and shows up as a Configuration.
- Unblocks larpinq admin-configuration-store 1.3.
