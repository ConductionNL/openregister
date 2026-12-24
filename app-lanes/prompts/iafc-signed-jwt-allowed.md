> **STOPPED 24 Dec 2026: built locally by the coordinator (apps-extra-11) on Ruben's order ("This is blocking so lets build and fix it locally"). Do not lease.**

# Lane iafc-signed-jwt-allowed: a source may call signedJwtExchangeToken (24 Dec 2026, priority 1, small and URGENT)

First read `app-lanes/prompts/iafc/COMMON.md`, and follow it. App: integriq, branch `fix/signed-jwt-exchange-allowed` from `main`. ONE small PR to `main`.

## Why
On cloud.conduction.nl (integriq 0.5.0-beta.7) the `github-app` source (configurations/github-app/sources/github-app.json, header `Authorization: Bearer {{ signedJwtExchangeToken(source) }}`) fails every call:
`Function "signedJwtExchangeToken" is not allowed in "sourceConfig (string template …)" at line 1.`
`lib/Service/CallService.php:348` renders source configuration in a Twig sandbox with `allowedFunctions: ['oauthToken', 'decosToken', 'jwtToken', 'date', 'max', 'min', 'random']`; `signedJwtExchangeToken` (registered in `lib/Twig/AuthenticationExtension.php:43`) is missing. This blocks the whole GitHub App route, so the GitHub sync cannot go live.

## What to build
- Add `signedJwtExchangeToken` to that allow-list. Search for every other sandbox allow-list that renders source configuration (`allowedFunctions`, `SecurityPolicy`) and add it where the other token functions (`oauthToken`, `jwtToken`) already are; nowhere else.
- Better: derive the list from `AuthenticationExtension`'s functions so a new token function cannot be forgotten again. Only if that is a small change.
- A unit test that renders a source header using `signedJwtExchangeToken` through the sandbox (mock the runtime), and that fails on the old list.

## Do NOT
Do not merge or release; the coordinator (local session apps-extra-11) merges and cuts integriq 0.5.0-beta.8.

## Finished
PR open, diff check plus the unit tests of the touched classes and `composer check:strict` once, inherited reds named. Append the link to `iafc/RESULTS.md`, create `accounts/done/iafc-signed-jwt-allowed`, say finished.
