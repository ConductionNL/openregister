/*!
 * SPDX-FileCopyrightText: 2026 Open Register Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * EXCESS ANONYMOUS JOURNEY RUNS ARE REFUSED — over the HTTP API.
 *
 * @e2e form-and-journey-registry::excess-anonymous-submissions-are-refused
 *
 * openspec/changes/or-form-and-journey-registry task 3.3. `JourneyRunController::start()`
 * carries `#[AnonRateLimit(limit: 10, period: 60)]`. A unit test cannot drive the
 * framework's rate-limit middleware, so this file asks for an anonymous run
 * eleven times from one source and reads two discriminators, because an absent
 * success is not by itself evidence that throttling fired:
 *
 *   1. status: the same request that answered the controller's 404 ten times
 *      answers 429 the eleventh time;
 *   2. origin: the 429 is not the controller's answer. The ten 404s carry the
 *      controller's JSON body; the 429 is the framework's, without it, so the
 *      request never reached the controller.
 *
 * The throttler's attempt count (each unknown journey registers one) is pinned
 * in `JourneyRunControllerTest`.
 *
 * NOT IN tests/e2e/ci ON PURPOSE. It spends the anonymous rate-limit window of
 * the route and leaves brute-force attempts for `openregister_journey_run`
 * against the runner's IP, so any journey spec after it from the same source
 * would read as throttled. Run it on its own, against a disposable instance;
 * `occ security:bruteforce:reset <ip>` and a minute's wait clear it.
 */

import { expect, request as pwRequest, test } from '@playwright/test'
import { resolveBaseUrl } from './base-url.ts'

const BASE = resolveBaseUrl()
const RUNS = '/index.php/apps/openregister/api/journeys'

/** The anonymous limit declared on `JourneyRunController::start()`. */
const LIMIT = 10

/** A short unique suffix so the journey ids are never real ones. */
const RUN = Math.random().toString(36).slice(2, 10)

test('an anonymous source asking for more runs than the limit is refused', async () => {
	// No credentials at all: this is the anonymous path.
	const anonymous = await pwRequest.newContext({
		baseURL: BASE,
		extraHTTPHeaders: { 'Content-Type': 'application/json' },
	})

	try {
		const answers: Array<{ status: number; body: string }> = []
		for (let i = 0; i <= LIMIT; i++) {
			const response = await anonymous.post(
				`${RUNS}/no-such-journey-${RUN}-${i}/runs`,
				{ data: {} },
			)
			answers.push({ status: response.status(), body: await response.text() })
		}

		const withinLimit = answers.slice(0, LIMIT)
		const overLimit = answers[LIMIT]

		// Within the limit the controller answers: an unknown journey is a 404 with its JSON body.
		for (const [index, answer] of withinLimit.entries()) {
			expect(
				answer.status,
				`request ${index + 1} was not answered by the controller: ${answer.body}`,
			).toBe(404)
			expect(
				() => JSON.parse(answer.body),
				`request ${index + 1} has no JSON body`,
			).not.toThrow()
		}

		// Discriminator 1: the same request over the limit is refused.
		expect(
			overLimit.status,
			`request ${LIMIT + 1} was not refused: ${overLimit.body}`,
		).toBe(429)

		// Discriminator 2: the refusal is not the controller's answer.
		expect(
			overLimit.body,
			"the 429 carries the controller's body, so the controller ran",
		).not.toBe(withinLimit[0].body)
		let parsed: unknown = null
		try {
			parsed = JSON.parse(overLimit.body)
		} catch {
			parsed = null
		}
		expect(
			(parsed as Record<string, unknown> | null)?.error,
			'the 429 names a controller error',
		).toBeUndefined()
	} finally {
		await anonymous.dispose()
	}
})
