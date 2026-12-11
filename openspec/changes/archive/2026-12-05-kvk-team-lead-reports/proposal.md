---
kind: data
---

# Proposal: kvk-team-lead-reports

## Summary

The KvK board LpTeamLead gives the team lead (Ruud Hofstede) a "Doorlooptijd per zaaktype" card with a figure of average
lead time. The card reads dossiq's `/api/doorlooptijd/metrics`, a fleet-wide report that dossiq only answers for the
groups `controllers` and `beheerders` (`ReportingAudience::ALLOWED_GROUPS`). Ruud is in neither, so the card draws an
empty chart from a 403. A team lead of the Handelsregister sees every Handelsregister case, so the `kvk` cast puts him
in a `controllers` group.

## Scope

- The `kvk` cast declares a group `controllers` (gid `controllers`, display name "Controllers"), sub-admin Ruud.
- Ruud's groups gain `controllers`.

## Out of scope

No code changes. Dossiq's audience rule stays as it is. A group `controllers` that already exists on the instance is
kept and not recorded, so removing the set never deletes it.
