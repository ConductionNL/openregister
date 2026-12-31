## ADDED Requirements

### Requirement: An audit entry stores a keyed hash of the session id

An audit trail entry MUST NOT store the raw PHP session id. Its `session` field MUST hold `h1:` followed by the HMAC-SHA256 of the session id, keyed by the instance secret, or `''` when the request has no session. Entries written before this requirement keep the value they were sealed with.

#### Scenario: A new trail entry stores no raw session id
- **GIVEN** a signed-in user whose request writes an audit trail entry
- **WHEN** the entry is stored
- **THEN** its `session` field holds a keyed hash of the session id, not the id itself
- **AND** two entries from the same session carry the same hash, so they can still be grouped

#### Scenario: The hash chain stays verifiable across the change
- **GIVEN** a trail with entries written before the change and entries written after it
- **WHEN** the chain is verified
- **THEN** every entry verifies under the current canonical form, which still covers `session`, and the chain is unbroken

#### Scenario: Existing raw ids are not rewritten
- **GIVEN** an entry written before the change
- **WHEN** an auditor or administrator reads it through `subject-lookup`
- **THEN** the entry shows the raw session id it was sealed with, and no other reader sees `session`
