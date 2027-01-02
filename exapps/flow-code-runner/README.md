# flow-code-runner

The ExApp that runs the JavaScript of an OpenRegister flow code step
(`openregister.code`). Authored code never runs in the Nextcloud process: the
step sends `{ source, mode, items, limits }` to `POST /run` through AppAPI and
takes back `{ items, logs, durationMs }`, or `{ error, logs }` with HTTP 422.

## What a run gets

- A fresh `isolated-vm` 7 isolate per call, disposed afterwards. It needs Node 24 or later; the image is built on `node:24-bookworm-slim`.
- `perItem` (default): the source is a function body that sees `item` and
  `itemIndex` and returns the item. Returning nothing keeps the item as the
  code left it. `allItems`: the source sees `items` and returns a list.
- `console.log`, `info`, `warn` and `error` lines come back as `logs` (at most
  200 lines of 2,000 characters).
- `limits.timeoutMs` (default 5,000) and `limits.memoryMb` (default 64, at
  least 8). A limit above the runner's ceiling is refused, not cut:
  `RUNNER_MAX_TIMEOUT_MS` (default 30,000) and `RUNNER_MAX_MEMORY_MB`
  (default 256).
- No `require`, `process` or file system. `fetch` exists only when
  `limits.egress` lists host names, and then only to those hosts over http or
  https, never to an address that resolves to a private, loopback or
  link-local range, without following redirects, and with response bodies
  up to 5 MB.

## Routes

| Route | Signed | Answers |
| --- | --- | --- |
| `GET /heartbeat` | no | `{status: "ok"}` (AppAPI asks it before registration) |
| `GET /health` | yes | `{status: "ok"}`; OpenRegister shows the code step while this answers |
| `POST /run` | yes | the run, see above; 400 for a request it cannot take |
| `PUT /enabled`, `POST /init` | yes | AppAPI's lifecycle calls |

A signed request carries AppAPI's `AUTHORIZATION-APP-API` header with this
ExApp's `APP_SECRET`; anything else is a 401.

## Install

The image is built and pushed by the `Flow code runner image` workflow
(`.github/workflows/flow-code-runner-image.yml`, started by hand in the release
window). It tags `ghcr.io/conductionnl/flow-code-runner` with the version in
`appinfo/info.xml` and prints the digest in the run's summary: pin the image by
that digest. The current release is

```text
ghcr.io/conductionnl/flow-code-runner:1.0.0@sha256:c73680922452ace32caa1f4c1c717c68ef2a388c8c82a30539afc11daa6f4dc3
```

(release-window run 49087202116, 13 Dec 2026). Then register it with AppAPI on a deploy daemon:

```bash
php occ app_api:app:register flow-code-runner <daemon> \
	--info-xml exapps/flow-code-runner/appinfo/info.xml
php occ app_api:app:enable flow-code-runner
```

AppAPI sets `APP_SECRET`, `APP_HOST` and `APP_PORT`. The image mounts no
volume and runs as the unprivileged `node` user.

## Test

```bash
npm ci && npm test
```

The suite runs a per-item and an all-items script, a timeout, a memory
overrun, a refused `fetch` to an undeclared host and to a private address,
and the HTTP surface with and without AppAPI's signature.
