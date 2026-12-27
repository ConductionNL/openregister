---
status: done
---

# flow-sharing Specification

## Purpose

A flow's owner shares it with named users and groups for `read` or `run`, never edit. Recipients see the flow in both the list and the single-object path, see only their own runs, and run it with their own credentials unless the owner declares `credentialIdentity: owner`, which is recorded on every run.

## OpenSpec changes

- [shared-credentials-and-flows](../../changes/archive/2026-12-27-shared-credentials-and-flows/) _(archived 2026-12-27)_

## Requirements

### Requirement: A flow carries a principal share list granting read or run, never edit

A flow SHALL support an optional `sharedWith[]` property with the same shape as a
credential's: entries of `type` `user` or `group`, an `id`, and a `permission` of
`read` or `run`. `read` SHALL permit seeing the flow; `run` SHALL permit
triggering it and implies `read`.

A share SHALL NEVER grant `edit`. A recipient SHALL NOT be able to change the
flow's definition, its `sharedWith[]`, or its credential-identity declaration, so
a share cannot be used to widen itself or to redirect the flow to other
credentials.

Only the flow's owner SHALL manage its `sharedWith[]`.

A share SHALL NOT admit across a tenant boundary; the organisation UUID remains
the only tenant key and is evaluated independently of the share list
(ADR-002 Rule 1).

#### Scenario: Recipient with run permission triggers the flow

- **WHEN** a user named in `sharedWith[]` with permission `run` triggers the flow
- **THEN** a run is queued
- **AND** the run records the triggering user
- @e2e exclude {a service rule with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceSharingTest::testOnlyARunShareTriggersTheFlow (the run-share recipient queues one run whose options name them as the user)}

#### Scenario: Recipient with read permission cannot trigger

- **WHEN** a user named in `sharedWith[]` with permission `read` attempts to trigger the flow
- **THEN** the request is refused
- **AND** no run is queued
- @e2e exclude {a service rule with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceSharingTest::testOnlyARunShareTriggersTheFlow (the read-share recipient gets FlowRunRefused before anything is queued) and Db\Flow\FlowSharesTest::testTheViewerRules}

#### Scenario: Recipient cannot edit the flow

- **WHEN** a share recipient attempts to change the flow's nodes, edges, `sharedWith[]`, or credential-identity declaration
- **THEN** the request is refused
- **AND** the flow is unchanged
- @e2e exclude {tenant-free service rule with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceSharingTest::testARecipientCannotEditDeleteOrReshare (a read and a run recipient are refused save, delete and re-share with an owner-only refusal, and the stored share is unchanged)}

#### Scenario: A share cannot cross a tenant boundary

- **WHEN** a user outside the flow's organisation is named in `sharedWith[]`
- **THEN** the flow is neither visible nor runnable for that user
- @e2e exclude tenant scoping with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceSharingTest::testAShareCannotCrossATenantBoundary (a run-share recipient whose active organisation is another one gets no such flow on find and on run; the same recipient inside the organisation finds it)

### Requirement: The single-object and list access decisions agree

A share verdict SHALL be identical whether it is reached through the
single-object read path or through the SQL-emitting list path. Any conditional
operator or dynamic variable introduced to express a share SHALL be implemented
in the shared PHP-side matcher AND in the SQL emitter (ADR-011), and SHALL NOT be
reimplemented locally in either.

A share that is honoured on one path and not the other is an access-control
defect: over-filtering hides a flow the user is entitled to, and under-filtering
exposes one they are not.

#### Scenario: Shared flow appears in the list and opens

- **WHEN** a share recipient lists flows and then opens the shared flow directly
- **THEN** the flow is present in the list result
- **AND** the direct read succeeds
- @e2e exclude behaviour with no screen of its own, covered by phpunit:Db\FlowMapperViewerAndScheduleTest::testAViewerSeesOwnFlowsAndFlowsSharedWithThemTheirGroupsOrEveryone (the list query matches the viewer's shares) and phpunit:Service\Flow\FlowServiceSharingTest::testWhoFindsTheFlow (a share recipient finds it directly)

#### Scenario: Unshared flow is absent from both paths

- **WHEN** a user who is neither owner nor share recipient lists flows and then requests the flow directly
- **THEN** the flow is absent from the list result
- **AND** the direct read is denied
- @e2e exclude behaviour with no screen of its own, covered by phpunit:Db\FlowMapperViewerAndScheduleTest::testAViewerSeesOwnFlowsAndFlowsSharedWithThemTheirGroupsOrEveryone (the list query is bound to the viewer's own uid, groups and shares) and phpunit:Service\Flow\FlowServiceSharingTest::testWhoFindsTheFlow (a stranger gets no such flow)

#### Scenario: Revoked share disappears from both paths

- **WHEN** the owner removes a principal from `sharedWith[]`
- **THEN** the flow is absent from that principal's list result
- **AND** their direct read is denied
- @e2e exclude behaviour with no screen of its own, covered by phpunit:Service\Flow\FlowServiceSharingTest::testTheOwnerGrantsAndRevokes (the revoked recipient's read is refused and the share columns the list matches no longer name them)

### Requirement: A flow share does not carry the flow's run history

A share SHALL NOT grant access to runs the recipient did not trigger. A recipient
SHALL see the flow definition, MAY trigger it when granted `run`, and SHALL see
their own runs; runs triggered by the owner or by other recipients SHALL remain
invisible to them.

A run log records the subject data the flow touched, so a share SHALL NOT become
a path to data the recipient is not otherwise entitled to.

#### Scenario: Recipient sees only their own runs

- **WHEN** a share recipient with `run` permission requests the run history of a shared flow
- **THEN** runs they triggered are returned
- **AND** runs triggered by the owner or by other recipients are absent
- @e2e exclude behaviour with no screen of its own, covered by phpunit:Db\FlowRunViewerScopeTest::testARequesterSeesOnlyRunsTheyTriggered (a caller who owns no flow is filtered to the runs they triggered)

#### Scenario: Owner still sees every run

- **WHEN** the flow's owner requests the run history
- **THEN** all runs of that flow are returned, whoever triggered them

### Requirement: Only the owner grants and revokes a share

Granting and revoking SHALL be restricted to the object's owner for both flows
and credentials. No organisation-admin path SHALL be introduced; Nextcloud
administrators retain the global bypass they already hold.

#### Scenario: A non-owner cannot revoke

- **WHEN** a user who is not the owner attempts to remove a principal from `sharedWith[]`
- **THEN** the request is refused
- **AND** `sharedWith[]` is unchanged
- @e2e exclude {tenant-free service rule with no screen of its own; asserted by phpunit:Service\Flow\FlowServiceSharingTest::testARecipientCannotEditDeleteOrReshare (a non-owner updateShares is refused with an owner-only message and the share list keeps its permission)}

### Requirement: A flow declares whose credentials its runs resolve as

A flow SHALL support a `credentialIdentity` declaration with exactly two values:

- `runner` — credentials resolve as the user who triggered the run.
- `owner` — credentials resolve as the flow's owner, regardless of who triggered
  the run: the flow lends the owner's credential.

When absent, `credentialIdentity` SHALL default to `runner`, which reproduces
today's behaviour exactly.

Only the flow's owner SHALL be able to set or change `credentialIdentity`.
`owner` mode is a delegation of the owner's authority and SHALL NOT be settable
by a share recipient.

`owner` mode SHALL NOT create a disclosure path: resolution goes through the
broker, which never returns plaintext secret material on its routed path. The
recipient gains the *use* of the owner's credential, never sight of it.

#### Scenario: Default is the runner's own credentials

- **WHEN** a flow carries no `credentialIdentity` and a share recipient runs it
- **THEN** credentials resolve as the triggering user
- **AND** the run fails closed if that user holds no usable credential
- @e2e exclude {credential resolution at run time, no screen of its own; asserted by phpunit:Db\Flow\FlowSharesTest::testTheCredentialIdentity, Service\Flow\Nodes\McpClientNodeTest::testWithoutACredentialIdentityTheRunAsUserIsUsed and Service\Credential\CredentialBrokerShareGuardTest::testNonOwnerIsStillDeniedWithNoShareList}

#### Scenario: Owner mode lends the owner's credential

- **WHEN** a flow declares `credentialIdentity: owner` and a share recipient runs it
- **THEN** credentials resolve as the flow owner
- **AND** the recipient never receives the secret
- @e2e exclude {credential resolution at run time, no screen of its own; asserted by phpunit:Db\Flow\FlowSharesTest::testTheCredentialIdentity, Service\Flow\Nodes\McpClientNodeTest::testTheCredentialResolvesAsTheRunsCredentialIdentity and Service\Credential\CredentialBrokerShareGuardTest::testShareRecipientNeverReceivesTheSecret}

#### Scenario: A recipient cannot switch a flow to owner mode

- **WHEN** a share recipient attempts to set `credentialIdentity` to `owner`
- **THEN** the request is refused
- **AND** the flow's declaration is unchanged
- @e2e exclude {a save rule with no screen of its own; asserted by phpunit:Service\Flow\FlowEditableFieldsTest::testNonOwnerCannotChangeCredentialIdentity and Service\Flow\FlowServiceSharingTest::testOnlyTheOwnerSetsTheCredentialIdentity}

### Requirement: A run records the credential identity it resolved as

A flow run SHALL record the identity credentials were resolved as, separately
from the identity that triggered it. Both SHALL be retrievable for a completed
run so a lent-credential call is attributable after the fact.

#### Scenario: A lent-credential run is attributable

- **WHEN** a share recipient runs a flow declaring `credentialIdentity: owner`
- **THEN** the run records the recipient as the triggering identity
- **AND** separately records the owner as the credential identity
- @e2e exclude {the run record, no screen of its own; asserted by phpunit:Service\Flow\FlowRunRowTest::testTheRunRecordsItsCredentialIdentity}

#### Scenario: A runner-mode run records one identity in both roles

- **WHEN** a share recipient runs a flow in `runner` mode
- **THEN** the triggering identity and the credential identity are both that recipient
- @e2e exclude {the run record, no screen of its own; asserted by phpunit:Service\Flow\FlowRunRowTest::testTheRunRecordsItsCredentialIdentity}

### Requirement: Run-time credential identity is never settable from request input

Run-time resolution SHALL use the broker's existing trusted in-process
assertions, which are honoured only when no user session exists. Those assertions
SHALL remain unreachable from request input: the HTTP-routed broker call SHALL
pass none, and no request parameter, header, or body field SHALL be able to set
the identity a run resolves credentials as.

#### Scenario: A request cannot assert an identity

- **WHEN** a caller supplies an acting-identity value as a request parameter, header, or body field to the routed broker endpoint
- **THEN** the value is ignored
- **AND** the session, where present, remains authoritative
- @e2e exclude {the broker API, no screen of its own; asserted by phpunit:Service\Credential\CredentialBrokerActingUserTest::testHttpControllerNeverForwardsActingUser and Service\Credential\CredentialBrokerActingUserTest::testSessionIdentityWinsOverActingUserId}

#### Scenario: A sessionless worker resolves the declared identity

- **WHEN** the background worker executes a queued run with no user session
- **THEN** credentials resolve as the identity the flow's `credentialIdentity` selected
- **AND** the assertion used is the trusted in-process one, not a request value
- @e2e exclude {a background worker, no screen of its own; asserted by phpunit:Service\Flow\FlowRunCredentialContextTest::testTheRunsIdentityWinsOverTheContext and Service\Credential\CredentialBrokerActingUserTest::testSessionlessActingUserIsHonored}
