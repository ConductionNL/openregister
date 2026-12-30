# Tasks

- [x] Confirm what `appNonceAdmits()` in `CredentialController::sessionBrokerRequest()` already guarantees: it refuses, and a test covers it
- [x] Find the sessionless personal-scope read path: `NextcloudVaultCredentialStore::vaultOwner()` already fails closed
- [x] Log the refusal and test it
