# Tasks

## 1. Capability

- [x] 1.1 `PlatformCapability` publishes `apiPath` (`ApiPathAliases::VERSION_PREFIX`).

## 2. OpenRegister's own frontend

- [x] 2.1 Every call under `src/` to an unversioned API path that has a
      `/api/v1/` alias calls the alias (`filesMultipart` as `files-multipart`);
      GraphQL and the other unaliased paths keep their path.

## 3. Verification

- [x] 3.1 `PlatformCapabilityTest` asserts `apiPath`.
- [x] 3.2 Full jest suite with the rewritten URLs.
- [ ] 3.3 Live on the sandbox reference stack: OR pages make no request to a
      deprecated path (no `Deprecation` header in the responses).
