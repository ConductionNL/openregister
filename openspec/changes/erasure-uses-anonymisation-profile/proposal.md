# Proposal: a data subject's erasure follows the schema's anonymisation profile

## Problem

REQ-AAO-005 says one implementation treats a property the same way for an erasure and for the archival anonymisation. The code does not. The archival pass (`AnonymisationRun::draftPlan()`) goes through `AnonymisationService::anonymise()` with the schema's profile (remove, fixed value, salted pseudonym, generalise). The erasure in pseudonymise mode (`DataSubjectRequestService::pseudonymise()` and `scrub()`) ignores the profile and replaces every string equal to the subject id or a matched value with the fixed marker `[erased]`. The same property therefore ends up with two different values depending on the route.

## Change

- `DataSubjectRequestService::pseudonymise()` applies the schema's anonymisation profile, through `AnonymisationService`, to the properties the profile declares.
- The `[erased]` scrub stays for values the profile does not cover, so an erasure on a schema without a profile behaves as before.
- The erasure uses the same salt source as the archival pass, so a property carries one family of pseudonym.

## Out of scope

- Changing the profile format or the archival run.
- Restamping records that were already erased.

## Impact

Behaviour change for erasures on schemas that carry a profile: the declared properties get the profile's treatment instead of `[erased]`.
