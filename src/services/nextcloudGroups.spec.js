/**
 * The Nextcloud groups an access editor offers.
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-field-access-editor/tasks.md#task-2.1
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { fetchGroupIds, groupOptions } from './nextcloudGroups.js'

describe('nextcloudGroups', () => {
	afterEach(() => {
		delete global.fetch
	})

	it('reads the group ids from the OCS answer', async () => {
		global.fetch = jest.fn().mockResolvedValue({
			ok: true,
			json: async () => ({ ocs: { data: { groups: ['admin', 'hr'] } } }),
		})
		await expect(fetchGroupIds()).resolves.toEqual(['admin', 'hr'])
		expect(global.fetch).toHaveBeenCalledWith(
			'/ocs/v1.php/cloud/groups?format=json',
			{ headers: { 'OCS-APIRequest': 'true' } },
		)
	})

	it('answers null when the request fails or names no groups', async () => {
		global.fetch = jest.fn().mockResolvedValue({ ok: false })
		await expect(fetchGroupIds()).resolves.toBeNull()
		global.fetch = jest
			.fn()
			.mockResolvedValue({ ok: true, json: async () => ({ ocs: {} }) })
		await expect(fetchGroupIds()).resolves.toBeNull()
	})

	it('offers each id as its own display name', () => {
		expect(groupOptions(['hr'])).toEqual([{ id: 'hr', displayname: 'hr' }])
	})
})
