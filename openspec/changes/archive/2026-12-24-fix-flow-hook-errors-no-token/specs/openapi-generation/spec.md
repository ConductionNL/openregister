## ADDED Requirements

### Requirement: Error responses never echo a secret-bearing path

An address that is itself the credential (a flow webhook trigger, a run
signal, a public case token, a calendar feed, a share link, an import
progress token) MUST NOT be repeated in any error answer. The problem details
of such a request SHALL have no `instance` member, and no member of the answer
SHALL contain the token, under the unversioned and the `/api/v1/` path alike.

#### Scenario: a webhook delivery with a bad signature
@e2e exclude a machine-to-machine webhook answer with no screen; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a flow with an incoming webhook trigger
- **WHEN** a delivery to `/api/v1/flows/hooks/{token}` fails its signature check and is answered 401
- **THEN** the answer SHALL be problem details without an `instance`
- **AND** no member of the answer SHALL contain the token

#### Scenario: the other refusals of a hook address
@e2e exclude a machine-to-machine webhook answer with no screen; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a request to a flow webhook address
- **WHEN** it is answered 404 or 413
- **THEN** the answer SHALL NOT contain the token

#### Scenario: a share link that is gone
@e2e exclude an error answer of a token address with no screen of its own; asserted by PHPUnit (ProblemDetailsMiddlewareTest)

- **GIVEN** a share link under `/api/shared/{token}`
- **WHEN** it is answered with an error
- **THEN** the answer SHALL have no `instance` and SHALL NOT contain the token

