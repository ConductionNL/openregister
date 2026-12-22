---
kind: code
---

# Proposal: the run page says a dry run wrote nothing

Engine finding F16 from the `integrations-as-flow-configuration` local integration (lane iafc-or-hygiene, Group C).

## Problem

A stored dry run (`mode: "dry-run"`) opens on the same run page as a real run. The only hint is "How it started: A test run", which the editor's real Run now shows too. A reader of a dry run that "created" 89 objects cannot tell that nothing was written.

## Proposed change

The run page shows an information card, "Dry run: nothing was written", above "About this run" when the run's `mode` is `dry-run`. It reuses the existing, already translated string of the record import dialog. A run with any other mode shows no card.

## Out of scope

- Marking dry runs in the run list (the list row carries no `mode`).
