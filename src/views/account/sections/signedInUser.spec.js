/**
 * fetchSignedInUser: one read of the signed-in user for the sections that ask together.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import axios from '@nextcloud/axios'
import { fetchSignedInUser } from './signedInUser.js'

jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => `/index.php${path}`,
}))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn() },
}))

beforeEach(() => jest.clearAllMocks())

describe('fetchSignedInUser', () => {
	it('answers callers that ask while a read is on its way with that one read', async () => {
		let answer
		axios.get.mockReturnValue(new Promise((resolve) => { answer = resolve }))

		const reads = [fetchSignedInUser(), fetchSignedInUser(), fetchSignedInUser()]
		answer({ data: { uid: 'anna' } })
		const responses = await Promise.all(reads)

		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get).toHaveBeenCalledWith('/index.php/apps/openregister/api/v1/user/me')
		expect(responses.map((response) => response.data.uid)).toEqual(['anna', 'anna', 'anna'])
	})

	it('reads anew once the earlier read has answered', async () => {
		axios.get.mockResolvedValueOnce({ data: { uid: 'anna' } })
		await fetchSignedInUser()
		axios.get.mockResolvedValueOnce({ data: { uid: 'anna', displayName: 'Anna B.' } })
		const { data } = await fetchSignedInUser()

		expect(axios.get).toHaveBeenCalledTimes(2)
		expect(data.displayName).toBe('Anna B.')
	})

	it('reads anew after a failed read, and hands the failure to every waiting caller', async () => {
		axios.get.mockRejectedValueOnce(new Error('down'))
		const reads = [fetchSignedInUser(), fetchSignedInUser()]
		await expect(reads[0]).rejects.toThrow('down')
		await expect(reads[1]).rejects.toThrow('down')

		axios.get.mockResolvedValueOnce({ data: { uid: 'anna' } })
		await expect(fetchSignedInUser()).resolves.toEqual({ data: { uid: 'anna' } })
		expect(axios.get).toHaveBeenCalledTimes(2)
	})
})
