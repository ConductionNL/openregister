## ADDED Requirements

### Requirement: Deleting a credential by any route removes its stored secret

When a `brokeredcredential` object is deleted, soft or permanent, through the credential API or the generic objects API, the system MUST remove the credential's stored secret from the credential store, in the credential's own scope. Removing it twice MUST be harmless. A failure to remove it MUST be logged naming the credential's uuid only, and MUST NOT fail the delete.

#### Scenario: A delete through the generic objects API removes the secret
- GIVEN an organisation credential with a stored secret
- WHEN it is deleted with `DELETE /api/objects/{register}/brokeredcredential/{id}`
- THEN the credential store deletes the secret of that uuid in scope `organisation`

#### Scenario: Another object's delete touches no secret
- GIVEN an object of another schema
- WHEN it is deleted
- THEN the credential store is not asked to delete anything

#### Scenario: A store failure does not fail the delete
- GIVEN the credential store cannot be reached
- WHEN a credential is deleted
- THEN the delete succeeds and an error naming the uuid and the exception class is logged
