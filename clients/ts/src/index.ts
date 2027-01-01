// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * The official OpenRegister client for TypeScript and JavaScript.
 *
 * A small hand-written client over the fixed platform surface of design D-2 in
 * openspec/changes/api-client-libraries: the register and schema are arguments,
 * so one package serves every register. Library major N speaks contract N (D-3)
 * and sends `API-Version: N` on every call. Credentials stay with the caller (D-7).
 */

/** The contract major this library major speaks (design D-3). */
export const CONTRACT_VERSION = '1'

/** The library version, sent in the User-Agent the caller record reads (design D-4). */
export const LIBRARY_VERSION = '1.0.0'

/** Query parameters for a list or search call. */
export type Query = Record<string, string | number | boolean | undefined>

/** A page of objects as the list route answers it. */
export interface ObjectPage<T> {
	results: T[]
	total: number
	page: number
	pages: number
}

/** A deprecation notice, given once per process (design D-3). */
export interface DeprecationNotice {
	version: string
	sunset: string | null
	successorVersion: string | null
}

/** Credentials: an app password (basic auth) or a bearer token (design D-7). */
export type Credentials =
	| { user: string, password: string }
	| { token: string }

/** Options for a new client. */
export interface ClientOptions {
	/** The Nextcloud base URL, for example `https://cloud.example.nl`. */
	baseUrl: string
	credentials?: Credentials
	/** Called once per process when the instance marks the contract deprecated; defaults to `console.warn`. */
	onDeprecation?: (notice: DeprecationNotice) => void
	/** A fetch implementation; defaults to the global `fetch`. */
	fetch?: typeof fetch
}

/** Any answer that is not a success. Never carries the Authorization header (design D-7). */
export class OpenRegisterError extends Error {
	readonly status: number
	readonly body: unknown

	constructor(message: string, status: number, body: unknown) {
		super(message)
		this.name = 'OpenRegisterError'
		this.status = status
		this.body = body
	}
}

/** The instance withdrew the contract this library speaks: a 410 naming its successor. */
export class ContractWithdrawn extends OpenRegisterError {
	readonly successorVersion: string | null

	constructor(successorVersion: string | null, body: unknown) {
		super(
			`OpenRegister withdrew API contract ${CONTRACT_VERSION}`
				+ (successorVersion !== null ? `; move to contract ${successorVersion}` : ''),
			410,
			body,
		)
		this.name = 'ContractWithdrawn'
		this.successorVersion = successorVersion
	}
}

/** The instance does not serve the contract this library speaks. */
export class UnsupportedContractVersion extends Error {
	readonly served: string[]

	constructor(served: string[]) {
		super(`OpenRegister does not serve API contract ${CONTRACT_VERSION}; it serves ${served.join(', ') || 'none'}`)
		this.name = 'UnsupportedContractVersion'
		this.served = served
	}
}

let deprecationGiven = false

/** Lets a test start a fresh process' worth of deprecation state. */
export function resetDeprecationNotice(): void {
	deprecationGiven = false
}

/**
 * Reads the successor version from a `Link` header such as
 * `</api/versions/2>; rel="successor-version"`.
 */
export function successorFromLink(link: string | null): string | null {
	if (link === null) {
		return null
	}
	for (const part of link.split(',')) {
		if (/rel="?successor-version"?/.test(part) === false) {
			continue
		}
		const match = /versions\/(\d+)/.exec(part)
		if (match !== null) {
			return match[1]
		}
	}
	return null
}

function encode(segment: string): string {
	return encodeURIComponent(segment)
}

function base(register: string, schema: string): string {
	return `/api/objects/${encode(register)}/${encode(schema)}`
}

function queryString(query: Query | undefined): string {
	if (query === undefined) {
		return ''
	}
	const params = new URLSearchParams()
	for (const [key, value] of Object.entries(query)) {
		if (value !== undefined) {
			params.append(key, String(value))
		}
	}
	const text = params.toString()
	return text === '' ? '' : `?${text}`
}

/** The OpenRegister client. */
export class OpenRegisterClient {
	private readonly root: string
	private readonly credentials: Credentials | undefined
	private readonly onDeprecation: (notice: DeprecationNotice) => void
	private readonly fetcher: typeof fetch
	private checked: Promise<void> | null = null

	readonly objects = {
		list: <T = Record<string, unknown>>(register: string, schema: string, query?: Query) =>
			this.call<ObjectPage<T>>('GET', base(register, schema) + queryString(query)),
		get: <T = Record<string, unknown>>(register: string, schema: string, id: string) =>
			this.call<T>('GET', `${base(register, schema)}/${encode(id)}`),
		create: <T = Record<string, unknown>>(register: string, schema: string, data: Partial<T>) =>
			this.call<T>('POST', base(register, schema), data),
		update: <T = Record<string, unknown>>(register: string, schema: string, id: string, data: T) =>
			this.call<T>('PUT', `${base(register, schema)}/${encode(id)}`, data),
		patch: <T = Record<string, unknown>>(register: string, schema: string, id: string, data: Partial<T>) =>
			this.call<T>('PATCH', `${base(register, schema)}/${encode(id)}`, data),
		delete: (register: string, schema: string, id: string) =>
			this.call<unknown>('DELETE', `${base(register, schema)}/${encode(id)}`),
		search: <T = Record<string, unknown>>(query?: Query) =>
			this.call<ObjectPage<T>>('GET', '/api/objects' + queryString(query)),
	}
	readonly files = {
		list: (register: string, schema: string, id: string) =>
			this.call<unknown[]>('GET', `${base(register, schema)}/${encode(id)}/files`),
		upload: (register: string, schema: string, id: string, file: Blob, name: string) => {
			const form = new FormData()
			form.append('file', file, name)
			return this.call<unknown>('POST', `${base(register, schema)}/${encode(id)}/files`, form)
		},
		download: (fileId: string | number) =>
			this.call<Blob>('GET', `/api/files/${encode(String(fileId))}/download`, undefined, true),
	}
	// Read only: the audit log is never written through this library.
	readonly audit = Object.freeze({
		forObject: (register: string, schema: string, id: string) =>
			this.call<unknown[]>('GET', `${base(register, schema)}/${encode(id)}/audit-trails`),
	})

	constructor(options: ClientOptions) {
		this.root = options.baseUrl.replace(/\/+$/, '') + '/index.php/apps/openregister'
		this.credentials = options.credentials
		this.onDeprecation = options.onDeprecation ?? ((notice) => {
			console.warn(
				`OpenRegister API contract ${notice.version} is deprecated`
					+ (notice.sunset !== null ? `, sunset ${notice.sunset}` : '')
					+ (notice.successorVersion !== null ? `; move to contract ${notice.successorVersion}` : ''),
			)
		})
		this.fetcher = options.fetch ?? fetch
	}

	/** The versions the instance serves (`GET /api/versions`). */
	versions(): Promise<unknown> {
		return this.request('GET', '/api/versions')
	}

	/** The instance's capabilities (`GET /api/capabilities`). */
	capabilities(): Promise<unknown> {
		return this.call('GET', '/api/capabilities')
	}

	/** The URL of the GraphQL endpoint; this library ships no GraphQL client. */
	graphqlUrl(): string {
		return `${this.root}/api/graphql`
	}

	private async call<T>(method: string, path: string, body?: unknown, binary = false): Promise<T> {
		if (this.checked === null) {
			this.checked = this.checkContract()
			this.checked.catch(() => { this.checked = null })
		}
		await this.checked
		return this.request<T>(method, path, body, binary)
	}

	/** Reads `GET /api/versions` once and refuses a contract the instance does not serve. */
	private async checkContract(): Promise<void> {
		const answer = await this.request<unknown>('GET', '/api/versions')
		const list = Array.isArray(answer)
			? answer
			: (answer as { versions?: unknown })?.versions
		if (Array.isArray(list) === false) {
			return
		}
		const served: string[] = []
		let ours = false
		for (const entry of list as Array<{ version?: unknown, status?: unknown }>) {
			const version = String(entry?.version ?? '')
			served.push(version)
			if (version === CONTRACT_VERSION && (entry.status === 'supported' || entry.status === 'deprecated')) {
				ours = true
			}
		}
		if (ours === false) {
			throw new UnsupportedContractVersion(served)
		}
	}

	private headers(): Record<string, string> {
		const headers: Record<string, string> = {
			'API-Version': CONTRACT_VERSION,
			Accept: 'application/json',
			'OCS-APIRequest': 'true',
			'User-Agent': `openregister-client-ts/${LIBRARY_VERSION}`,
		}
		if (this.credentials !== undefined) {
			headers.Authorization = 'token' in this.credentials
				? `Bearer ${this.credentials.token}`
				: 'Basic ' + btoa(`${this.credentials.user}:${this.credentials.password}`)
		}
		return headers
	}

	private async request<T>(method: string, path: string, body?: unknown, binary = false): Promise<T> {
		const headers = this.headers()
		let payload: BodyInit | undefined
		if (body instanceof FormData) {
			payload = body
		} else if (body !== undefined) {
			headers['Content-Type'] = 'application/json'
			payload = JSON.stringify(body)
		}

		const response = await this.fetcher(this.root + path, { method, headers, body: payload })
		this.noticeDeprecation(response)

		if (binary === true && response.ok === true) {
			return await response.blob() as T
		}
		const text = await response.text()
		let parsed: unknown = text
		if (text !== '') {
			try {
				parsed = JSON.parse(text)
			} catch {
				parsed = text
			}
		}

		if (response.status === 410) {
			const successor = (parsed as { successorVersion?: unknown })?.successorVersion
			throw new ContractWithdrawn(successor === undefined || successor === null ? null : String(successor), parsed)
		}
		if (response.ok === false) {
			throw new OpenRegisterError(`OpenRegister answered ${response.status} on ${method} ${path}`, response.status, parsed)
		}
		return parsed as T
	}

	private noticeDeprecation(response: Response): void {
		if (deprecationGiven === true || response.headers.get('Deprecation') === null) {
			return
		}
		deprecationGiven = true
		this.onDeprecation({
			version: CONTRACT_VERSION,
			sunset: response.headers.get('Sunset'),
			successorVersion: successorFromLink(response.headers.get('Link')),
		})
	}
}
