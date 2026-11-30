# file-actions Delta: anonymous-write-creates-allow-listed-tags

## ADDED Requirements

### Requirement: An anonymous write creates only allow-listed tags, as the file account (REQ-FAAT-001)

When a write has no Nextcloud user (a token-authorised anonymous caller), openregister SHALL create a tag that does not exist yet only when its name starts with a prefix on the allow-list in code (`object:` and app-named prefixes such as `portaliq-form-field:`) and has something after the prefix. It SHALL create such a tag as its own file account and SHALL restore the caller's empty subject and incognito state afterwards, also when the create fails. Any other label SHALL be handed to Nextcloud as before, which refuses it for a caller without a user. A caller with a user SHALL be unchanged.

#### Scenario: An anonymous upload gets its object link and field tag
- **GIVEN** a caller without a Nextcloud user writing a file with tags `object:<uuid>` and `portaliq-form-field:photo`, neither existing yet
- **WHEN** openregister attaches the tags
- **THEN** both tags are created as openregister's file account and assigned to the file
- **AND** afterwards the caller still has no user and incognito mode is as it was

#### Scenario: An anonymous caller cannot mint another tag
- **GIVEN** a caller without a Nextcloud user
- **WHEN** a write asks for the new tag `confidential`, or for the bare prefix `portaliq-form-field:`
- **THEN** openregister does not create it as the file account

#### Scenario: A signed-in caller is unchanged
- **GIVEN** a signed-in user
- **WHEN** a write asks for a new `portaliq-form-field:photo` tag
- **THEN** Nextcloud decides with that user's own rights
