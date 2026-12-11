---
kind: code
---

# Proposal: kvk-cast-organisation-profile

## Summary

The organisation page (`cn:organisation-detail`, nextcloud-vue) and the `registered-organisation` party profile
(change `organisation-register-profile`) need data: officers, beneficial owners, establishments, activity codes and
related organisations on the demo's companies. The KvK example set's cast is the one place that data lives; dossiq
and pipelinq copy it into their own records with `{{cast:<key>.<field>}}` (feasibility gap 1, data).

## Scope

- **Cast data.** The eight cast organisations in `lib/Settings/example-sets/kvk.json` carry the profile properties:
  `legalStatus`, `statutoryName`, `statutorySeat`, `incorporatedOn`, `financialYearEnd`, `activityCodes`,
  `establishments`, `officers`, `beneficialOwners`, `relatedOrganisations`. Fictional people and numbers from the cast
  only; days inside the demo are offsets (`{{date:-21}}`).
- **A cast value may hold a day relative to the install day.** A whole `{{cast:...}}` placeholder fills the
  placeholders inside the value it quotes, so a list copied from the cast carries real dates. A cast value that quotes
  the cast again is a gap, so a fill never loops. Generic: every example set's cast gains this.

## Out of scope

The dossiq and pipelinq fragments that copy these fields (their own PRs).
