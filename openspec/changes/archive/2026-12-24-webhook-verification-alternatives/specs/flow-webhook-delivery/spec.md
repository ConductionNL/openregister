# Delta: flow-webhook-delivery

## ADDED Requirements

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

#### Scenario: The plain secret still admits a delivery
- GIVEN a profile whose own credential holds the plain secret, with an alternative declared
- WHEN a delivery signed with the plain secret arrives
- THEN the delivery is admitted

#### Scenario: Malformed alternatives are refused
- GIVEN a profile whose `alternatives` is an object, a string, or a list holding a non-object
- WHEN the flow is saved or a delivery arrives
- THEN the save is refused and no delivery is admitted
