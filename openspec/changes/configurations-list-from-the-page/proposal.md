# The Registers and Schemas pages take the configuration list from the page

## What was wrong

The Registers and Schemas pages read `GET /api/configurations` in their boot wave, beside
the register and schema lists, only to show which rows a configuration manages (the
"Managed" / "Local" badge). That is a whole Nextcloud request on every load of those two
pages (~70 ms server time alone, more under the wave's concurrency), on pages that sit
just over the speed rule's 150 ms above the Nextcloud floor.

## What changes

- The OpenRegister page carries the configuration listing as the `configurations` initial
  state: the same `ConfigurationMapper::findListing()` call `GET /api/configurations`
  makes for the signed-in user (unbounded, unfiltered; across tenants for an
  administrator, inside the user's tenancy for everyone else). A failed read leaves the
  key out.
- The configuration store's new `loadConfigurationList()` takes that copy once per page
  load and reads the endpoint otherwise. The Registers and Schemas pages use it on mount.
- `refreshConfigurationList()` (writes, imports, publishing, the Configurations page)
  always reads the endpoint and marks the page's copy used, so it never comes back.

## Out of scope

- The badge lookups themselves (unchanged).
