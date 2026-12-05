# Tasks

## 1. Server

- [x] 1.1 `ShellBootReads::provideConfigurations()`: `configurations` initial state = `{ results: findListing(unbounded, no filters, multitenancy for non-admins) }`; a failure leaves it out.

## 2. Client

- [x] 2.1 `configuration` store: `takeConfigurationListFromPage()` (once per page load), `loadConfigurationList()` (the page's copy, else a read); `refreshConfigurationList()` always reads and marks the copy used. `RegistersIndex` and `SchemasIndex` mount with `loadConfigurationList()`.

## 3. Verification

- [x] 3.1 PHPUnit `ShellBootReadsTest`; Jest `configurationListFromPage.spec.js`, the Registers and Schemas mount specs.
- [x] 3.2 Live on the sandbox reference stack with a fleet's registers: requests and page totals before and after, in the PR body.
