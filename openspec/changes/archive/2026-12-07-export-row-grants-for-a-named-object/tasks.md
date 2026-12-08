# Tasks

## 1. The export gate

- [x] 1.1 `ExportGuardInterface::refusalFor()` and `ExportGate::refusalFor()` take an optional `?ObjectEntity $object` and hand it to the right service.
- [x] 1.2 `ExportRightService::refusalFor()` / `refusalForUid()` ask the permission handler about that object (and its owner), so a `match` rule is evaluated against it; without an object the ask is unchanged.
- [x] 1.3 Unit tests: the gate passes the object through; a row grant is evaluated against the named object and still refuses a schema-level ask.

## 2. Consumer

- [x] 2.1 planninq `ProjectExportService` names the project in its export gate calls (planninq repo, after this merges).
  - Done in planninq#1494 (41ed6c3 on development): `ProjectExportService::allowed()` passes the project as `object` when the installed gate declares that parameter (`gateNamesObjects()`), so an older OpenRegister keeps working.
