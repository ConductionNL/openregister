# @conduction/openregister-client

The official OpenRegister client for TypeScript and JavaScript. List, read, create, update and delete objects, search across schemas, work with an object's files, and read its audit log, without writing HTTP calls by hand.

```ts
import { OpenRegisterClient } from '@conduction/openregister-client'

const client = new OpenRegisterClient({
	baseUrl: 'https://cloud.example.nl',
	credentials: { user: 'me', password: process.env.OR_APP_PASSWORD },
})
const page = await client.objects.list('zaken', 'zaak', { _limit: 10 })
console.log(page.total, page.results)
```

## Contract versions

Library major 1 speaks OpenRegister API contract 1 and sends `API-Version: 1` on every call. On first use it reads `GET /api/versions` once and refuses an instance that does not serve contract 1 (`UnsupportedContractVersion`). When the instance marks the contract deprecated, you get one warning per process with the sunset date and the successor (`onDeprecation`, by default `console.warn`). When the contract is withdrawn, a call raises `ContractWithdrawn` with `successorVersion`.

## Credentials

Pass an app password (`{ user, password }`) or a bearer token (`{ token }`). The client never stores a credential and never puts the `Authorization` header in an error.

## Development

`npm test` runs the unit tests with Node's own test runner (Node 22.6 or newer). `npm run typecheck` checks the types; `npm run build` writes the ESM and CommonJS builds to `dist/`.

The library lives in the OpenRegister repository under `clients/ts` and publishes from here (decision on ConductionNL/openregister#16992, 26 Dec 2026).

## Contract suite

Run the contract suite against an instance with an administrator app password; it creates and removes its own register and schema:

    openregister-client contract-test --base-url https://cloud.example.nl --user admin --password <app password>
