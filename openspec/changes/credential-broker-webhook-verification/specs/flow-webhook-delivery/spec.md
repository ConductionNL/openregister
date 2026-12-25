## ADDED Requirements

### Requirement: A webhook trigger verifies a signature by a profile

A webhook trigger SHALL support the authentication method `profile`, with a `verification` object
that describes the caller's signature scheme as data: `credentialRef` (the broker credential holding
the shared secret), `algorithm`, `header`, `prefix`, `encoding` (`hex` or `base64`), `signedContent`
(an ordered list of `body` and `header:<name>` parts joined by `separator`), an optional
`timestampHeader` with `toleranceSeconds`, and `secretSelector`. The check SHALL run inside the
credential broker as the flow's credential identity, so the secret never leaves OpenRegister. A call
that fails the profile, carries no signature, misses a signed header, lies outside the timestamp
window, or whose profile is malformed SHALL be answered 401 and SHALL NOT create a run. A malformed
profile SHALL be refused when the flow is saved. No provider's scheme SHALL be code; providers ship
their profiles as configuration.

#### Scenario: A GitHub-style delivery verifies by profile
- **GIVEN** a profile with header `X-Hub-Signature-256`, prefix `sha256=`, algorithm `sha256`, encoding `hex`
- **WHEN** a delivery carries the HMAC of its body under the credential's secret
- **THEN** it is admitted, and a delivery with any other signature is answered 401
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\WebhookProfileVerifierTest::testAGitHubStyleProfileVerifies

#### Scenario: A Jira-style delivery verifies by profile
- **GIVEN** a profile with header `X-Hub-Signature` and prefix `sha256=`
- **WHEN** a delivery signed with the secret arrives
- **THEN** it is admitted
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\WebhookProfileVerifierTest::testAJiraStyleProfileVerifies

#### Scenario: A Tempo-style delivery signs body and timestamp against any of several secrets
- **GIVEN** a profile with header `Tempo-Signature`, signed content `body` then `header:Tempo-Timestamp`, secret selector `anyJsonValue`, and a credential holding a JSON object of secrets
- **WHEN** a delivery signed with one of them arrives within the tolerance
- **THEN** it is admitted, and the same delivery without its timestamp header or outside the tolerance is refused
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\WebhookProfileVerifierTest::testATempoStyleProfileSignsBodyAndTimestamp

#### Scenario: A delivery that fails the profile starts no run
- **WHEN** a trigger declaring `profile` receives a call the verifier refuses
- **THEN** the answer is 401 and no run is queued
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\FlowWebhookControllerTest::testAProfileTriggerRefusesWhatTheVerifierRefuses

### Requirement: A webhook trigger answers a GET challenge and reads its delivery id where the caller puts it

A webhook trigger MAY declare `challenge {queryParam, pattern}`. A GET on its address SHALL then be
answered 200 with the named query parameter's value as plain text, only when the value whole-matches
the pattern (default `[A-Za-z0-9._~-]{1,256}`) and is at most 512 bytes; it SHALL NOT create a run.
Any other GET SHALL be answered 404, as an unknown address is. A webhook trigger MAY declare
`deliveryId` as `{header}` or `{bodyPath}` (a dot path into the JSON body); the delivery id read
there SHALL drop repeats as `X-Delivery-Id` does, and without a rule `X-Delivery-Id` SHALL be read.

#### Scenario: A declared challenge is echoed
- **GIVEN** a trigger declaring `challenge {"queryParam": "randomString"}`
- **WHEN** `GET /api/flows/hooks/{token}?randomString=abc123` arrives
- **THEN** the answer is 200 with body `abc123` and no run is queued
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\FlowWebhookControllerTest::testADeclaredChallengeIsEchoedWithoutARun

#### Scenario: A GET without a matching challenge is not found
- **WHEN** a GET arrives on a trigger that declares no challenge, or with a value outside the pattern
- **THEN** the answer is 404
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\FlowWebhookControllerTest::testAGetWithoutAMatchingChallengeIsNotFound

#### Scenario: A delivery id from the body drops a repeat
- **GIVEN** a trigger declaring `deliveryId {"bodyPath": "event.id"}`
- **WHEN** the same body is delivered twice
- **THEN** one run is queued and both calls answer its id
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Controller\FlowWebhookControllerTest::testADeliveryIdFromTheBodyDropsARepeat

### Requirement: An in-process caller reads a flow's webhook address without a session

OpenRegister SHALL offer `FlowWebhookAddressInterface::webhookUrl(flowId, nodeId?)`, which answers the
absolute URL of a flow's incoming-webhook trigger (the named node, or the first webhook trigger), so an
app that registers webhooks at a provider never builds OpenRegister's hook path itself. It SHALL work
without a user session (a background job registers webhooks), SHALL NOT be HTTP-routed, and SHALL answer
null when the flow does not exist, has no such trigger, or the trigger has no address yet.

#### Scenario: A background job reads the address to register
- **GIVEN** a flow with a saved webhook trigger and no user signed in
- **WHEN** an app asks for the flow's webhook URL
- **THEN** it receives the absolute `/api/v1/flows/hooks/{token}` address
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowWebhookAddressesTest::testTheFirstOrTheNamedWebhookTriggerAnswersItsAbsoluteUrl

#### Scenario: No trigger, no address
- **WHEN** the flow does not exist, has no webhook trigger, or the trigger was never saved
- **THEN** the answer is null
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\FlowWebhookAddressesTest::testNoFlowNoTriggerOrNoTokenAnswersNull
