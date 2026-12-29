# Delta: object-events

## ADDED Requirements

### Requirement: A quiet write's events tell no person and no other system
An object event made inside the quiet-write scope SHALL report `isQuiet()` true, also when it is dispatched later from `DeferredObjectEventJob`. The listeners for schema notifications, the activity stream, webhooks and object-triggered flows SHALL do nothing for a quiet event or for any event dispatched while the scope is open. The audit trail and every listener that keeps derived data right SHALL run as for any other write.

#### Scenario: A resynced case notifies nobody
- GIVEN a schema with an `x-openregister-notifications` rule on `created`
- WHEN a quiet write creates an object
- THEN no notification is dispatched or deferred
- @e2e exclude {listener seam; PHPUnit QuietEventListenersTest::testTheNotificationListenerNotifiesNobody}

#### Scenario: A resync does not echo to its source
- GIVEN a webhook and an object-triggered outbound flow on the schema
- WHEN a quiet write updates an object
- THEN no webhook is delivered and no flow is started
- @e2e exclude {listener seam; PHPUnit QuietEventListenersTest::testTheWebhookListenerDeliversNothing, testTheFlowTriggerListenerStartsNoFlow}

#### Scenario: The activity stream stays quiet
- GIVEN a quiet write
- WHEN the activity listener handles its event
- THEN nothing is published
- @e2e exclude {listener seam; PHPUnit QuietEventListenersTest::testTheActivityListenerPublishesNothing}

#### Scenario: A deferred quiet event stays quiet
- GIVEN `defer_object_events` is on and a quiet write's event was queued with `quiet`
- WHEN `DeferredObjectEventJob` dispatches it
- THEN the event reports `isQuiet()` true, and an event queued without it does not
- @e2e exclude {background job; PHPUnit DeferredObjectEventJobQuietTest}

#### Scenario: A failing quiet write leaves later writes loud
- GIVEN a quiet write that throws
- WHEN the next write happens outside a quiet run
- THEN its events are not quiet
- @e2e exclude {scope bookkeeping; PHPUnit QuietWritesTest::testAFailingWriteClosesTheScope}
