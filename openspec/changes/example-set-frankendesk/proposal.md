---
kind: config
---

# Proposal: example-set-frankendesk

## Summary

La Frankendesk is the demo of a shared workplace office that onboards public organisations onto one Nextcloud
workplace. Its boards (design-system `screens-src/frankendesk/PqOrganisation` and `DqCase`) show one client,
Stadt Freiburg, with four contact persons, and its onboarding case handled by Inês Carvalho. Today the demo only has
the generic `dossiq:demo:seed` and `pipelinq:demo:seed` data, so those two boards cannot be compared with the live
pages.

## Scope

- **A cast for the set `frankendesk`.** `lib/Settings/example-sets/frankendesk.json`: the staff Inês Carvalho
  (adopted from Launchpad's `frankendesk-boards` seed), Jonas Weber and Sofia Oliveira; the contacts Mathilde
  Lefèvre, Klaus Berger, Anja Schmitt and Rolf Maier without an account; the organisation Stadt Freiburg
  (`ORG-2026-0087`, Duitsland, 320 werkplekken). The groups are the seed's own (`staff`, `digital-policy`).
- No code changes: the loader already supports everything the cast needs.

## Out of scope

The dossiq fragment (the onboarding case) and the pipelinq fragment (client, contacts, contact moments): their own
PRs in those repositories. Installing the set in the La Frankendesk image: a frankendesk PR.
