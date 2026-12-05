# Tasks: bulk-packet-size-read-on-first-bulk-write

- [x] 1.1 `MagicBulkHandler`: no query in the constructor; `getMaxAllowedPacketSize()` memoizes `readMaxAllowedPacketSize()`; `packetSizeBuffer()` sizes the buffer on first use; the fallback logs via `sql->logger`.
- [x] 2.1 PHPUnit `MagicBulkHandlerPacketSizeLazyTest`: building reads nothing; the first chunk sizing reads once and a second reads nothing; off MySQL nothing is asked.
- [x] 3.1 Statements per request and TTFB on the sandbox reference stack, in the PR body.
