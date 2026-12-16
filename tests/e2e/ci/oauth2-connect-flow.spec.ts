import type { Page, Request } from '@playwright/test'

/*
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The connect flow as a person drives it from the connected-accounts panel
 * (openspec/specs/credential-oauth2-connect/spec.md):
 *
 * 1. Connect account for a provider the instance has a client for sends the
 *    browser to the provider's own authorization endpoint, with the scopes, a
 *    state and a PKCE challenge, and no secret or verifier anywhere it can see;
 * 2. a provider with no client configured, and a per-instance server that will
 *    not register one, are each refused with their own status, and the panel
 *    tells the person which of the two it was;
 * 3. the state the browser carries back is honoured once: a tampered copy is
 *    refused, the genuine one comes back to the settings page with a failure
 *    marker when the code does not exchange, mints nothing, and a second
 *    arrival with it is refused.
 *
 * Hermetic. The provider's consent screen is never reached: the browser's
 * request to x.com is answered by the test (route), which is the one thing a
 * test cannot get from a real provider. The client id is set and removed over
 * the provisioning API. The token exchange is real and fails, because the code
 * is not one the provider issued (or its host is unreachable from the server);
 * either way the callback takes its failure path, which is what is asserted.
 * A successful exchange needs a provider that issues real codes and stays with
 * PHPUnit (CredentialOauth2ControllerTest, OAuth2ConnectServiceGoldenTest).
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-state-value-is-signed-single-use-and-short-lived
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
 */
import { expect, test } from '@playwright/test'

const ADMIN = process.env.OR_USER || 'admin'
const PASSWORD = process.env.OR_PASSWORD || 'admin'

// The user settings dialog; App.vue opens it on this hash.
const SETTINGS_PATH = '/apps/openregister/#user-settings'
const START_PATH = '/api/v1/credentials/oauth2/start'
const CALLBACK_PATH = '/apps/openregister/oauth2/callback'
// The broker's metadata objects: one per stored credential, no secret in them.
const BROKER_OBJECTS_PATH =
	'/index.php/apps/openregister/api/objects/credential-broker/brokeredcredential'
// The instance default client id for X, the key OAuth2ClientResolver reads.
const CLIENT_ID_CONFIG =
	'/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/openregister/oauth2_client_id_x'

const RUN = Math.random().toString(36).slice(2, 10)
const CLIENT_ID = `e2e-client-${RUN}`
const X_AUTHORIZE = 'https://x.com/i/oauth2/authorize'
const X_SCOPES = 'tweet.read tweet.write users.read offline.access'

/**
 * Basic-auth header for the seeding calls.
 *
 * @return The Authorization header.
 */
function authHeader(): Record<string, string> {
	const encoded = Buffer.from(`${ADMIN}:${PASSWORD}`).toString('base64')

	return { Authorization: `Basic ${encoded}`, 'OCS-APIRequest': 'true' }
}

/**
 * Decode the payload half of a state value.
 *
 * @param state The state value (`<base64url payload>.<base64url signature>`).
 *
 * @return The payload's claims.
 */
function statePayload(state: string): Record<string, unknown> {
	const encoded = state.split('.')[0]

	return JSON.parse(Buffer.from(encoded, 'base64url').toString('utf8'))
}

/**
 * Open the panel, choose a provider and press Connect account.
 *
 * @param page The page.
 * @param providerTitle The provider's title as the picker shows it.
 * @param serverAddress A server address for a per-instance provider.
 *
 * @return The start request the panel sent.
 */
async function connect(
	page: Page,
	providerTitle: string,
	serverAddress = '',
): Promise<Request> {
	await page.goto(SETTINGS_PATH)
	const select = page.getByTestId('oauth2-provider-select')
	await expect(select).toBeVisible({ timeout: 30_000 })
	await select.locator('input').fill(providerTitle)
	await page
		.locator('.vs__dropdown-option', { hasText: providerTitle })
		.first()
		.click()
	if (serverAddress !== '') {
		await page.getByLabel('Server address').fill(serverAddress)
	}

	const start = page.waitForRequest(
		(req) => req.url().includes(START_PATH) && req.method() === 'POST',
	)
	await page.getByTestId('oauth2-connect-button').click()

	return start
}

/**
 * Count the admin's connections for a provider, as the broker stores them.
 *
 * @param page The page whose request context to use.
 * @param provider The provider identifier.
 *
 * @return The number of stored connections.
 */
async function connectionsFor(page: Page, provider: string): Promise<number> {
	const listed = await page.request.get(
		`${BROKER_OBJECTS_PATH}?provider=${provider}&_limit=100`,
		{
			headers: authHeader(),
		},
	)
	expect(listed.status()).toBe(200)
	const body = await listed.json()

	return (body.results ?? []).filter(
		(row: Record<string, unknown>) => row.provider === provider,
	).length
}

test.describe('connecting an account from the panel', () => {
	// The first-run setup wizard and walkthrough would open over the settings
	// dialog on a fresh instance and swallow the clicks.
	test.beforeEach(async ({ page }) => {
		await page.addInitScript(() => {
			window.localStorage.setItem(
				'cn-walkthrough-seen:openregister',
				'999.0.0',
			)
			window.localStorage.setItem('cn-support-dialog-shown:openregister', '1')
			for (let v = 0; v <= 20; v++) {
				window.localStorage.setItem(
					`cn-setup-wizard-dismissed:openregister:${v}`,
					'1',
				)
			}
		})
	})

	test.beforeAll(async ({ request }) => {
		const set = await request.post(CLIENT_ID_CONFIG, {
			headers: authHeader(),
			form: { value: CLIENT_ID },
		})
		expect(set.status(), await set.text()).toBe(200)
	})

	test.afterAll(async ({ request }) => {
		await request.delete(CLIENT_ID_CONFIG, { headers: authHeader() })
	})

	/**
	 * The provider's consent screen is answered here: the test records where the
	 * browser was sent and holds it on a blank page.
	 *
	 * @param page The page.
	 *
	 * @return Resolves with the authorization URL the browser was sent to (wrapped,
	 *         so awaiting the route registration does not await the navigation).
	 */
	async function holdAtProvider(page: Page): Promise<{ reached: Promise<URL> }> {
		let resolve: (url: URL) => void = () => {}
		const reached = new Promise<URL>((r) => {
			resolve = r
		})
		await page.route('https://x.com/**', async (route) => {
			resolve(new URL(route.request().url()))
			await route.fulfill({
				status: 200,
				contentType: 'text/html',
				body: '<p>consent</p>',
			})
		})

		return { reached }
	}

	/**
	 * @e2e credential-oauth2-connect::a-start-returns-a-provider-url-and-never-a-secret
	 * @e2e credential-oauth2-connect::the-verifier-never-leaves-the-instance
	 */
	test('Connect account sends the browser to the provider with scopes, state and challenge, and nothing secret', async ({
		page,
	}) => {
		const { reached } = await holdAtProvider(page)
		// The panel navigates away as soon as the start answers, so its body is
		// read on the way through rather than from the finished response.
		let status = 0
		let bodyText = ''
		await page.route(`**${START_PATH}`, async (route) => {
			const answer = await route.fetch()
			status = answer.status()
			bodyText = await answer.text()
			await route.fulfill({ response: answer })
		})
		await connect(page, 'X (formerly Twitter)')

		const url = await reached
		expect(status).toBe(200)
		expect(Object.keys(JSON.parse(bodyText)).sort()).toEqual([
			'authorizationUrl',
			'expiresIn',
		])

		expect(`${url.origin}${url.pathname}`).toBe(X_AUTHORIZE)
		expect(url.searchParams.get('response_type')).toBe('code')
		expect(url.searchParams.get('client_id')).toBe(CLIENT_ID)
		expect(url.searchParams.get('scope')).toBe(X_SCOPES)
		expect(url.searchParams.get('redirect_uri')).toMatch(
			/\/apps\/openregister\/oauth2\/callback$/,
		)
		expect(url.searchParams.get('code_challenge_method')).toBe('S256')
		expect(url.searchParams.get('code_challenge')).toMatch(/^[A-Za-z0-9_-]{43}$/)

		const state = url.searchParams.get('state') ?? ''
		expect(state).toMatch(/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/)
		const claims = statePayload(state)
		expect(claims.exp).toEqual(expect.any(Number))

		// No secret and no verifier: not in the URL, not in the state, not in the body.
		for (const name of [
			'client_secret',
			'code_verifier',
			'verifier',
			'access_token',
			'refresh_token',
		]) {
			expect(url.searchParams.has(name)).toBe(false)
			expect(Object.keys(claims)).not.toContain(name)
			expect(bodyText).not.toContain(name)
		}
		const everything = `${url.href} ${JSON.stringify(claims)} ${bodyText}`
		expect(everything).not.toContain('secret')
		expect(everything).not.toMatch(/verifier/i)
	})

	/**
	 * @e2e credential-oauth2-connect::a-provider-with-no-configured-client-answers-409
	 */
	test('a provider with no client on this server is refused with 409 and the panel sends the person to an administrator', async ({
		page,
	}) => {
		const startResponse = page.waitForResponse((res) =>
			res.url().includes(START_PATH),
		)
		await connect(page, 'LinkedIn (member and organisation posting)')

		expect((await startResponse).status()).toBe(409)
		await expect(page.getByTestId('oauth2-connections-error')).toHaveText(
			'This provider is not set up on this server yet. Ask your administrator to configure it.',
		)
		// The person stays on the panel: nothing sent them anywhere.
		expect(new URL(page.url()).hostname).toBe(
			new URL(SETTINGS_PATH, page.url()).hostname,
		)
	})

	/**
	 * @e2e credential-oauth2-connect::a-refusing-instance-server-answers-502
	 */
	test('a per-instance server that cannot register a client is refused with 502 and the panel says to try later', async ({
		page,
	}) => {
		const before = await connectionsFor(page, 'mastodon')
		const startResponse = page.waitForResponse((res) =>
			res.url().includes(START_PATH),
		)
		// The reserved .example domain: the server can never reach it.
		const start = await connect(
			page,
			'Mastodon (per-instance)',
			`https://social-${RUN}.example`,
		)
		expect(start.postDataJSON()).toMatchObject({
			provider: 'mastodon',
			instanceBaseUrl: `https://social-${RUN}.example`,
		})

		expect((await startResponse).status()).toBe(502)
		await expect(page.getByTestId('oauth2-connections-error')).toHaveText(
			"The provider's server did not accept the connection. Try again later.",
		)
		// Nothing half-connected was left: no connection, and no client credential.
		expect(await connectionsFor(page, 'mastodon')).toBe(before)
		expect(await connectionsFor(page, 'generic-oauth2')).toBe(0)
	})

	/**
	 * @e2e credential-oauth2-connect::a-tampered-state-is-refused
	 * @e2e credential-oauth2-connect::a-failed-exchange-leaves-nothing-behind
	 * @e2e credential-oauth2-connect::a-replayed-state-is-refused
	 */
	test('the state comes back once: a tampered copy is refused, the genuine one returns with a failure marker and mints nothing, a replay is refused', async ({
		page,
	}) => {
		test.setTimeout(120_000)
		const before = await connectionsFor(page, 'x')
		const { reached } = await holdAtProvider(page)
		await connect(page, 'X (formerly Twitter)')
		const state = (await reached).searchParams.get('state') ?? ''
		await page.waitForURL(/^https:\/\/x\.com\//)
		const callback = (value: string) =>
			`${CALLBACK_PATH}?code=not-a-code-x-issued&state=${encodeURIComponent(value)}`

		// Tampered: the provider in the signed payload is changed, the signature kept.
		const [payload, signature] = state.split('.')
		const claims = JSON.parse(Buffer.from(payload, 'base64url').toString('utf8'))
		const tamperedPayload = Buffer.from(
			JSON.stringify({ ...claims, exp: Number(claims.exp) + 3600 }),
		).toString('base64url')
		const tampered = await page.goto(callback(`${tamperedPayload}.${signature}`))
		expect(tampered?.status()).toBe(400)
		expect(await connectionsFor(page, 'x')).toBe(before)

		// Genuine: honoured, the exchange fails, the browser is back on the
		// settings page with a failure marker and no words of the provider's.
		const genuine = await page.goto(callback(state))
		expect(genuine?.status()).toBe(200)
		const landed = new URL(page.url())
		expect(landed.pathname).toMatch(/\/apps\/openregister\/?$/)
		expect(landed.searchParams.get('connected')).toBe('failed')
		expect(landed.hash).toBe('#user-settings')
		await expect(page.getByTestId('oauth2-connections-section')).toBeVisible({
			timeout: 30_000,
		})
		const shown = await page.locator('body').innerText()
		for (const providerWord of [
			'invalid_request',
			'invalid_client',
			'invalid_grant',
			'error_description',
			'unauthorized_client',
		]) {
			expect(shown).not.toContain(providerWord)
		}
		expect(await connectionsFor(page, 'x')).toBe(before)

		// Replayed: the same state a second time is refused.
		const replayed = await page.goto(callback(state))
		expect(replayed?.status()).toBe(400)
		expect(await connectionsFor(page, 'x')).toBe(before)
	})
})
