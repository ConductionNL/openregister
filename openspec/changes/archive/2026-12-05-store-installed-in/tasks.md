# Tasks: store-installed-in

## 1. The engine

- [x] 1.1 `StoreInstallLedger` records an install per app in IAppConfig, ids only, bounded. Verify: `StoreInstallLedgerTest`.
- [x] 1.2 `GenericStoreController::install()` records a whole install with its target; `search()` answers with `installed`. Verify: `GenericStoreControllerTest`, `GenericStoreControllerAccessGoldenTest`.

## 2. Consumers

- [x] 2.1 nextcloud-vue `CnStorePage` reads `installed` and shows "Installed in" per card with the target labels (larpinq admin-configuration-store 1.3). (Verified 5 Dec 2026 in nextcloud-vue development: `CnStorePage` reads the search response's `installed` map (`installedMap()`) and each card shows `cardInstalledIn()` with the target labels; `tests/components/CnStorePageInstalledIn.spec.js`.)
