# Proposal: a webhook trigger may verify with alternative credentials

## Why
A configuration package ships one webhook receiver flow for a provider, but the deliveries can
be signed in two ways: with a plain shared secret the administrator registered (a token route),
or with the webhook secret a provider app handed over, stored as one member of the app's
credential. Today the trigger's `verification.credentialRef` and `secretSelector` are fixed, so
switching routes means editing the flow by hand.

## What changes
- `verification.alternatives`: an ordered list of objects that each replace only
  `credentialRef` and `secretSelector` of the profile. A delivery is admitted when the profile's
  own credential or any alternative verifies it. Every other member (algorithm, header, prefix,
  signed content, timestamp window) stays the profile's.
- A malformed `alternatives` (not a list, or an entry that is not an object) is refused when the
  flow is saved and fails closed at delivery, like any malformed profile.

## Impact
Generic; no provider is named. A profile without `alternatives` verifies exactly as before. The
broker still checks each credential's owner and allowed apps, so an alternative cannot widen
who may use a credential.
