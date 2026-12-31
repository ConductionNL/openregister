# Tasks: mapping-user-email

- [x] 1. A spec delta in this change naming `userEmail(id)` and its scenarios.
- [x] 2. `userEmail(id)` in OpenRegister's mapping user functions, read through `IUserManager` (`MappingUserResolver::email`, registered by `MappingUserFunctionsListener`).
- [x] 3. Unit tests for an account with, without and unknown e-mail. Verify: `MappingUserResolverTest::testUserEmailGivesTheAccountsAddress`, `testUserEmailIsNullWithoutAnAddressOrAccount`, `testTheListenerRegistersUserEmail`, and `testTheListenerRegistersAndAllowlistsResolveUser` for the allowlist.
