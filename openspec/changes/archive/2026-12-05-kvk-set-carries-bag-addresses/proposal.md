---
kind: config
depends_on: []
---

# Proposal: kvk-set-carries-bag-addresses

## Why

The KVK demo movie (step 3b) has a clerk check a new registration's address
against the BAG and see which other businesses are registered at it. OpenRegister
already ships a mock BAG register (`lib/Settings/bag_register.json`), but the
`kvk` example set does not require it, and none of its addresses (all in
Amersfoort) are in it. The KVK register also holds no other business at the
bakery's address, so an "other registrations at this address" list would be
empty.

## What changes

- The `kvk` example set requires the `bag` register as a mock register, like `brp`
  and `kvk`.
- The set adds BAG rows (pand, nummeraanduiding, verblijfsobject) for the
  addresses the movie touches: Broodmarkt 12 (the bakery), Zuidersingel 41 (its
  second shop), Kerkpad 7 (Fenna Roelofs' home) and Korenmolenstraat 8 (the
  address the business moves to in step 5), all in Amersfoort.
- The set adds three fictional businesses registered at Broodmarkt 12 in the KVK
  register (one ended, two active), with a branch each.

No code changes. Everything is configuration in the example set.
