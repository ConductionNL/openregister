## MODIFIED Requirements

### Requirement: Deep link registrations SHALL carry an optional display name

`DeepLinkRegistration` SHALL accept an optional `displayName` (string,
default null) alongside appId, registerSlug, schemaSlug, urlTemplate,
and icon. `DeepLinkRegistryService::register()` and the
`DeepLinkRegistrationEvent::register()` convenience SHALL accept the
same optional trailing parameter. `DeepLinkRegistration::label()` SHALL
return the registration's `displayName`, falling back to its `appId`
when no display name was provided; `resolve()` SHALL return `null` for
unclaimed (register, schema) pairs, so a caller reading
`resolve()?->label()` gets `null` for them.

#### Scenario: Registration with a display name
@e2e exclude a PHP service call (resolve()->label() returning the registered displayName) with no screen of its own; asserted by PHPUnit
- GIVEN pipelinq registers `pipelinq::client` with `displayName: 'Pipelinq'`
- WHEN `resolve()?->label()` is read for that register/schema pair
- THEN it returns `'Pipelinq'`

#### Scenario: Registration without a display name falls back to the app id
- GIVEN procest registers `case-management::case` without a display name
- WHEN `resolve()?->label()` is read for that pair
- THEN it returns `'procest'`
- @e2e exclude behaviour with no screen of its own, asserted by the unit test named after this scenario; asserted by phpunit:Service\DeepLinkRegistryServiceTest::testResolveDisplayNameFallsBackToAppId

#### Scenario: Unclaimed pair resolves to null
@e2e exclude a PHP service call (resolve() returning null for an unclaimed pair) with no screen of its own; asserted by PHPUnit
- GIVEN no registration exists for `case-management::audit-log`
- WHEN `resolve()?->label()` is read for that pair
- THEN it returns `null`
