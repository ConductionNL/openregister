# Broker refusals by nonce are logged

## Why
A browser broker call whose per-app nonce was minted for another app is refused with 403, but nothing recorded the refusal. Story #17231 asks that the refusal is on the audit trail. The other two scenarios of the story (a personal credential read without an identity fails closed, and the cron path with an acting user works) were already built and tested.

## What changes
`CredentialController::sessionBrokerRequest()` writes one warning line naming the credential, the app the call asked for and the user, when the nonce does not admit the app. The nonce itself is never logged.

## Impact
Capability `credential-broker`. No API shape change.
