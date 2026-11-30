---
kind: code
depends_on: []
---

# Proposal: example-set-changes-see-earlier-fragments

## Why

Found live by live-portaliq-1 (29 Nov 2026 18:49Z): on a fresh instance (NC 34, OpenRegister main,
portaliq/dossiq/pipelinq/opencatalogi development) `occ openregister:example-set:install zuiddrecht` was
refused whole. portaliq's `zuiddrecht.d/10-warmtenet-form.json` declares the change
`evenement-warmtenet-oost-formulier` on the pipelinq `campaignEvent` whose `reference` is `EVT-2026-0012`.
That object is created by pipelinq's fragment of the same install. The check pass looks a change's target
up on the instance only, and the check writes nothing. On a fresh instance it therefore found no such
event and refused the set, although the install writes the event before the change. Installing once
without portaliq's fragment and again with it worked.

A lookup (`lookups`) already resolves against the objects earlier fragments declare (`planned`). A
change did not.

## What changes

The lane's recommended option (a): during the check, a change whose `where` finds nothing on the
instance is matched against the objects the set declares up to that fragment, in the same register and
schema. The rule is the same as for a lookup. The changed object is then validated as the declared one
would be. The write pass is unchanged: by then the earlier fragment has written the object, and the
change reads the instance as before. A change by `object` key is unchanged.

## Out of scope

Changes on objects that a LATER fragment declares. Those still find nothing at install time either,
and keep being refused.
