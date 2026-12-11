# Wave 6: the last exposed files (generated 11 Dec 2026)

After wave 5, main exposed 51,870 of 551,060 lines (9.41%). About 12,700 of those cannot move: Kernel entities (`Db/Schema.php`, `Db/ObjectEntity.php`, ...) and the contracts in `lib/Kernel/Contracts/` themselves. The 4.0 target is 4.1% (about 22,600 lines), so wave 6 removes the exposure of the remaining non-Kernel files: every file of one area that a file of another area references directly.

Each package is one (owning area, calling area) pair, split into chunks of at most 15 calling files. It lists the owning area's files the callers reference today, and the calling files you own. Packages that touch the same calling file are chained by "Depends on".

How to remove a reference, in this order of preference:

1. **An existing port already offers the call**: look in `lib/Kernel/Contracts/<OwningArea>/` (and `lib/Kernel/Contracts/`) first; many wave 5 ports exist for exactly these calls. Switch the caller to it.
2. **Add a port**: an interface under `lib/Kernel/Contracts/<OwningArea>/` with the methods the callers need (only those), implemented by the existing class (add `implements`), bound in the owning area's own binding map. Callers type against the interface.
3. **A plain value object or constant holder** (no dependencies) that callers construct or read: count it to Kernel in `scripts/component-map.csv` instead of adding a port.
4. **Kernel naming a non-Kernel class** (packages titled "Kernel stops naming ..."): move the named type into Kernel if it is a value type, or replace the reference with a contract.

A file only leaves the exposed count when no other area references it; that is expected when its other callers sit in a different package. Do not move logic between areas and do not change behaviour: these are reference changes, ports and bindings, with tests that pin the call goes through the port.

Branches `cloud/mod-<id>-<topic>` (for example `cloud/mod-Y09-schema-reads`). Everything else as `wave5/BUILD-ON-MAIN.md`.
