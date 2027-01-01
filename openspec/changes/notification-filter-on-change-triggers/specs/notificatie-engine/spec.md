## ADDED Requirements

### Requirement: A trigger filter narrows updated and transition rules

A rule whose trigger is `updated` or `transition` MAY declare a `filter` in the same grammar as a
`created` trigger's filter. The engine MUST evaluate it against the object's data after the change,
with the same type-aware comparison, and MUST fire the rule only when the filter holds and the
trigger's own condition (the `updated` condition, the `transition` action) holds. A rule without a
`filter` MUST fire as before.

#### Scenario: A completed callback request fires, a completed follow-up task does not
@e2e exclude covered by NotificationTriggerMatcherChangeFilterTest (phpunit): an updated rule with condition status == completed and filter type == callbackRequest fires for a callback request and not for a follow-up task.

- **GIVEN** a `crmTask` rule `{type: updated, condition: {field: status, operator: equals, value: completed}, filter: {field: type, value: callbackRequest}}`
- **WHEN** a callback request's status changes to `completed`
- **THEN** the rule fires
- **AND** when a follow-up task's status changes to `completed`, the rule does not fire

#### Scenario: A transition rule fires only for the filtered kind
@e2e exclude covered by NotificationTriggerMatcherChangeFilterTest (phpunit): a transition rule with action complete and filter type == callbackRequest fires for a callback request and not for an information request.

- **GIVEN** a rule `{type: transition, action: complete, filter: {field: type, value: callbackRequest}}`
- **WHEN** an information request is completed
- **THEN** the rule does not fire
