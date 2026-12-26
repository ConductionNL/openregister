import { ApiError, ContractWithdrawn, UnsupportedContractVersion } from './errors.js'
import { CONTRACT_VERSION, LIBRARY_VERSION } from './version.js'

export type Credentials =
  | { username: string; password: string }
  | { token: string }

export interface DeprecationNotice {
  /** Sunset date from the `Sunset` header, when the server sent one. */
  sunset?: string
  /** Successor contract version from the `Link` header, when named. */
  successorVersion?: string
}

export interface ClientOptions {
  /** Base URL of the Nextcloud instance, for example `https://cloud.example.org`. */
  baseUrl: string
  /** App password (basic) or bearer token. Never written to disk or logged. */
  auth: Credentials
  /** Called once per client when the server marks the contract deprecated. Defaults to `console.warn`. */
  onDeprecation?: (notice: DeprecationNotice) => void
  /** Replaces the global `fetch`, for tests or proxies. */
  fetch?: typeof fetch
}

export type Query = Record<string, string | number | boolean | undefined>

export interface ObjectList<T> {
  results: T[]
  total: number
  page: number
  pages: number
}

type Json = Record<string, unknown>

export class OpenRegisterClient {
  readonly objects: ObjectsApi
  readonly files: FilesApi
  readonly audit: AuditApi

  private readonly root: string
  private readonly authorization: string
  private readonly fetchImpl: typeof fetch
  private readonly onDeprecation: (notice: DeprecationNotice) => void
  private versionsChecked?: Promise<void>
  private warned = false

  constructor(options: ClientOptions) {
    this.root = `${options.baseUrl.replace(/\/+$/, '')}/index.php/apps/openregister/api`
    this.authorization = 'token' in options.auth
      ? `Bearer ${options.auth.token}`
      : `Basic ${Buffer.from(`${options.auth.username}:${options.auth.password}`).toString('base64')}`
    this.fetchImpl = options.fetch ?? ((...args) => fetch(...args))
    this.onDeprecation = options.onDeprecation ?? ((notice) => {
      const parts = [`Open Register contract ${CONTRACT_VERSION} is deprecated`]
      if (notice.sunset) parts.push(`sunset ${notice.sunset}`)
      if (notice.successorVersion) parts.push(`move to version ${notice.successorVersion}`)
      console.warn(parts.join(', '))
    })
    this.objects = new ObjectsApi(this)
    this.files = new FilesApi(this)
    this.audit = new AuditApi(this)
  }

  /** The contract versions the instance serves. */
  async versions(): Promise<Json> {
    return this.send('GET', '/versions', { skipVersionCheck: true })
  }

  /** What the instance can do. */
  async capabilities(): Promise<Json> {
    return this.send('GET', '/capabilities')
  }

  /** URL of the GraphQL endpoint; use any GraphQL client against it. */
  graphqlUrl(): string {
    return `${this.root}/graphql`
  }

  /** @internal */
  async send<T = unknown>(
    method: string,
    path: string,
    opts: { query?: Query; body?: unknown; skipVersionCheck?: boolean; raw?: boolean; formData?: FormData } = {},
  ): Promise<T> {
    if (!opts.skipVersionCheck) await this.checkContract()
    const url = new URL(`${this.root}${path}`)
    for (const [key, value] of Object.entries(opts.query ?? {})) {
      if (value !== undefined) url.searchParams.set(key, String(value))
    }
    const headers: Record<string, string> = {
      Authorization: this.authorization,
      'API-Version': CONTRACT_VERSION,
      Accept: 'application/json',
      'User-Agent': `openregister-client-ts/${LIBRARY_VERSION} node/${process.versions.node}`,
    }
    let body: BodyInit | undefined
    if (opts.formData) {
      body = opts.formData
    } else if (opts.body !== undefined) {
      headers['Content-Type'] = 'application/json'
      body = JSON.stringify(opts.body)
    }
    const response = await this.fetchImpl(url, { method, headers, body })
    this.noteDeprecation(response)
    if (response.status === 410) {
      const data = await safeJson(response)
      const successor = (data as Json | undefined)?.successorVersion
      throw new ContractWithdrawn(successor === undefined ? undefined : String(successor))
    }
    if (!response.ok) {
      const data = await safeJson(response)
      const message = (data as Json | undefined)?.message ?? (data as Json | undefined)?.error
      throw new ApiError(response.status, `${method} ${path} failed with ${response.status}${message ? `: ${String(message)}` : ''}`, data)
    }
    if (opts.raw) return (await response.arrayBuffer()) as T
    if (response.status === 204) return undefined as T
    return (await response.json()) as T
  }

  private checkContract(): Promise<void> {
    this.versionsChecked ??= this.versions().then((data) => {
      const list = Array.isArray(data.versions) ? (data.versions as Json[]) : []
      const served = list
        .filter((v) => v.status === 'supported' || v.status === 'deprecated')
        .map((v) => String(v.version))
      if (!served.includes(CONTRACT_VERSION)) {
        this.versionsChecked = undefined
        throw new UnsupportedContractVersion(CONTRACT_VERSION, served)
      }
    })
    return this.versionsChecked
  }

  private noteDeprecation(response: Response): void {
    if (this.warned || !response.headers.has('Deprecation')) return
    this.warned = true
    const link = response.headers.get('Link') ?? ''
    const successor = /\/(\d+)\/oas>;\s*rel="successor-version"/.exec(link)
    this.onDeprecation({
      sunset: response.headers.get('Sunset') ?? undefined,
      successorVersion: successor?.[1],
    })
  }
}

async function safeJson(response: Response): Promise<unknown> {
  try {
    return await response.json()
  } catch {
    return undefined
  }
}

const seg = encodeURIComponent

class ObjectsApi {
  constructor(private readonly client: OpenRegisterClient) {}

  list<T = Json>(register: string, schema: string, query?: Query): Promise<ObjectList<T>> {
    return this.client.send('GET', `/objects/${seg(register)}/${seg(schema)}`, { query })
  }

  get<T = Json>(register: string, schema: string, id: string): Promise<T> {
    return this.client.send('GET', `/objects/${seg(register)}/${seg(schema)}/${seg(id)}`)
  }

  create<T = Json>(register: string, schema: string, data: Partial<T>): Promise<T> {
    return this.client.send('POST', `/objects/${seg(register)}/${seg(schema)}`, { body: data })
  }

  update<T = Json>(register: string, schema: string, id: string, data: Partial<T>): Promise<T> {
    return this.client.send('PUT', `/objects/${seg(register)}/${seg(schema)}/${seg(id)}`, { body: data })
  }

  patch<T = Json>(register: string, schema: string, id: string, data: Partial<T>): Promise<T> {
    return this.client.send('PATCH', `/objects/${seg(register)}/${seg(schema)}/${seg(id)}`, { body: data })
  }

  delete(register: string, schema: string, id: string): Promise<void> {
    return this.client.send('DELETE', `/objects/${seg(register)}/${seg(schema)}/${seg(id)}`)
  }

  search<T = Json>(query: Query): Promise<ObjectList<T>> {
    return this.client.send('GET', '/objects', { query })
  }
}

class FilesApi {
  constructor(private readonly client: OpenRegisterClient) {}

  list(register: string, schema: string, id: string): Promise<Json> {
    return this.client.send('GET', `/objects/${seg(register)}/${seg(schema)}/${seg(id)}/files`)
  }

  upload(register: string, schema: string, id: string, name: string, content: Blob): Promise<Json> {
    const form = new FormData()
    form.append('file', content, name)
    return this.client.send('POST', `/objects/${seg(register)}/${seg(schema)}/${seg(id)}/files`, { formData: form })
  }

  download(fileId: string | number): Promise<ArrayBuffer> {
    return this.client.send('GET', `/files/${seg(String(fileId))}/download`, { raw: true })
  }
}

/** Read-only: the audit log can be read and never written. */
class AuditApi {
  constructor(private readonly client: OpenRegisterClient) {}

  forObject(register: string, schema: string, id: string, query?: Query): Promise<Json> {
    return this.client.send('GET', `/objects/${seg(register)}/${seg(schema)}/${seg(id)}/audit-trails`, { query })
  }
}
