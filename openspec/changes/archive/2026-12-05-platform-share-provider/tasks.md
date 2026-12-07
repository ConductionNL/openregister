# Tasks: platform-share-provider

- [x] 1.1 An `IShareProvider` registered with the platform share manager (D-1).
      - Decided 5 Dec (or-08, design D-1): the provider is core's own `ocinternal` provider, since an object grant is the core folder share on the object's folder; `PlatformShareRoutingListener` is registered on `BeforeShareCreatedEvent` in `CoreListenerRegistrar` and gates the platform surface. A second provider would list each share twice (REQ-PSH-001, amended).
- [x] 1.2 The provider reads and writes the existing object share model, with no store of its own.
      - The share created through the platform surface is the folder share `ObjectShareReader` lists (`ObjectShareReaderTest::testAShareMadeThroughThePlatformSurfaceIsListedOnce`); no table of its own.
- [x] 1.3 Expiry and note fields carried from the platform's own share shape.
- [x] 1.4 Explicit permission bit mapping; an unmapped bit is refused naming the bit (D-2).
- [x] 1.5 A schema declaration opting its objects into platform sharing, defaulting to out (D-3).
- [x] 2.1 `tests/e2e/ci/platform-share-provider.spec.ts`: share an object, find it in shared with you, fail an update on a read share.
      - 5 Dec (or-08, live NC 34 + PostgreSQL 16): 5/5 green; on main's code the first test fails. The run found two defects the unit tests could not: a grant stayed pending for its recipient (the Activity app's ShareCreatedEvent listener throws on an object folder and core stops before its own auto-accept; `GrantAcceptance` now applies core's rule after the grant), and the gate never refused (core honours a BeforeShareCreatedEvent error only with stopped propagation; the listener now stops it). Core's sharing API answers a refusal with its generic 403 "Failed to create share."; the bit is named in the exception core logs.
- [x] 2.2 Unit tests: one share in both lists, the refused bit, the opted-out schema.
      - refused bit and opted-out schema: `PlatformShareRoutingListenerTest`, `PlatformSharePermissions` tests; one share in the object's own list: `ObjectShareReaderTest::testAShareMadeThroughThePlatformSurfaceIsListedOnce` (core's shared-with-you half is core's list, checked live in 2.1)
- [x] 2.3 `openspec validate platform-share-provider --strict`.
      - 2026-11-24: `openspec validate platform-share-provider --strict` (OpenSpec 2.2.0) reports the change valid.
- [x] 3.1 Hand over to the dossiq lane: declare the shareable schemas, build no sharing surface.
      - Handed over 5 Dec in COORDINATOR-QUEUE.md (or-08 HANDOFF dossiq): set `platformSharing: true` in the configuration of the case schemas that may be shared; build no sharing surface.

> **Measured 2026-11-13.** 1.3–1.5 are built: `PlatformSharePermissions` (read and
> update map; create, delete, share and undefined bits are refused naming the bit),
> the schema configuration key `platformSharing` (default out) and `PlatformShareGate`,
> which checks both and then writes through `ObjectSharingService::grantWithTerms()`,
> now carrying the platform share's note beside its expiry.
> 1.1/1.2 stay open on a finding: an object grant is already a core folder share
> (`ocinternal`) on the object's folder, and core routes "shared with you" by share
> type to its own providers. A second registered provider returning those same rows
> would list each share twice, which REQ-PSH-001's "the same share is there, once"
> forbids. What remains is routing the platform sharing surface on an object folder
> through the gate (e.g. `BeforeShareCreatedEvent::setError()` on an object folder),
> which needs a folder-to-object lookup and live verification. The opted-out half of
> 2.2 and the refused-bit half are covered; "one share in both lists" waits on 1.1.

> **Second pass, 2026-11-13.** The platform sharing surface on an object folder now
> goes through the gate: `PlatformShareRoutingListener` (on `BeforeShareCreatedEvent`,
> only for requests to the platform sharing API) finds the object whose recorded folder
> is the shared node, then refuses with the event's error when the schema has not opted
> in, or when a permission bit maps to no object verb, naming the bit. OpenRegister's
> own grant, link and sharer-view writes go through their own routes and are not gated.
> Since the share created there is the core folder share the object's own share list
> reads, no second store exists. 1.1/1.2 stay unticked: no `IShareProvider` is
> registered, for the reason above, and the routing still needs live verification
> together with 2.1.
