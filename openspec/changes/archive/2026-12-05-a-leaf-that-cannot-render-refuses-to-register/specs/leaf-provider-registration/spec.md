# leaf-provider-registration

## ADDED Requirements

### Requirement: A render leaf whose app ships no bundle is reported (REQ-LPR-020)

A contributed leaf declaring the render-surface kind whose providing app ships no
leaf bundle (`js/<app>-leaves.js`) SHALL be reported, naming the leaf, the
providing app and the file the app must build. It SHALL still register, unless it
declares the shared `leaves` entry (REQ-LPR-021): whether a bundle reaches the page
is a fact about the page, and an app may load its own script on every page. A leaf
that declares no render surface, a leaf provided by OpenRegister itself, and a leaf
whose providing app is disabled or unresolvable SHALL NOT be reported for this reason.

#### Scenario: a render surface with no bundle is reported

- **GIVEN** an enabled app that ships no `js/<app>-leaves.js`
- **WHEN** it contributes a render-surface leaf that declares no load strategy
- **THEN** the leaf registers
- **AND** the report names the leaf, the app and the file the app must build

#### Scenario: a data provider needs no bundle

- **GIVEN** the same app
- **WHEN** it contributes a data-provider leaf
- **THEN** the leaf registers and nothing is reported

#### Scenario: a built-in leaf rides the platform's own bundle

- **GIVEN** a leaf whose providing app is not named
- **WHEN** it is contributed
- **THEN** it registers

#### Scenario: a disabled app is reported unusable

- **GIVEN** a render-surface leaf whose providing app is disabled
- **WHEN** it is contributed
- **THEN** it registers and is reported unusable
- @e2e exclude {registration behaviour, covered by unit tests}

### Requirement: A leaf descriptor takes the flat named arguments the apps are written against (REQ-LPR-022)

`LeafDescriptor` SHALL accept, beside its identity, availability and rendering value objects, the flat named arguments `id`, `label`, `icon`, `kinds`, `requiredApp`, `group`, `surfaces`, `referenceType`, `requiresPermission`, `renderMode` and `loadStrategy`, and build the same descriptor from them. A value object, when given, SHALL win over the flat fields of its face. A descriptor with neither an identity nor an id, a label and an icon SHALL be refused with an `InvalidArgumentException`.

Why: the apps' leaf listeners call `new LeafDescriptor(id: ..., label: ..., ...)`. When the constructor took only value objects, each call threw "Unknown named parameter", the apps caught and logged it, and their leaves silently never registered.

#### Scenario: an app's leaf registers through the flat form

- **GIVEN** hermiq's leaf listener builds its descriptor with `id`, `label`, `icon`, `kinds`, `requiredApp`, `group` and `surfaces`
- **WHEN** OpenRegister collects the leaf providers
- **THEN** the descriptor equals the one built from the value objects, and the leaf is registered
- @e2e exclude {constructor shape, covered by LeafDescriptorFlatFormTest}
