import { describe, expect, it, vi } from 'vitest'
import { ContractWithdrawn, OpenRegisterClient, UnsupportedContractVersion } from '../src/index.js'

const VERSIONS = { versions: [{ version: '1', status: 'supported' }] }

function json(body: unknown, init: ResponseInit = {}): Response {
  return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' }, ...init })
}

function make(handler: (url: URL, init: RequestInit) => Response, onDeprecation?: (n: unknown) => void) {
  const calls: Array<{ url: URL; init: RequestInit }> = []
  const fetchStub = vi.fn(async (input: URL | string, init: RequestInit = {}) => {
    const url = new URL(String(input))
    calls.push({ url, init })
    if (url.pathname.endsWith('/api/versions')) return json(VERSIONS)
    return handler(url, init)
  })
  const client = new OpenRegisterClient({
    baseUrl: 'https://cloud.example.org/',
    auth: { username: 'u', password: 'secret' },
    fetch: fetchStub as unknown as typeof fetch,
    onDeprecation,
  })
  return { client, calls }
}

describe('OpenRegisterClient', () => {
  it('lists objects with the API-Version header and the client User-Agent', async () => {
    const { client, calls } = make(() => json({ results: [{ id: 1 }], total: 1, page: 1, pages: 1 }))
    const list = await client.objects.list('zaken', 'zaak', { _limit: 10 })
    const call = calls.find((c) => c.url.pathname.endsWith('/objects/zaken/zaak'))!
    expect(call.url.pathname).toBe('/index.php/apps/openregister/api/objects/zaken/zaak')
    expect(call.url.search).toBe('?_limit=10')
    const headers = call.init.headers as Record<string, string>
    expect(headers['API-Version']).toBe('1')
    expect(headers['User-Agent']).toMatch(/^openregister-client-ts\/\d+\.\d+\.\d+/)
    expect(list.total).toBe(1)
  })

  it('reads the audit log of an object and offers no write method', async () => {
    const { client, calls } = make(() => json({ results: [] }))
    await client.audit.forObject('zaken', 'zaak', 'abc')
    expect(calls.at(-1)!.url.pathname).toMatch(/\/objects\/zaken\/zaak\/abc\/audit-trails$/)
    expect(Object.getOwnPropertyNames(Object.getPrototypeOf(client.audit)).sort()).toEqual(['constructor', 'forObject'])
  })

  it('warns once per client about a deprecated contract', async () => {
    const warn = vi.fn()
    const { client } = make(
      () => json({ results: [] }, { headers: { Deprecation: 'true', Sunset: 'Wed, 30 Jun 2027 00:00:00 GMT', Link: '</apps/openregister/api/versions/2/oas>; rel="successor-version"' } }),
      warn,
    )
    await client.objects.list('a', 'b')
    await client.objects.list('a', 'b')
    await client.objects.list('a', 'b')
    expect(warn).toHaveBeenCalledTimes(1)
    expect(warn).toHaveBeenCalledWith({ sunset: 'Wed, 30 Jun 2027 00:00:00 GMT', successorVersion: '2' })
  })

  it('raises ContractWithdrawn with the successor on a 410', async () => {
    const { client } = make(() => json({ successorVersion: '2' }, { status: 410 }))
    await expect(client.objects.get('zaken', 'zaak', 'x')).rejects.toMatchObject({
      name: 'ContractWithdrawn',
      successorVersion: '2',
    })
    await expect(client.objects.get('zaken', 'zaak', 'x')).rejects.toBeInstanceOf(ContractWithdrawn)
  })

  it('throws UnsupportedContractVersion when the instance does not serve the version', async () => {
    const client = new OpenRegisterClient({
      baseUrl: 'https://x',
      auth: { token: 't' },
      fetch: (async () => json({ versions: [{ version: '2', status: 'supported' }] })) as unknown as typeof fetch,
    })
    await expect(client.objects.list('a', 'b')).rejects.toBeInstanceOf(UnsupportedContractVersion)
  })

  it('never leaks the credential into an error', async () => {
    const { client } = make(() => json({ message: 'nope' }, { status: 403 }))
    const error = await client.objects.get('a', 'b', 'c').catch((e: Error) => e)
    expect(String((error as Error).message) + JSON.stringify(error)).not.toContain('secret')
    expect((error as { status: number }).status).toBe(403)
  })

  it('sends a bearer token when given one', async () => {
    const calls: Array<Record<string, string>> = []
    const client = new OpenRegisterClient({
      baseUrl: 'https://x',
      auth: { token: 'tok' },
      fetch: (async (input: URL, init: RequestInit) => {
        calls.push(init.headers as Record<string, string>)
        return String(input).endsWith('/versions') ? json(VERSIONS) : json({ results: [] })
      }) as unknown as typeof fetch,
    })
    await client.objects.list('a', 'b')
    expect(calls.at(-1)!.Authorization).toBe('Bearer tok')
  })

  it('returns the GraphQL url', () => {
    const { client } = make(() => json({}))
    expect(client.graphqlUrl()).toBe('https://cloud.example.org/index.php/apps/openregister/api/graphql')
  })
})
