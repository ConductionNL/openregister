# Tasks: authorization-service-public-hardened

- [x] 1.1 Public `authorizeJwt`, `authorizeBasic`, `authorizeOAuth`, `authorizeApiKey`; new `authorizeNcSession` with CSRF check and allow-list.
- [x] 1.2 `ConsumerSource` + `ConsumerMapperSource` + `ResolvedConsumer`; optional source on the JWT and API-key entry points; `getResolvedConsumer()`.
- [x] 1.3 `JwtValidator` and `RsaJwsVerifier`: RS/PS verification with the pinned algorithm only; iat-in-future, nbf and jti replay refusal; no lifetime cap (Q4 open).
- [x] 1.4 Allow-list on Basic and OAuth; OAuth requires a Bearer header on the request; credentials act through `setVolatileActiveUser()`.
- [x] 2.1 `tests/Unit/Service/AuthorizationServiceHardeningTest.php`: tokens really signed (RSA keys generated in the test, web-token JWSBuilder), the real validator and verifier; red on development.
- [x] 2.2 `tests/Unit/Service/AuthorizationServiceTest.php` follows the volatile setter, the allow-list and the Bearer guard.
- [x] 3.1 integriq migrates its AuthorizationService onto this one with a `ConsumerSource` over its `consumer` schema (integriq lane; tell integriq).
  - Done in integriq (read 5 Dec 2026, or-x2, integriq development 1be5825): `lib/Service/Consumer/IntegriqConsumerSource.php` implements `ConsumerSource` over integriq's consumers, and `OpenRegisterCredentialBridge` runs every inbound check (JWT HS/RS/PS, Basic, OAuth, API key, Nextcloud session, jti replay, issue time) in OpenRegister's `AuthorizationService`; integriq's own `AuthorizationService` is gone. What stays in integriq is its own: the 3600-second lifetime cap (Q4 open), its exception type and the consumer object for rate limits. On an OpenRegister without the public entry points every check is refused.
