# frontend-app-bootstrap

## ADDED Requirements

### Requirement: The boot list reads are revalidated, not resent

The schema list (`GET /api/schemas`) and the register list
(`GET /api/registers`) MUST answer with an ETag computed over the final
payload as the caller receives it, and with `Cache-Control: private,
no-cache`, so a browser may keep the answer but MUST revalidate it. A request
whose `If-None-Match` matches the current tag MUST be answered with HTTP 304
and no body. The answer MUST still be computed on every request, so any change
in the data, the caller or the request parameters gives a different tag and a
full answer. An answer that cannot be encoded MUST go out without a tag and
with the default `no-store` header.

#### Scenario: An unchanged list is answered with a 304

- **GIVEN** a caller who read `GET /api/schemas` and kept its ETag
- **WHEN** the caller asks again with `If-None-Match` set to that tag and no
  schema changed
- **THEN** the response SHALL be HTTP 304 without a body

#### Scenario: A changed list is answered in full

- **GIVEN** a caller who kept the ETag of `GET /api/registers?_extend[]=@self.stats`
- **WHEN** a register or one of its counts changed before the next request
- **THEN** the response SHALL be HTTP 200 with the new list and a new ETag

#### Scenario: Shared caches do not keep the answer

- **WHEN** either list is answered
- **THEN** its `Cache-Control` SHALL be `private, no-cache`
