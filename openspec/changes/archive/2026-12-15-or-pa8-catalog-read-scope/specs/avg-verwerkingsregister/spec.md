# AVG Verwerkingsregister (delta)

## MODIFIED Requirements

### Requirement: Register, log, and export surfaces MUST be admin-only by default with FG delegation and tenant isolation (OR-PA-8)

The system MUST require the Nextcloud `admin` group by default on all
verwerkingsregister management (creating, updating and archiving
activities), processing-log inquiry, and per-subject export surfaces (no
`#[NoAdminRequired]`; NC SecurityMiddleware default posture), with
delegation of the inquiry and export surfaces to a configurable
privacy-officer (FG) group. The read of the activity catalog itself (the
activity list, one activity, and the Art 30 §4 accountability report) is
the exception: it describes processing and holds no data of a data
subject, so it MUST be answered to any authenticated user within their
active organisation, exactly as `verwerkingsregister-api` states, and to
nobody outside it. Activities, log entries, exports, and API
results MUST be organisation-scoped: one organisation's privacy officer
MUST NOT see another organisation's register or log. Every list surface
MUST accept a register filter so an app's FG view can present only its
own slice.

#### Scenario: Non-privileged user is denied
- **GIVEN** an authenticated user in neither `admin` nor the privacy-officer group
- **WHEN** they call a register write, the log-inquiry, or the per-subject export endpoint
- **THEN** the request MUST be rejected with no data disclosed

#### Scenario: Non-privileged user reads their organisation's activity catalog only
- **GIVEN** an authenticated user in neither `admin` nor the privacy-officer group, whose active organisation is `A`
- **WHEN** they list the processing activities, read one, or request the accountability report
- **THEN** only the activities whose `organisationId` is `A` MUST be returned, with no log entry and no data of a data subject
- **AND** without an active organisation they MUST be given an empty list and HTTP 404 on a single read

#### Scenario: Privacy-officer delegation
- **GIVEN** a user in the configured privacy-officer group who is not an admin
- **WHEN** they open the log inquiry and generate a per-subject extract
- **THEN** both MUST succeed

#### Scenario: App slice via register filter
- **GIVEN** log entries from the procest and scholiq registers in one organisation
- **WHEN** the inquiry is called with the procest register filter
- **THEN** only entries from that register MUST be returned

#### Scenario: Organisations are isolated
- **GIVEN** two organisations sharing an instance
- **WHEN** organisation A's privacy officer lists activities or log entries
- **THEN** only organisation A's records MUST be returned, with no indication of organisation B's data
