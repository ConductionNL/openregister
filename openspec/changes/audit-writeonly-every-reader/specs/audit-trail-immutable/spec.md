## ADDED Requirements

### Requirement: writeOnly values are withheld from every audit reader and are not stored

A property's `writeOnly` declaration (top-level, or a declared nested path)
SHALL apply to the audit trail for every reader, administrators and auditors
included, as it applies to the object read. No audit read path (an object's
history, the instance-wide list and its cursor page, a single entry, an
export) SHALL return the old or new value of a writeOnly property or path, or
its key in the `@self.relations` mirror. A new audit entry SHALL NOT store such
a value: it SHALL record that the value changed, with the marker
`[writeOnly changed]` on both sides of a top-level property and the changed
nested paths listed under `@writeOnlyChanged`.

#### Scenario: an administrator's object logs carry no writeOnly value

- **GIVEN** a schema with a `writeOnly` property `apiToken`, and an entry that changed it and `title`
- **WHEN** an administrator requests the object's audit trail
- **THEN** the entry's `changed` carries `title` and does not carry `apiToken`

#### Scenario: a nested writeOnly path is stripped from the instance-wide list and the export

- **GIVEN** a schema declaring the writeOnly path `config.auth.key`, and an entry that changed `config`
- **WHEN** an administrator lists or exports the audit trail
- **THEN** `changed.config.old` and `changed.config.new` carry no `auth.key`
- **AND** neither `@self.relations` mirror carries the key `config.auth.key`

#### Scenario: a new entry stores that a writeOnly value changed, not the value

- **GIVEN** a schema with a `writeOnly` property `apiToken`
- **WHEN** an object's `apiToken` is changed
- **THEN** the stored entry's `changed.apiToken` is `{"old": "[writeOnly changed]", "new": "[writeOnly changed]"}`
- **AND** the stored row holds neither value

#### Scenario: entries stored before the change are redacted on upgrade

- **GIVEN** stored entries of a schema with a `writeOnly` property `apiToken` that still hold its old and new values
- **WHEN** the app is upgraded and its repair steps run
- **THEN** those entries hold the marker in place of the values, an `audit.writeonly_redaction` entry records which entries were rewritten, and the hash chain verifies from the first rewritten entry on
- **AND** running the repair step again rewrites nothing

#### Scenario: a revert does not write a writeOnly marker back into the object

- **GIVEN** an entry whose `changed.apiToken` holds the marker, and an entry recording the nested path `config.auth.key` under `@writeOnlyChanged`
- **WHEN** an administrator reverts the object to the version before either entry
- **THEN** the object's `apiToken` keeps its current value and is not set to the marker
- **AND** the object's `config` keeps its current value, including `auth.key`
