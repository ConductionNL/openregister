/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The select options of the join-organisation modal.
 *
 * @spec exclude Unit test of client-side select-option shaping.
 */

import {
	fetchUserOptions,
	organisationMatches,
	organisationOption,
} from './joinOptions.js'

describe('organisationOption', () => {
	it('uses the uuid as id, and the name as label', () => {
		expect(
			organisationOption({
				uuid: 'u-1',
				id: 4,
				name: 'Gemeente',
				description: 'The town',
				users: ['a'],
				isDefault: true,
			}),
		).toEqual({
			id: 'u-1',
			uuid: 'u-1',
			name: 'Gemeente',
			label: 'Gemeente',
			description: 'The town',
			users: ['a'],
			isDefault: true,
		})
	})

	it('falls back to the id for a missing uuid and to no users', () => {
		const option = organisationOption({ id: 4, name: 'X' })

		expect(option.id).toBe(4)
		expect(option.uuid).toBe(4)
		expect(option.users).toEqual([])
	})
})

describe('organisationMatches', () => {
	const option = { name: 'Gemeente Utrecht', description: 'Provincie' }

	it('matches on name or description, ignoring case', () => {
		expect(organisationMatches(option, 'UTRE')).toBe(true)
		expect(organisationMatches(option, 'provin')).toBe(true)
	})

	it('does not match another text, and a missing description does not throw', () => {
		expect(organisationMatches(option, 'rotterdam')).toBe(false)
		expect(organisationMatches({ name: 'A' }, 'b')).toBeFalsy()
	})
})

describe('fetchUserOptions', () => {
	afterEach(() => {
		delete global.fetch
	})

	it('asks the OCS users API as JSON and shapes each user as a select option', async () => {
		global.fetch = jest.fn().mockResolvedValue({
			ok: true,
			json: async () => ({ ocs: { data: { users: ['anna', 'bram'] } } }),
		})

		const options = await fetchUserOptions('/ocs/users', 'failed')

		expect(global.fetch).toHaveBeenCalledWith('/ocs/users', {
			headers: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
		})
		expect(options).toEqual([
			{ id: 'anna', displayName: 'anna', label: 'anna' },
			{ id: 'bram', displayName: 'bram', label: 'bram' },
		])
	})

	it('offers no users when the answer lists none', async () => {
		global.fetch = jest
			.fn()
			.mockResolvedValue({ ok: true, json: async () => ({}) })

		expect(await fetchUserOptions('/ocs/users', 'failed')).toEqual([])
	})

	it('throws the given message when the request is refused', async () => {
		global.fetch = jest.fn().mockResolvedValue({ ok: false })

		await expect(
			fetchUserOptions('/ocs/users', 'Could not load users'),
		).rejects.toThrow('Could not load users')
	})
})
