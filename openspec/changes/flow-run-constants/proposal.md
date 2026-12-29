# Proposal: run constants, kept once per run

## Why
An integration poll reads its settings mapping and a lookup table once, then fans hundreds of
records out to sub-flows. Today the only way for a later step or a sub-flow to read those values
is to carry them on every item, so every item list, every run row and every sub-flow seed holds
them again. On a 512 MB instance a dry run over 446 records, each carrying a 119 KB settings
copy, ran out of memory while a run row was encoded as JSON.

## What changes
- A step MAY declare `runConstants` beside `type`: a list of field names it produces that belong
  to the run. After the step, the engine keeps each declared field once in the run's token (under
  `runConstants`, taken from the first item that carries it) and takes it off every item that holds
  exactly that value.
- Before every later step the engine lays the run's constants under each item the step receives,
  so steps, conditions and templates read `settings.x` as before. A field the item holds itself
  wins over a constant of the same name.
- A sub-flow inherits the constants through the token it is seeded with, so its seed items carry
  each record alone. A waited sub-flow's token comes back to the parent as before.
- A `runConstants` that is not a list of field names is refused when the flow is saved.

## Impact
Generic; no provider is named. A flow without `runConstants` runs exactly as before. A run walked
without a token (the in-memory dry run) keeps the declared fields on its items, as before. A step
that writes its whole item (an object write without `payloadFrom`) sees the constants as fields
too, so such a write names its payload with `payloadFrom`. Each child run row still stores the
constants once, in its token, so a queued child can run on its own.
