# Tasks: shipped-configuration-readable-through-find-and-search

- [x] 1.1 `MagicOrganizationHandler::resolveOrganizationScope()` adds the configured Default Organisation to an `in`/`in-or-null` read scope, also inside an organisation context; nothing extra when none is configured or the configuration is unreadable (unit: `MagicOrganizationHandlerShippedConfigurationTest`)
- [x] 1.2 `resolveWriteScope()` keeps the caller's own organisations; `MagicMapper::callerOrganisationsHold()` asks it (unit: `CallerOrganisationsHoldTest`)
- [x] 1.3 A single delete of a Default Organisation row by a caller outside it is refused (`MagicMapper::readsOnlyAsShippedConfiguration()`, `ObjectService::assertMayDeleteRow()`; unit: `ObjectServiceDeleteHonoursScopeFlagsTest`)
- [x] 1.5 A revert or lock of a Default Organisation row by a caller outside it is refused (`RevertHandler::assertMayRevert()`, `LockHandler::lockStoredObject()`; unit: `RevertHandlerWriteGuardsTest`, `LockHandlerUpdatePermissionTest`)
- [x] 1.6 An archive, unarchive, freeze or unfreeze of a Default Organisation row by a caller outside it is refused (`ArchiveHandler::resolveAndAuthorize()`, the gate of all four verbs; unit: `ArchiveHandlerTest::testShippedConfigurationReadFromAnotherOrganisationCannotBeArchived`, `::testShippedConfigurationReadFromAnotherOrganisationCannotBeFrozen`)
- [ ] 1.4 Live: a portal-filed dossiq case in Gemeente Zuiddrecht opens with its shipped case type's assigned group, confidentiality and status time (dossiq a-portal-filed-case-opens-like-a-staff-created-one 1.5)
