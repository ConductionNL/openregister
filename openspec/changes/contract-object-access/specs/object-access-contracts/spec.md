## ADDED Requirements

### Requirement: An object contract takes an ObjectAccess value instead of the access flags

An object contract method that applies role-based access and organisation scoping SHALL accept an optional last parameter `ObjectAccess $access`. When it is given, it SHALL decide which checks apply, and the `$_rbac` / `$_multitenancy` flags SHALL be ignored. When it is not given, the flags SHALL decide as before.

#### Scenario: The new form is used everywhere
@e2e exclude covered by tests/Unit/Service/ObjectServiceTest.php::testRenderEntityPassesTheObjectAccessChecks and ::testRenderEntityStillHonoursTheFlags (phpunit); no user-visible behaviour
- **GIVEN** `ObjectRenderingInterface` (renderEntity)
- **WHEN** this change's PRs are merged (openregister into feature/refactoring, each fleet app that calls it into its main)
- **THEN** the method takes `ObjectAccess $access` as its optional last parameter, used before the flags when given
- **AND** no call in openregister or a fleet app's default branch passes the flags any more

#### Scenario: The object writer takes the access value
@e2e exclude covered by tests/Unit/Service/ObjectServiceTest.php::testSaveObjectAppliesTheObjectAccessOverTheFlags, ::testSaveObjectStillHonoursTheFlags, ::testCreateObjectHandsTheObjectAccessToTheSave and ::testUpdateObjectLooksUpTheRowWithTheObjectAccessChecks (phpunit); no user-visible behaviour
- **GIVEN** `ObjectWriterInterface` (saveObject, createObject, updateObject)
- **WHEN** a caller passes `ObjectAccess $access`
- **THEN** the access value decides the RBAC and organisation checks of the save and of the stored-row lookup of an update, over the two flags
- **AND** a call without it behaves as before
