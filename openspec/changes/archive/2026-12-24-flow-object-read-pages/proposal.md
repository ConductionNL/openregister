# Proposal: object-read reads one page per repeat pass

## Why
A nightly reconcile compares every stored object of a schema with what a provider still holds. Today
`openregister.object-read` has no offset: it reads at most 1000 objects in one go and cannot page. A
reconcile over about 20,000 cases therefore either misses most of them or, read through a source
step, holds every key in one run. On a local run the Jira reconcile drove the Nextcloud container to
5.7 of 6 GB in three minutes.

## What changes
- `openregister.object-read` gets `paged` (boolean, default false). Inside an `openregister.iterate`
  (repeat) step, pass n reads the objects from `n * limit` on. An empty page ends the repeat, as every
  index-paged repeat source does.
- Outside a repeat step, or without `paged`, the read starts at the first object, as before.
- The order is the register's stable default (primary key), so pages neither overlap nor skip.

## Impact
- Generic: no provider-specific code. A reconcile becomes `iterate` over a paged read whose body
  checks one page against the provider and marks what is gone. Memory is one page.
- Backwards compatible: the key is new and off by default.
