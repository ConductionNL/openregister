
## 2026-12-15T03:59:29Z cc-8
Read main run 49436846741 (01:17Z, failure): Hydra Gates, phpmd (113 findings: CouplingBetweenObjects/StaticAccess/TooManyMethods etc. = refactor), format (#2739/#2733 open), Playwright, Newman, all 8 PHPUnit legs (14 errors, 9 failures), Quality Report.
- stackiq#2745: SearchSelectionTest 2 errors (Kernel\Contracts\SearchOptions gone in OR main) fixed.
- Next PHPUnit causes (CI boots the real OpenRegister main, so the guarded doubles lose):
  1. OpenRegisterEventsDebugListenerGoldenTest + StackiqEventListenerDispatchTest: ObjectLocked/Unlocked/RevertedEvent doubles take an array payload; the real events take ObjectEntity (ObjectRevertedEvent(ObjectEntity, $until)). Rework the doubles to the real constructor shape (DebugListenerObjectEntity exists) and update the golden fixture.
  2. EntryTypeServiceTest x4: EntryTypeRefusal 'You may not change the type of this entry' (EntryTypeService.php:420), presumably a permission dependency that differs under the real OR.
  3. LegacyCatalogueMigration{Apply,Service}Test x6: CmdbImportException 'Only a member of an active organisation who may create usages' (LegacyCatalogueMigrationService.php:85).
  4. 9 failures, incl. PlatformPropertiesTest::testTheAppAndItsLicenceFileAreEupl and CatalogExportControllerTest::testTheListsFilterReachesTheExport.
  Unit suite (phpunit-unit.xml, stubs) is green locally: 5402 OK. These only fail with a real NC + OR, so reproduce with the cov-lane stack.
