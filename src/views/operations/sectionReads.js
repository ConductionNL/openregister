/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The reads of the console's own sections (seed report, dependencies).
 *
 * The sections mount only once the console has answered, so on their own
 * their reads would start a wave after the console's. The console starts
 * them beside its own reads instead; each section then takes the answer
 * that is already on its way, once. A later read (a reset, a reload) goes
 * to the server again.
 */
export const SEED_REPORT_URL = '/apps/openregister/api/v1/settings/seed'
export const DEPENDENCIES_URL = '/apps/openregister/api/v1/operations/dependencies'

/** An early read older than this is not taken; the section reads again. */
const MAX_AGE_MS = 10000

const early = new Map()

/**
 * Start the sections' reads now, beside the console's own.
 *
 * @return {void}
 * @spec openspec/changes/operations-section-reads-in-the-first-wave/tasks.md
 */
export function startSectionReads() {
	for (const url of [SEED_REPORT_URL, DEPENDENCIES_URL]) {
		const promise = axios.get(generateUrl(url))
		// A section that never mounts must not leave an unhandled rejection.
		promise.catch(() => {})
		early.set(url, { promise, at: Date.now() })
	}
}

/**
 * Read one section's endpoint: the early read when one is on its way and
 * fresh, else a new read.
 *
 * @param {string} url The section's endpoint (SEED_REPORT_URL or DEPENDENCIES_URL)
 * @return {Promise<object>} The axios response
 * @spec openspec/changes/operations-section-reads-in-the-first-wave/tasks.md
 */
export function readSection(url) {
	const entry = early.get(url)
	early.delete(url)
	if (entry && Date.now() - entry.at <= MAX_AGE_MS) {
		return entry.promise
	}

	return axios.get(generateUrl(url))
}

/**
 * Forget the early reads (tests).
 *
 * @return {void}
 * @spec exclude Test seam.
 */
export function forgetSectionReads() {
	early.clear()
}
