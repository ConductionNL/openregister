# flow-webhook-delivery Specification

## Purpose

Flows as a webhook delivery surface: the incoming request bound into the run context, authentication declared on the trigger and refused before any run is queued, and a declared response returned to the caller.

## Requirements

### Requirement: A webhook trigger binds the incoming request

A flow triggered by a webhook SHALL receive the incoming request in its run
context: path parameters, query parameters, headers and the decoded body. A flow
SHALL be able to look up an object by an id carried in the call.

Binding SHALL be explicit rather than ambient. The request SHALL be exposed under
a single documented key so a flow author can see what is available, and a node
SHALL NOT reach for request state through any other route — a flow that reads
hidden ambient state behaves differently under a trigger than under a manual run,
and that difference is invisible until it matters.

#### Scenario: A flow looks up by an id from the call
- **WHEN** a webhook is called with an object id in the path and the flow reads it from the bound request
- **THEN** the flow resolves that object, and the same flow run manually with the same context resolves the same object.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowWebhookRequestTest::testAnIdInThePathIsReadableFromTheBoundRequest and phpunit:Service\Flow\FlowWebhookRequestTest::testAManualRunWithTheSameContextReadsTheSameId

#### Scenario: A body is available decoded
- **WHEN** a webhook receives a JSON body
- **THEN** the flow sees the decoded structure, not a raw string requiring a parse step.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowWebhookRequestTest::testTheBodyIsBoundDecoded

### Requirement: A webhook trigger authenticates its caller

A webhook trigger SHALL declare an authentication method. The system SHALL support
at minimum: none (explicitly chosen), a shared secret, and a signature over the
request body. An unauthenticated call to a trigger that declares authentication
SHALL be rejected before the flow is queued, and SHALL NOT create a run.

Authentication SHALL fail closed. A trigger whose declared method cannot be
evaluated — a missing secret, an unknown method — SHALL reject the call rather
than fall through to accepting it. `none` SHALL be reachable only by declaring it,
never as the default for a misconfigured trigger.

#### Scenario: An unauthenticated call is rejected before a run exists
- **WHEN** a webhook declaring a shared secret is called without it
- **THEN** the response is 401, and no flow run row is created.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\FlowWebhookControllerTest::testASharedSecretTriggerRefusesACallWithoutItWith401AndQueuesNothing

#### Scenario: A misconfigured trigger rejects rather than opens
- **WHEN** a webhook declares a shared secret but no secret is configured
- **THEN** the call is rejected, and the trigger does NOT behave as if authentication were `none`.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\FlowWebhookControllerTest::testASharedSecretTriggerWithoutAStoredSecretRejectsRatherThanOpens

#### Scenario: Open access is explicit
- **WHEN** a webhook trigger is created without choosing an authentication method
- **THEN** it does not accept anonymous calls until `none` is chosen deliberately.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\Nodes\TriggerWebhookNodeTest::testNoDeclarationMeansTheSignatureNeverNone, phpunit:Controller\FlowWebhookControllerTest::testAnEmptyDeclarationIsTheSignatureNotNone and phpunit:Controller\FlowWebhookControllerTest::testNoneDeclaredAcceptsAnUnsignedCall

### Requirement: A webhook returns a result

A webhook trigger SHALL be able to answer its caller. A flow SHALL be able to
declare the response it returns — status, headers and body — so a CloudEvents
producer receives a real acknowledgement rather than a fire-and-forget 204.

Returning a result SHALL require the run to execute synchronously; a flow that
declares a response and is queued asynchronously SHALL be rejected at save time
rather than returning an empty body at call time.

#### Scenario: A caller receives the looked-up object
- **WHEN** a webhook flow looks up an object and declares it as the response body
- **THEN** the HTTP response carries that object, and the caller does not need a second request.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\FlowWebhookControllerTest::testADeclaredResponseAnswersWithTheLookedUpObject

#### Scenario: A response-declaring flow cannot be asynchronous
- **WHEN** a flow declaring a response is saved with an asynchronous execution mode
- **THEN** the save is refused with a message naming the conflict, rather than accepted and silently answering empty.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Flow\FlowWebhookResponseTest::testAnAsynchronousFlowDeclaringAResponseIsRefusedNamingTheConflict

#### Scenario: A failing flow answers honestly
- **WHEN** a webhook flow fails mid-walk
- **THEN** the caller receives an error status rather than a success with an empty body.
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\FlowWebhookControllerTest::testAFailedRunAnswersAnErrorStatusNotAnEmptySuccess and phpunit:Controller\FlowWebhookControllerTest::testARunThatThrowsAnswersAnErrorStatus

### Requirement: A webhook trigger may verify with alternative credentials
A webhook trigger's verification profile MAY carry `alternatives`, an ordered list of objects
that each replace only `credentialRef` and `secretSelector`. The trigger SHALL admit a delivery
when the profile's own credential or any alternative verifies its signature, and SHALL refuse it
otherwise. A profile whose `alternatives` is not a list of objects SHALL be refused when the flow
is saved and SHALL admit no delivery.

#### Scenario: The app credential admits a delivery
- GIVEN a profile whose own credential cannot verify, with an alternative naming an app credential and `secretSelector` `jsonMember:webhookSecret`
- WHEN a delivery signed with that member's secret arrives
- THEN the delivery is admitted
- @e2e exclude a signed inbound webhook call, no browser involved; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\WebhookProfileVerifierTest::testAnAlternativeCredentialAdmitsTheCall

#### Scenario: The plain secret still admits a delivery
- GIVEN a profile whose own credential holds the plain secret, with an alternative declared
- WHEN a delivery signed with the plain secret arrives
- THEN the delivery is admitted
- @e2e exclude a signed inbound webhook call, no browser involved; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\WebhookProfileVerifierTest::testTheProfilesOwnCredentialStillAdmits

#### Scenario: Malformed alternatives are refused
- GIVEN a profile whose `alternatives` is an object, a string, or a list holding a non-object
- WHEN the flow is saved or a delivery arrives
- THEN the save is refused and no delivery is admitted
- @e2e exclude a signed inbound webhook call, no browser involved; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\Flow\WebhookProfileVerifierTest::testMalformedAlternativesAreRefused
