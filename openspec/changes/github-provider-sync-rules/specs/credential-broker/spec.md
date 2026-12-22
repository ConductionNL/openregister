## ADDED Requirements

### Requirement: The github provider allows what an organisation sync needs
The `github` provider SHALL allow the calls an organisation sync makes, and SHALL keep refusing other organisation calls.

#### Scenario: A sync follows GitHub's pagination and manages its webhook
- GIVEN a `github` credential
- WHEN a flow calls `GET /repositories/{id}/issues?page=2`, `GET /orgs/{org}/repos`, `GET /orgs/{org}/hooks`, `POST /orgs/{org}/hooks`, `DELETE /orgs/{org}/hooks/{id}` or `POST /repos/{owner}/{repo}/issues/{n}/comments`
- THEN the broker allows the call, host-locked to api.github.com

#### Scenario: Other organisation calls stay refused
- GIVEN a `github` credential
- WHEN a flow calls `GET /orgs/{org}/members`, `PATCH /orgs/{org}`, `DELETE /orgs/{org}` or `PATCH /orgs/{org}/hooks/{id}`
- THEN the broker refuses it
