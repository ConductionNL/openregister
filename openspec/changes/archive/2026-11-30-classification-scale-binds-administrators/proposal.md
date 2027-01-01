# A classification scale may bind administrators to their group clearance

## Why

A schema's `x-openregister-classification` block clears an administrator to
the top level, so no classification keeps an administrator out. dossiq's
team-only case types (social-domain-consent-and-safeguards 3.2,
REQ-SDC-SAFE-01) need an object an administrator outside the handling team
cannot read. Decided 29 Nov 2026 (coordinator, delegated): option (a), an
opt-in per scale, the default unchanged.

## What changes

- The block MAY declare `administratorClearance: "groups"`. An administrator
  then resolves their clearance from the group mappings and the default like
  every other signed-in principal. `"top"` (the default when the key is
  absent) keeps today's behaviour.
- Both layers honour it: the one-object check and the list query. On such a
  scale the list query narrows an administrator by classification; every
  other part of the administrator bypass (grants, deny rules, private rows)
  is unchanged.
- The declaration validator refuses any other value.

## Out of scope

- The `x-openregister-confidentiality` block's owner/administrator pass.
- Lock-out recovery: an administrator who needs a team-only object joins the
  team or a cleared group (runbook step of the consuming app).

## Impact

Opt-in: a schema that does not write the key reads exactly as before. No
public signature changes; `ClearanceResolver::forAdministrator()` gains an
optional `groups` argument.
