/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Nextcloud groups an access editor offers, read through the OCS API.
 */

/**
 * The ids of the Nextcloud groups, read through the OCS API.
 *
 * @return {Promise<Array<string>|null>} The ids, or null when the answer has none
 */
export async function fetchGroupIds() {
	const response = await fetch('/ocs/v1.php/cloud/groups?format=json', {
		headers: { 'OCS-APIRequest': 'true' },
	})
	if (!response.ok) {
		return null
	}
	const data = await response.json()
	return data.ocs?.data?.groups || null
}

/**
 * The group picker's options: each group id as its own display name.
 *
 * @param {Array<string>} ids The group ids
 * @return {Array<object>} The options
 */
export function groupOptions(ids) {
	return ids.map((groupId) => ({
		id: groupId,
		displayname: groupId,
	}))
}
