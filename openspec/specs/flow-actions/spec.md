# flow-actions Specification

## Purpose
Flow steps that hand work to another app: a user-task step whose performer is an agent raises its task and then asks the agent by dispatching a typed cross-app event; OpenRegister never runs the agent itself.

## Requirements

### Requirement: A user-task step with an agent performer dispatches a typed cross-app event

A flow's user-task step whose `assignee` names an agent principal (`{ "type": "agent", "id": "<agent>" }`, the first agent among the assignees) SHALL, after its task is created, dispatch one `AgentRunRequestedEvent` through `IEventDispatcher::dispatchTyped()` (`UserTaskAgentRequest::ask`). OpenRegister SHALL NOT invoke an agent runtime inline and SHALL NOT call a consuming app's service directly (gate-27, ADR-041); the app that owns agents listens and completes the task through the ordinary task verbs.

#### Scenario: Every step setting reaches the event
- **GIVEN** a user-task step with assignee agent `bot-9`, `subjectRegister`, `subjectSchema`, `skill`, `prompt`, `outcomeKey`, `requiresApproval` and `mode` set, in a flow run named `Intake`
- **WHEN** the step runs
- **THEN** one `AgentRunRequestedEvent` is dispatched with agent `bot-9`, the step's subject register and schema (trimmed), the created task's uuid as subject uuid, the step's skill, the trimmed prompt, `outcomeKey` as result field, `requiresApproval` true, the step's mode and the flow name
- @e2e exclude behaviour with no screen of its own (an event between apps); asserted by phpunit:Service\Flow\Nodes\UserTaskAgentRequestTest::testEveryStepSettingReachesTheEvent

#### Scenario: Unset settings take their defaults
- **GIVEN** a user-task step with only an agent assignee
- **WHEN** the step runs
- **THEN** the event's skill is `null`, prompt and result field are empty, `requiresApproval` is `false` and mode is `"task"`
- @e2e exclude behaviour with no screen of its own (an event between apps); asserted by phpunit:Service\Flow\Nodes\UserTaskAgentRequestTest::testUnsetSettingsTakeTheirDefaults

#### Scenario: An agent with no prompt is asked the title
- **GIVEN** an agent step with a `title` and no `prompt`
- **WHEN** the step runs
- **THEN** the event's prompt is the step's title
- @e2e exclude behaviour with no screen of its own (an event between apps); asserted by phpunit:Service\Flow\UserTaskAgentPerformerTest::testAnAgentWithNoPromptIsAskedTheTitle

### Requirement: A step without an agent performer asks nobody

A user-task step whose assignees name no agent SHALL dispatch no `AgentRunRequestedEvent`; its task is for the people it names.

#### Scenario: A person's step asks no agent
- **GIVEN** a user-task step assigned to a person
- **WHEN** the step runs
- **THEN** no `AgentRunRequestedEvent` is dispatched
- @e2e exclude behaviour with no screen of its own (an event between apps); asserted by phpunit:Service\Flow\Nodes\UserTaskAgentRequestTest::testAStepWithoutAnAgentAsksNobody and Service\Flow\UserTaskAgentPerformerTest::testAPersonsStepAsksNoAgent

### Requirement: The task exists before the agent is asked

The step SHALL create its task first and name that task as the event's subject, so the agent has something to complete, and a task nobody automated stays open and reassignable to a person.

#### Scenario: The event carries the task the agent must complete
- **GIVEN** an agent step
- **WHEN** the step runs
- **THEN** the event's subject uuid is the uuid of the task the step created
- @e2e exclude behaviour with no screen of its own (an event between apps); asserted by phpunit:Service\Flow\UserTaskAgentPerformerTest::testTheEventCarriesTheTaskTheAgentMustComplete

### Requirement: A missing dispatcher never blocks the step

Without an event dispatcher the step SHALL still raise its task and SHALL dispatch nothing; it degrades to a task a person can pick up.

#### Scenario: Without a dispatcher the step still raises its task
- **GIVEN** an agent step on a path without an event dispatcher
- **WHEN** the step runs
- **THEN** the task is created and no error propagates
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Service\Flow\UserTaskAgentPerformerTest::testWithoutADispatcherTheStepStillRaisesItsTask and Service\Flow\Nodes\UserTaskAgentRequestTest::testWithoutADispatcherNothingIsAsked
