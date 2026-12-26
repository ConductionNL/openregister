// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

/**
 * The contract suite (design D-5): runs every call of the D-2 surface against a
 * live instance, so a change to OpenRegister that breaks this published client
 * fails before it merges. It creates its own register and schema, works on one
 * object, and removes all three again.
 */
import { CONTRACT_VERSION, OpenRegisterClient, OpenRegisterError } from './index.ts'
import type { ClientOptions } from './index.ts'

/** The outcome of one check of the suite. */
export interface ContractCheck {
	name: string
	ok: boolean
	detail: string
}

/** Options for a contract run: an administrator's app password, because the suite creates a register. */
export interface ContractOptions {
	baseUrl: string
	user: string
	password: string
	fetch?: typeof fetch
}

type Json = Record<string, unknown>

/** The id of an object as the routes answer it: `id`, `@self.id` or `uuid`. */
export function objectId(object: unknown): string | null {
	const value = object as Json | null
	const self = value?.['@self'] as Json | undefined
	const id = value?.id ?? self?.id ?? value?.uuid
	return id === undefined || id === null ? null : String(id)
}

/** Runs the suite and returns one entry per check; it never throws for a failing check. */
export async function runContractSuite(options: ContractOptions): Promise<ContractCheck[]> {
	const fetcher = options.fetch ?? fetch
	const root = options.baseUrl.replace(/\/+$/, '') + '/index.php/apps/openregister'
	const auth = 'Basic ' + btoa(`${options.user}:${options.password}`)
	const clientOptions: ClientOptions = {
		baseUrl: options.baseUrl,
		credentials: { user: options.user, password: options.password },
		fetch: fetcher,
		onDeprecation: () => {},
	}
	const client = new OpenRegisterClient(clientOptions)
	const checks: ContractCheck[] = []
	const stamp = Date.now().toString(36)

	// Fixture calls sit outside the client surface: the library never manages registers.
	const admin = async (method: string, path: string, body?: unknown): Promise<Json> => {
		const response = await fetcher(root + path, {
			method,
			headers: {
				Authorization: auth,
				Accept: 'application/json',
				'Content-Type': 'application/json',
				'OCS-APIRequest': 'true',
				'API-Version': CONTRACT_VERSION,
			},
			body: body === undefined ? undefined : JSON.stringify(body),
		})
		const text = await response.text()
		if (response.ok === false) {
			throw new Error(`${method} ${path} answered ${response.status}`)
		}
		return text === '' ? {} : JSON.parse(text) as Json
	}

	const check = async (name: string, run: () => Promise<string>): Promise<boolean> => {
		try {
			checks.push({ name, ok: true, detail: await run() })
			return true
		} catch (error) {
			checks.push({ name, ok: false, detail: error instanceof Error ? error.message : String(error) })
			return false
		}
	}

	await check('versions', async () => {
		const answer = await client.versions() as unknown
		const list = Array.isArray(answer) ? answer : (answer as Json)?.versions
		if (Array.isArray(list) === false || list.some((entry) => String((entry as Json)?.version) === CONTRACT_VERSION) === false) {
			throw new Error(`the instance does not list contract ${CONTRACT_VERSION}`)
		}
		return `lists contract ${CONTRACT_VERSION}`
	})
	await check('capabilities', async () => {
		await client.capabilities()
		return 'answers'
	})

	let register = ''
	let schema = ''
	const ready = await check('fixture', async () => {
		const reg = await admin('POST', '/api/registers', { slug: `contract-${stamp}`, title: `Contract suite ${stamp}` })
		const sch = await admin('POST', '/api/schemas', {
			slug: `contract-item-${stamp}`,
			title: `Contract suite item ${stamp}`,
			properties: { title: { type: 'string' } },
		})
		register = String(reg.id)
		schema = String(sch.id)
		await admin('PUT', `/api/registers/${register}`, { schemas: [sch.id] })
		return `register ${register}, schema ${schema}`
	})

	if (ready === true) {
		let id = ''
		const created = await check('objects.create', async () => {
			const found = objectId(await client.objects.create(register, schema, { title: `first ${stamp}` }))
			if (found === null) {
				throw new Error('the answer carries no id')
			}
			id = found
			return `created ${id}`
		})
		if (created === true) {
			await check('objects.get', async () => {
				const object = await client.objects.get<Json>(register, schema, id)
				if (objectId(object) !== id || object.title !== `first ${stamp}`) {
					throw new Error('the object read back differs from the one created')
				}
				return 'reads the object back'
			})
			await check('objects.list', async () => {
				const page = await client.objects.list(register, schema)
				if (Array.isArray(page?.results) === false || page.results.some((object) => objectId(object) === id) === false) {
					throw new Error('the list does not hold the object')
				}
				return `${page.results.length} object(s)`
			})
			await check('objects.patch', async () => {
				const object = await client.objects.patch<Json>(register, schema, id, { title: `second ${stamp}` })
				if (object.title !== `second ${stamp}`) {
					throw new Error('the patch did not change the title')
				}
				return 'changes the title'
			})
			await check('objects.search', async () => {
				const page = await client.objects.search({ _search: stamp })
				if (Array.isArray(page?.results) === false) {
					throw new Error('the answer is not a page of results')
				}
				return `${page.results.length} result(s)`
			})
			await check('audit.forObject', async () => {
				const trail = await client.audit.forObject(register, schema, id) as unknown
				const entries = Array.isArray(trail) ? trail : (trail as Json)?.results
				if (Array.isArray(entries) === false) {
					throw new Error('the answer is not a list of audit entries')
				}
				return `${entries.length} entr${entries.length === 1 ? 'y' : 'ies'}`
			})
			await check('files.list', async () => {
				const files = await client.files.list(register, schema, id) as unknown
				const entries = Array.isArray(files) ? files : (files as Json)?.results
				if (Array.isArray(entries) === false) {
					throw new Error('the answer is not a list of files')
				}
				return `${entries.length} file(s)`
			})
			await check('objects.delete', async () => {
				await client.objects.delete(register, schema, id)
				try {
					await client.objects.get(register, schema, id)
				} catch (error) {
					if (error instanceof OpenRegisterError && error.status === 404) {
						return 'the object is gone'
					}
					throw error
				}
				throw new Error('the object can still be read after the delete')
			})
		}
	}

	// Clean up whatever the fixture made; a failure here is not a contract failure.
	if (register !== '') {
		await admin('DELETE', `/api/registers/${register}`).catch(() => undefined)
	}
	if (schema !== '') {
		await admin('DELETE', `/api/schemas/${schema}`).catch(() => undefined)
	}
	return checks
}
