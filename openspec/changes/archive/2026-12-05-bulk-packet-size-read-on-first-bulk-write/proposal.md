---
kind: code
depends_on: []
---

# Proposal: bulk-packet-size-read-on-first-bulk-write

## Why

`MagicBulkHandler` ran `SHOW VARIABLES LIKE 'max_allowed_packet'` in its
constructor. MagicMapper wires the handler, so every OpenRegister API request
(lists, single reads, the registers and schemas boot reads) paid one statement
and a round trip for a value only a bulk write uses, and a bulk write then read
it a second time to size its chunks. The fallback branch of the sizing also
called an undefined `$this->logger`.

## What changes

- The packet size is read on the first bulk write that needs it, once per
  handler, and reused for chunk sizing; building the handler reads nothing.
- The sizing fallback logs through the handler's `sql->logger`.
- Off MySQL/MariaDB nothing is asked, as before.
