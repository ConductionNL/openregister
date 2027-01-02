/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * INTEGRATION-OPENPROJECT: NO SOURCE, NO PROVIDER.
 *
 * The OpenProject provider routes every call through an OpenConnector source
 * named `openproject`. On an instance without that source (the stock test
 * instance has no OpenConnector at all) the provider stays registered, so an
 * administrator can see it exists, but it MUST NOT be among the enabled
 * providers: the list a sidebar or a widget host reads to decide which tabs
 * to draw. `GET /api/integrations?enabled=true` is that list over HTTP
 * (IntegrationRegistry::getEnabled()'s answer as the frontend receives it).
 *
 * The test reads the unfiltered list first, so a provider that disappeared
 * from the registry altogether reddens it instead of passing as "hidden".
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from '../base-url.ts'

const BASE = resolveBaseUrl()
const ADMIN = process.env.ADMIN_USER || process.env.OR_USER || 'admin'
const ADMIN_PASS = process.env.ADMIN_PASSWORD || process.env.OR_PASS || 'admin'
const INTEGRATIONS = '/index.php/apps/openregister/api/integrations'

let admin: APIRequestContext

/**
 * Whether OpenConnector carries an `openproject` source on this instance.
 *
 * @return {Promise<boolean>} True when such a source exists.
 */
async function openProjectSourceExists(): Promise<boolean> {
	const res = await admin.get(
		'/index.php/apps/openconnector/api/sources?_search=openproject',
	)
	if (res.ok() === false) {
		return false
	}
	const body = await res.json().catch(() => ({}))
	return (body.results ?? []).some(
		(source: Record<string, unknown>) =>
			source.slug === 'openproject' || source.reference === 'openproject',
	)
}

test.describe('integration-openproject: a provider without its source is not enabled', () => {
	test.beforeAll(async () => {
		admin = await pwRequest.newContext({
			baseURL: BASE,
			extraHTTPHeaders: {
				Authorization: `Basic ${Buffer.from(`${ADMIN}:${ADMIN_PASS}`).toString('base64')}`,
				'OCS-APIRequest': 'true',
				Accept: 'application/json',
			},
		})
	})

	test.afterAll(async () => {
		await admin?.dispose()
	})

	/**
	 * @e2e integration-openproject::provider-hidden-when-source-missing
	 */
	test('openproject is registered but absent from the enabled providers', async () => {
		test.skip(
			await openProjectSourceExists(),
			'this instance carries an openproject source, so the GIVEN does not hold',
		)

		const all = await admin.get(INTEGRATIONS)
		expect(all.status(), await all.text()).toBe(200)
		const registered = (await all.json()).integrations as Array<
			Record<string, unknown>
		>
		const row = registered.find((provider) => provider.id === 'openproject')
		expect(row, 'the openproject provider is registered').toBeDefined()
		expect(row?.enabled).toBe(false)

		const enabled = await admin.get(`${INTEGRATIONS}?enabled=true`)
		expect(enabled.status(), await enabled.text()).toBe(200)
		const ids = (
			(await enabled.json()).integrations as Array<Record<string, unknown>>
		).map((provider) => provider.id)
		expect(
			ids.length,
			'some provider is enabled, so the filter really ran',
		).toBeGreaterThan(0)
		expect(ids).not.toContain('openproject')
	})
})
