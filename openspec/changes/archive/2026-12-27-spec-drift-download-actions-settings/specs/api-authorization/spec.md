## MODIFIED Requirements

### Requirement: File download by id enforces object read RBAC

Downloading a file by id SHALL apply the same object-level read authorization as
the file `show` endpoint. The parent object SHALL be resolved and its read
permission evaluated before the file content is returned.

#### Scenario: Download without object read permission is denied

@e2e exclude an HTTP contract with no screen of its own; asserted by phpunit:Controller\FilesControllerObjectAccessTest::testANonMemberCannotFetchAManagedFileById
- **WHEN** an authenticated user requests a file by id whose parent object they
  are not permitted to read
- **THEN** the request is answered with HTTP 404, the same as for a file that
  does not exist, so the answer does not reveal that the file exists
- **AND** the file content is not returned
