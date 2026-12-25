---
kind: code
---

# Proposal: the run page says a dry run wrote nothing; the overview shows a flow's identity

Engine findings F16 and 45 from the `integrations-as-flow-configuration` local integration (lane iafc-or-hygiene, Group C).

## Problem

A stored dry run (`mode: "dry-run"`) opens on the same run page as a real run. The only hint is "How it started: A test run", which the editor's real Run now shows too. A reader of a dry run that "created" 89 objects cannot tell that nothing was written.

## Proposed change

The run page shows an information card, "Dry run: nothing was written", above "About this run" when the run's `mode` is `dry-run`. It reuses the existing, already translated string of the record import dialog. A run with any other mode shows no card.

Finding 45: a flow carries `slug` and `configuration` since portable flows, but no page shows them. The flow overview lists both under "How it runs", with the existing translated labels "Slug" and "Configuration".

## Out of scope

- Editing `slug` and `configuration` in the flow editor's form (finding 45's other half).

- Marking dry runs in the run list (the list row carries no `mode`).
