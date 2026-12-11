/**
 * changesRead: an entity's first changes page read ahead once and taken once.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-reads-its-changes-beside-the-register
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { readChanges, readChangesAhead, takeChangesAhead } from './changesRead.js'

jest.mock('@nextcloud/router', () => ({
	generateUrl: (url, params = {}) => Object.entries(params).reduce((acc, [key, value]) => acc.replace(`{${key}}`, value), url),
}))
jest.mock('@nextcloud/axios', () => ({ __esModule: true, default: { get: jest.fn() } }))

const axios = jest.requireMock('@nextcloud/axios').default

beforeEach(() => {
	jest.clearAllMocks()
	jest.useRealTimers()
	// Nothing left over from the test before.
	takeChangesAhead('registers', 2)
	takeChangesAhead('registers', 3)
})

describe('changesRead', () => {
	it('reads one page of an entity\'s changes', async () => {
		axios.get.mockResolvedValue({ data: { results: [] } })
		await readChanges('schemas', 12, 3)
		expect(axios.get).toHaveBeenCalledWith('/apps/openregister/api/v1/schemas/12/changes', { params: { _page: 3, _limit: 20 } })
	})

	it('hands the read started ahead to the first taker only', async () => {
		const answer = { data: { results: [{ uuid: 'r1' }] } }
		axios.get.mockResolvedValue(answer)
		readChangesAhead('registers', '2')
		expect(axios.get).toHaveBeenCalledWith('/apps/openregister/api/v1/registers/2/changes', { params: { _page: 1, _limit: 20 } })

		// The list gets the id as a number from the register; the route gave a string.
		await expect(takeChangesAhead('registers', 2)).resolves.toBe(answer)
		expect(takeChangesAhead('registers', 2)).toBe(null)
		expect(axios.get).toHaveBeenCalledTimes(1)
	})

	it('keeps one read per entity while it is fresh', () => {
		axios.get.mockResolvedValue({ data: {} })
		readChangesAhead('registers', 2)
		readChangesAhead('registers', 2)
		readChangesAhead('registers', 3)
		expect(axios.get).toHaveBeenCalledTimes(2)
	})

	it('gives nothing for an entity no read was started for', () => {
		expect(takeChangesAhead('schemas', 99)).toBe(null)
	})

	it('drops a read nobody took within ten seconds', () => {
		jest.useFakeTimers()
		jest.setSystemTime(new Date('2026-12-11T05:00:00Z'))
		axios.get.mockResolvedValue({ data: {} })
		readChangesAhead('registers', 2)
		jest.setSystemTime(new Date('2026-12-11T05:00:11Z'))
		expect(takeChangesAhead('registers', 2)).toBe(null)

		// A stale read is replaced by a new one.
		readChangesAhead('registers', 3)
		jest.setSystemTime(new Date('2026-12-11T05:00:30Z'))
		readChangesAhead('registers', 3)
		expect(axios.get).toHaveBeenCalledTimes(3)
	})

	it('raises no unhandled rejection for a failed read nobody takes, and hands the failure to a taker', async () => {
		axios.get.mockRejectedValue(new Error('403'))
		readChangesAhead('registers', 2)
		await expect(takeChangesAhead('registers', 2)).rejects.toThrow('403')
	})
})
