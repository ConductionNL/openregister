/**
 * The tenant lifecycle actions the organisations page offers an administrator
 * in the usage panel (board OrOrganisations: Heractiveren, Opheffen), and the
 * request that runs one.
 *
 * Which actions a status offers follows the server's state machine
 * (TenantLifecycleService::STATE_TRANSITIONS); the server checks again.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { generateUrl } from '@nextcloud/router'
import { withRequestToken } from './requestToken.js'

/**
 * The actions per lifecycle status, in button order. An unset status is active.
 */
const ACTIONS_BY_STATUS = {
	active: ['suspend', 'deprovision'],
	suspended: ['activate', 'deprovision'],
	retained: ['deprovision'],
}

/**
 * The lifecycle actions an organisation's status offers.
 *
 * @param {object|null} organisation The organisation row
 * @return {string[]} Some of 'suspend', 'activate', 'deprovision'
 */
export function lifecycleActionsFor(organisation) {
	if (!organisation || organisation.isDefault) {
		return []
	}
	return ACTIONS_BY_STATUS[organisation.status || 'active'] ?? []
}

/**
 * Run one lifecycle action: PUT /api/organisations/{uuid}/{action}.
 *
 * @param {string} uuid The organisation uuid
 * @param {string} action 'suspend', 'activate' or 'deprovision'
 * @return {Promise<object>} The server's answer
 * @throws {Error} The server's error message, else the HTTP status
 */
export async function runLifecycleAction(uuid, action) {
	if (!['suspend', 'activate', 'deprovision'].includes(action)) {
		throw new Error(`Unknown lifecycle action: ${action}`)
	}
	const url = generateUrl('/apps/openregister/api/organisations/{uuid}/{action}', { uuid, action })
	const response = await fetch(url, withRequestToken({ method: 'PUT', headers: { 'Content-Type': 'application/json' } }))
	let data = {}
	try {
		data = await response.json()
	} catch {
		data = {}
	}
	if (!response.ok) {
		throw new Error(data?.error || data?.message || `HTTP ${response.status}`)
	}
	return data
}
