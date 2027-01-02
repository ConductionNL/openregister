# The credential broker names a user's own credential for a provider

## Why

Buildiq's GitHub search used the reader's GitHub credential, which the browser looked up in the credentials list and passed along. Its Templates page becomes a store page with sections (ConductionNL/buildiq#2876), and a section cannot do that lookup. The broker is the authoritative gate for credentials anyway, so the app should be able to ask it.

## What changes

`CredentialBrokerService::personalCredentialFor(uid, provider)` answers the id of the user's own personal credential for that provider, the oldest when there are several, or null. It never answers an organisation credential or another user's, and it reads no secret.

Story: ConductionNL/openregister#22478.
