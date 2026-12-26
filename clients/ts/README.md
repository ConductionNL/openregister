# @conduction/openregister-client

TypeScript client for the Open Register API. Library major N speaks contract version N and sends `API-Version: N` on every call.

```ts
import { OpenRegisterClient } from '@conduction/openregister-client'

const client = new OpenRegisterClient({
  baseUrl: 'https://cloud.example.org',
  auth: { username: 'me', password: process.env.APP_PASSWORD! },
})
const { results, total } = await client.objects.list('zaken', 'zaak', { _limit: 10 })
```

Typed objects: `OPENREGISTER_USER=me OPENREGISTER_PASSWORD=... npx @conduction/openregister-client generate --url https://cloud.example.org --register zaken --out src/or-types.ts`, then `client.objects.get<Zaak>(...)`.

The client warns once about a deprecated contract, throws `ContractWithdrawn` on a 410 and `UnsupportedContractVersion` when the instance does not serve its version. Credentials are never logged or put in errors.
