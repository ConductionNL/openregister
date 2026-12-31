/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A FAKE SCHEMA PROVIDER FOR THE IMPORT WIZARD AND THE UPDATE DIALOG.
 *
 * openspec/changes/schema-import-external-sources task 6.5: the wizard and the
 * update dialog run against a fake provider, never against the live
 * schemas.developer.overheid.nl, GGM or schema.org (no live egress in CI).
 *
 * The fake answers the provider API the frontend calls (design.md section 11)
 * through Playwright's request routing, with the shapes the backend returns:
 * the provider list, browse, preview, import, the upload preview and import,
 * the source-update check and the reimport. Every request it answers is
 * recorded, so a spec can assert the body the wizard sent. Nothing else is
 * intercepted: the schemas list, the registers and the schema itself come
 * from the real instance.
 */

import type { Page, Route } from '@playwright/test'

export const API_PATH = '/index.php/apps/openregister/api'

/** A request the fake answered: method, path below the API and parsed body. */
export interface FakeCall {
	method: string
	path: string
	body: Record<string, unknown> | null
}

/** One answer: HTTP status and JSON body. */
export interface FakeAnswer {
	status: number
	body: unknown
}

/** The provider list, shaped like `GET /api/schema-providers`. */
export const PROVIDERS = {
	results: [
		{
			id: 'fake-don',
			title: 'Fake developer register',
			kind: 'json-schema-tree',
			dialect: 'json-schema',
			preset: false,
			enabled: true,
			slugPrefix: 'fake-',
			license: {
				spdx: 'EUPL-1.2',
				name: 'EUPL 1.2',
				attribution: 'Fake publisher',
			},
			config: { beta: true },
		},
		{
			id: 'fake-off',
			title: 'Fake switched-off source',
			kind: 'openapi-document',
			dialect: 'openapi',
			preset: false,
			enabled: false,
			slugPrefix: '',
		},
	],
}

/** Browse answer for the fake developer register. */
export const BROWSE = {
	items: [
		{
			id: 'api',
			reference: 'api',
			label: 'API',
			path: 'schemas/api.json',
			propertyCount: 3,
		},
		{
			id: 'organisation',
			reference: 'organisation',
			label: 'Organisation',
			path: 'schemas/organisation.json',
			propertyCount: 2,
		},
	],
	hasMore: false,
	page: 1,
	q: 'api',
	path: '',
}

/**
 * The preview of the `api` schema: three properties, one reference to
 * `organisation` suggested `imported`, and one guard-rail warning.
 *
 * @param slug The proposed slug.
 * @return The preview body.
 */
export function apiPreview(slug: string): Record<string, unknown> {
	return {
		slug,
		title: 'API',
		properties: {
			name: { type: 'string', title: 'Name' },
			url: { type: 'string', format: 'uri', title: 'URL' },
			owner: { type: 'string', format: 'uuid', title: 'Owner' },
		},
		required: ['name'],
		warnings: [{ path: 'owner', message: 'nullable dropped' }],
		references: [
			{
				property: 'owner',
				title: 'Organisation',
				resolvedUrl: 'https://fake.invalid/schemas/organisation.json',
				suggested: 'imported',
			},
		],
		license: {
			spdx: 'EUPL-1.2',
			name: 'EUPL 1.2',
			attribution: 'Fake publisher',
		},
		counts: { properties: 3, references: 1, warnings: 1 },
	}
}

/**
 * The preview of a pasted Turtle vocabulary with one class.
 *
 * @param slug The proposed slug.
 * @return The preview body.
 */
export function turtlePreview(slug: string): Record<string, unknown> {
	return {
		slug,
		title: 'Bicycle',
		dialect: 'rdf',
		properties: {
			frameNumber: { type: 'string', title: 'Frame number' },
			wheelCount: { type: 'integer', title: 'Wheel count' },
		},
		required: ['frameNumber'],
		warnings: [],
		references: [],
		counts: { properties: 2, references: 0, warnings: 0 },
	}
}

/** A Turtle document with a syntax error on line 3 (no closing dot). */
export const BROKEN_TURTLE = [
	'@prefix ex: <https://fake.invalid/vocab#> .',
	'@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .',
	'ex:Bicycle a rdfs:Class',
	'ex:frameNumber rdfs:domain ex:Bicycle .',
].join('\n')

/** The same document, valid. */
export const VALID_TURTLE = [
	'@prefix ex: <https://fake.invalid/vocab#> .',
	'@prefix rdfs: <http://www.w3.org/2000/01/rdf-schema#> .',
	'ex:Bicycle a rdfs:Class .',
	'ex:frameNumber rdfs:domain ex:Bicycle .',
].join('\n')

/**
 * Answer the given API paths from a handler and record every call.
 *
 * The handler gets the method and the path below `/api` (query string
 * included) and returns an answer, or null to let the request through to the
 * real instance.
 *
 * @param page The page.
 * @param handler Answers a call, or null to pass it on.
 * @return The calls answered so far (a live array).
 */
export async function serveFake(
	page: Page,
	handler: (call: FakeCall) => FakeAnswer | null,
): Promise<FakeCall[]> {
	const calls: FakeCall[] = []
	await page.route(
		(url) =>
			url.pathname.includes(`${API_PATH}/schema-providers`)
			|| url.pathname.includes(`${API_PATH}/schema-import/upload`)
			|| /\/api\/schemas\/[^/]+\/(source-update|reimport)$/.test(url.pathname),
		async (route: Route) => {
			const request = route.request()
			const url = new URL(request.url())
			const path =
				url.pathname.slice(url.pathname.indexOf(API_PATH) + API_PATH.length)
				+ url.search
			let body: Record<string, unknown> | null = null
			const raw = request.postData()
			if (raw) {
				try {
					body = JSON.parse(raw)
				} catch {
					body = null
				}
			}
			const call = { method: request.method(), path, body }
			const answer = handler(call)
			if (answer === null) {
				await route.continue()
				return
			}
			calls.push(call)
			await route.fulfill({
				status: answer.status,
				contentType: 'application/json',
				body: JSON.stringify(answer.body),
			})
		},
	)
	return calls
}

/**
 * Run axe over one element and list its violations as `rule (nodes)`.
 *
 * @param page The page.
 * @param selector The element to check.
 * @return The violations.
 */
export async function axeViolations(
	page: Page,
	selector: string,
): Promise<string[]> {
	await page.addScriptTag({ path: require.resolve('axe-core') })
	return page.evaluate(async (context) => {
		const result = await (
			window as unknown as {
				axe: {
					run: (context: string) => Promise<{
						violations: Array<{ id: string; nodes: unknown[] }>
					}>
				}
			}
		).axe.run(context)
		return result.violations.map((v) => `${v.id} (${v.nodes.length})`)
	}, selector)
}
