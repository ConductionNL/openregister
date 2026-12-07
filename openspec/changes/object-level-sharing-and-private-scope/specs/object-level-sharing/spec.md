## ADDED Requirements

### Requirement: Access can be granted on a single object

A principal — a user, a group, or a remote federated principal — SHALL be invitable
on ONE object. A per-object grant SHALL compose with the schema's rules rather than
replace them: it narrows within what the schema and tenancy already permit, and
SHALL NOT admit anything they refuse.

Only the object's owner (and administrators) SHALL grant or revoke. A recipient
SHALL NOT be able to widen a grant, add a principal, or re-share onward.

A grant SHALL NOT cross a tenant boundary. The organisation UUID remains the only
tenant key and is evaluated independently; a group is an RBAC permission principal
only and SHALL NEVER be a tenant discriminator.

#### Scenario: An invited user reaches one object and not its siblings

- **WHEN** an owner invites a user on one private object
- **THEN** that user can read that object
- **AND** other objects of the same schema remain inaccessible to them

#### Scenario: A recipient cannot re-share

- **WHEN** an invited principal attempts to add another principal to the object's grants
- **THEN** the request is refused
- **AND** the grants are unchanged

#### Scenario: A grant cannot cross a tenant boundary

- **WHEN** a principal outside the object's organisation is invited
- **THEN** they are still denied

#### Scenario: A grant cannot cross a tenant boundary on a cross-register read

- **WHEN** an authenticated non-admin searches across two or more register and schema pairs in one request
- **THEN** the answer contains only rows of organisations that caller may read
- **AND** a per-object grant on a row of another organisation does not add it to the answer

#### Scenario: Revocation denies immediately

- **WHEN** an owner revokes a principal's grant
- **AND** that principal next requests the object
- **THEN** the request is denied, without waiting for a cache to expire or a job to run

### Requirement: Share records live in Nextcloud core and are read through, never cached

Object shares SHALL be stored as Nextcloud shares via a registered share provider,
so their lifecycle — creation, expiry, password, revocation, federation — is core's.
OpenRegister SHALL read them at decision time and SHALL NOT keep an OpenRegister-side
copy of share state.

`IShare` is first-class core state that mutates outside OpenRegister, so a cached
copy would desync. A stale grant admits a principal whose share was revoked, and a
stale revocation hides an object from a principal still entitled to it — an
access-control bug in both directions.

#### Scenario: A share revoked in core takes effect immediately in OpenRegister

- **WHEN** a share is deleted through Nextcloud's own share machinery rather than through OpenRegister
- **THEN** the next OpenRegister access decision for that principal denies

#### Scenario: An expired share stops admitting

- **WHEN** a share carries an expiry date that has passed
- **THEN** the principal is no longer admitted

### Requirement: A grant carries a permission, and the verb is enforced where the action happens

A grant SHALL carry a permission. The RBAC evaluator grants VISIBILITY of the
object; any verb that is not an object RBAC action — running a flow, for example —
SHALL be enforced at the endpoint that performs it, by reading the grant.

Two enforcement points for one grant is a deliberate consequence of the object RBAC
actions being create / read / update / delete, and SHALL be tested: a principal
granted read-only who can see the object MUST still be refused the action.

#### Scenario: A read-only recipient is refused the action

- **WHEN** a principal granted only read attempts an action their grant does not cover
- **THEN** the action is refused
- **AND** they can still read the object

### Requirement: A caller can list what was shared with them

`GET /api/shared-with-me/objects` SHALL list the objects other people granted to the caller, across every register, newest change first, each with its register and schema so a consumer can open the object's own page. Every listed object SHALL be read again as the caller with RBAC and the organisation boundary on, so the list SHALL NOT show an object the caller could not open directly. The `shared-with-me` dashboard widget SHALL read this list.

#### Scenario: A grant in another organisation is not listed

- **WHEN** a caller holds grants on one object in their own organisation and one in another
- **THEN** the list answers only the object in their own organisation
- **AND** `total` counts only that object

#### Scenario: The widget shows a few, the total counts all

- **WHEN** a caller holding two grants asks with `_limit=1`
- **THEN** one row comes back, the newest
- **AND** `total` is 2
### Requirement: A remote principal reads the object it was granted

A `remote` grant (an OCM share of the object's folder to a user on another Nextcloud) SHALL let that remote principal read the OBJECT, not only its folder. The origin SHALL serve `GET /api/federated/grants/object` to the caller that presents the grant's OCM share token in the `X-OpenRegister-Share-Token` header: core hands that token only to the receiving instance, which already uses it to mount the folder. The origin SHALL serve the object only when the token names a live `remote` or `remote_group` share that carries read and sits on the folder stored for its object, and SHALL then serve the projection a reader without an account gets (a remote principal is in none of the origin's groups, so a group-authorised property stays out and an explicit-reveal value stays masked). Every refusal (unknown, revoked or expired token, a link or mail share token, no read, another folder, a deleted object) SHALL be the same 404, counted against the brute-force throttle.

The receiving instance SHALL list, at `GET /api/shared-with-me/remote-objects` (and one at `/{shareId}`), the accepted incoming shares of the signed-in user whose folder name is an object uuid, each read from its origin with that share's token, so the origin decides every read. An origin that refuses, does not answer, or answers for another object than the folder names SHALL drop the row.

#### Scenario: A remote grant admits the remote principal to the object

- **WHEN** alice on instance A grants read on a private object to bob on instance B and bob accepts the share
- **THEN** `GET /api/shared-with-me/remote-objects` on B, as bob, lists the object with its name, the origin and alice as owner
- **AND** the row carries the object's published properties, read from A

#### Scenario: Revoking the remote grant denies the read

- **WHEN** alice revokes bob's remote grant
- **THEN** A answers the share's token with 404
- **AND** the object is no longer in bob's list on B

#### Scenario: A link share token does not open the object

- **WHEN** the token of a public link share on the same folder is presented to `GET /api/federated/grants/object`
- **THEN** the answer is 404

### Requirement: One sharing primitive across the fleet

Consumers SHALL use this primitive rather than a per-schema copy. The bespoke
per-object share list previously added to brokered credentials and flows SHALL be
superseded by it, and the credential broker's share admit branch SHALL consume the
shared primitive rather than its own copy of the shape.

#### Scenario: The broker admits through the shared primitive

- **WHEN** a credential is shared through the object-sharing primitive and a recipient drives a brokered call
- **THEN** the call is admitted by the broker's access guard
- **AND** the broker reads the shared primitive rather than a per-schema property
