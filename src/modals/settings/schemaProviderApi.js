/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const BASE = '/apps/openregister/api/schema-providers'

/**
 * Ask the server to test a stored provider. A failed request is a
 * "not reachable" answer that carries the server's message and error.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 * @param {string} id The provider id
 * @return {Promise<object>} The answer: reachable, message and the server's details
 */
export async function probeProvider(id) {
	try {
		const response = await axios.post(generateUrl(BASE + '/{id}/probe', { id }))
		return { ...response.data }
	} catch (error) {
		const data = error?.response?.data || {}
		return {
			reachable: false,
			message: data.message || '',
			error: data.error || 'provider_unreachable',
		}
	}
}

/**
 * Store a provider: update the stored one, or create a new one.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 * @param {object} body The request body
 * @param {object|null} provider The stored provider, null for a new one
 * @return {Promise<object>} The stored provider as the server returns it
 */
export async function storeProvider(body, provider) {
	const response = provider
		? await axios.put(generateUrl(BASE + '/{id}', { id: provider.id }), body)
		: await axios.post(generateUrl(BASE), body)
	return response.data
}
