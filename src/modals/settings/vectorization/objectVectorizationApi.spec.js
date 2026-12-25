/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import axios from '@nextcloud/axios'
import {
	countObjects,
	readVectorizeSettings,
	readViews,
	vectorizeObjects,
	writeVectorizeSettings,
} from './objectVectorizationApi.js'

jest.mock('@nextcloud/axios', () => ({
	get: jest.fn(),
	post: jest.fn(),
	patch: jest.fn(),
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => '/index.php' + path,
}))

describe('objectVectorizationApi', () => {
	beforeEach(() => jest.clearAllMocks())

	it('reads the vectorize settings from their own endpoint', async () => {
		axios.get.mockResolvedValue({ data: { enabled: true } })
		await expect(readVectorizeSettings()).resolves.toEqual({ enabled: true })
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/settings/objects/vectorize',
		)
	})

	it('writes the vectorize settings with a PATCH to the same endpoint', async () => {
		axios.patch.mockResolvedValue({})
		await writeVectorizeSettings({ a: 1 })
		expect(axios.patch).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/settings/objects/vectorize',
			{ a: 1 },
		)
	})

	it('lists the views, or none when the answer has no results', async () => {
		axios.get.mockResolvedValueOnce({ data: { results: [{ id: 1 }] } })
		await expect(readViews()).resolves.toEqual([{ id: 1 }])
		axios.get.mockResolvedValueOnce({ data: {} })
		await expect(readViews()).resolves.toEqual([])
	})

	it('answers an empty list and logs when the views cannot be read', async () => {
		const spy = jest.spyOn(console, 'error').mockImplementation(() => {})
		axios.get.mockRejectedValue(new Error('down'))
		await expect(readViews()).resolves.toEqual([])
		expect(spy).toHaveBeenCalledWith('Failed to load views:', expect.any(Error))
		spy.mockRestore()
	})

	it('counts the objects to vectorize from the stats, or zero', async () => {
		axios.get.mockResolvedValueOnce({ data: { stats: { total_objects: 42 } } })
		await expect(countObjects({ views: [1] })).resolves.toBe(42)
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/objects/vectorize/stats',
			{
				params: { views: [1] },
			},
		)
		axios.get.mockResolvedValueOnce({ data: {} })
		await expect(countObjects({})).resolves.toBe(0)
	})

	it('posts a batch to the batch endpoint', () => {
		axios.post.mockResolvedValue({})
		vectorizeObjects({ ids: [1] })
		expect(axios.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/v1/objects/vectorize/batch',
			{
				ids: [1],
			},
		)
	})
})
