# Tasks: shipped-configuration-readable-through-find-and-search

- [x] 1.1 `MagicOrganizationHandler::resolveOrganizationScope()` adds the configured Default Organisation to an `in`/`in-or-null` read scope, also inside an organisation context; nothing extra when none is configured or the configuration is unreadable (unit: `MagicOrganizationHandlerShippedConfigurationTest`)
- [x] 1.2 `resolveWriteScope()` keeps the caller's own organisations; `MagicMapper::callerOrganisationsHold()` asks it (unit: `CallerOrganisationsHoldTest`)
- [x] 1.3 A single delete of a Default Organisation row by a caller outside it is refused (`MagicMapper::readsOnlyAsShippedConfiguration()`, `ObjectService::assertMayDeleteRow()`; unit: `ObjectServiceDeleteHonoursScopeFlagsTest`)
- [x] 1.5 A revert or lock of a Default Organisation row by a caller outside it is refused (`RevertHandler::assertMayRevert()`, `LockHandler::lockStoredObject()`; unit: `RevertHandlerWriteGuardsTest`, `LockHandlerUpdatePermissionTest`)
- [x] 1.6 An archive, unarchive, freeze or unfreeze of a Default Organisation row by a caller outside it is refused (`ArchiveHandler::resolveAndAuthorize()`, the gate of all four verbs; unit: `ArchiveHandlerTest::testShippedConfigurationReadFromAnotherOrganisationCannotBeArchived`, `::testShippedConfigurationReadFromAnotherOrganisationCannotBeFrozen`)
- [x] 1.7 An inverse write-back (`inversedBy` with `writeBack`) into a Default Organisation row by a caller outside it is refused (`SaveObject::assertMayUpdateRelated()`, skipped in an RBAC-off cascade; unit: `CascadeCreateRightsTest`)
- [x] 1.8 Every other write path that asks the permission handler about a stored object (linked entities, ownership transfer, share links, flows, bulk jobs) is refused an update, delete, lock, freeze, unfreeze, archive, unarchive, manage or assign verb on a Default Organisation row the session caller reads only as shipped configuration; an update rule marked `crossOrganisation: true` still admits an update (`PermissionHandler::shippedConfigurationRefuses()`; unit: `PermissionHandlerShippedConfigurationTest`)
- [x] 1.4 Live: a portal-filed dossiq case in Gemeente Zuiddrecht opens with its shipped case type's assigned group, confidentiality and status time (dossiq a-portal-filed-case-opens-like-a-staff-created-one 1.5)
  - 1 Dec 2026 (own NC 34.0.6 + PostgreSQL 16, OpenRegister main e363627f, dossiq and portaliq development, portaliq
    example site `zuiddrecht`): a Woo request written through portaliq's closed-destination path
    (`DestinationSubmit::submit`, `runForOrganisationAsApp` for portal `zuiddrecht`, nobody signed in) answers 201.
    Cases 2026-4833 and 2026-4835 are in Gemeente Zuiddrecht with `assignedGroup` behandelaars, confidentiality
    `intern`, the case type's `initialStatus`, `currentStatusEnteredAt`, statutory term P28D and deadline 2026-12-29.
    Control on OpenRegister 14238f07 (main just before #11523), same stack: case 2026-4834 opened with all of
    those empty.
