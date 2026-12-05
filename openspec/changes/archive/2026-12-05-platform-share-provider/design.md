# Design: platform-share-provider

## D-1. A face on one model, never a second store

Two share stores is two answers to who may read a record, and the wrong
one wins whichever is checked last. The provider reads and writes the
object share model that already exists, so the platform sees exactly what
the object layer enforces.

Decided 5 Dec 2026 (lane or-08, from the 13 Nov measurement): that model
already is a platform share. An object grant is the core folder share
(`ocinternal`) on the object's folder, and core routes shared with you by
share type to its own provider. A second `IShareProvider` returning the
same rows would list every share twice, so the face is the core provider
itself, and `PlatformShareRoutingListener` (on `BeforeShareCreatedEvent`
for the platform sharing API) puts the schema opt-in and the permission
mapping in front of it through `PlatformShareGate`.

## D-2. Permission bits map explicitly, and an unmapped bit is refused

Silently ignoring a permission bit is how a share ends up granting less or
more than the person who made it believes. Each bit maps to an object verb
or is refused, naming the bit.

## D-3. A schema opts in

Making every register shareable through the platform surface offers
sharing on reference data and on rows nobody should hand out. The schema
declares it.

## D-4. kind

Code, in OpenRegister.
