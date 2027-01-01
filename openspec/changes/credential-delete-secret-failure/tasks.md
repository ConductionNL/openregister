# Tasks: a credential whose secret cannot be removed says so

- [x] 1.1 `CredentialDeletion::deleteCredential` catches a failure of `CredentialStore::delete` and answers 500 with the message and the credential id.
- [x] 1.2 PHPUnit: `CredentialControllerTest::testASecretTheStoreCannotRemoveIsReported`.
