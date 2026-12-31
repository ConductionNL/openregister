/**
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import {
	fetchMeasuredUsage,
	formatUsageAmount,
	needsMeasuredUsage,
	quotaPercent,
	usageLines,
	usageShare,
} from './organisationUsage.js'

const GB = 1024 * 1024 * 1024

describe('organisationUsage', () => {
	const oostwold = {
		uuid: 'u-1',
		quota: { storage: 10 * GB, objects: 20000, users: 50, requests: 1000 },
		usage: { storage: 9.1 * GB, objects: 18440, users: 41, requests: 999 },
	}

	it('claims a share only for a limit with a measured usage', () => {
		expect(usageShare(oostwold, 'objects')).toBeCloseTo(0.922)
		expect(
			usageShare({ quota: { objects: 0 }, usage: { objects: 5 } }, 'objects'),
		).toBeNull()
		expect(
			usageShare(
				{ quota: { objects: 10 }, usage: { objects: null } },
				'objects',
			),
		).toBeNull()
	})

	it('reports the highest share, leaving out the hourly request count', () => {
		expect(quotaPercent(oostwold)).toBe(92)
		expect(quotaPercent({ quota: { users: 10 }, usage: { users: 3 } })).toBe(30)
		expect(quotaPercent({ quota: {}, usage: { users: 3 } })).toBeNull()
		expect(
			quotaPercent({ quota: { requests: 10 }, usage: { requests: 10 } }),
		).toBeNull()
	})

	it('Oostwold near its record limit: 92% and the panel lines read used of limit', () => {
		const lines = usageLines(oostwold)

		expect(quotaPercent(oostwold)).toBe(92)
		expect(lines.map((line) => line.kind)).toEqual(['objects', 'storage', 'users'])
		expect(lines[0]).toMatchObject({ used: 18440, limit: 20000 })
		expect(lines[1]).toMatchObject({ used: 9.1 * GB, limit: 10 * GB })
		expect(formatUsageAmount('objects', lines[0].used)).toMatch(/18.440/)
		expect(formatUsageAmount('storage', lines[1].used)).toContain('9.1')
		expect(formatUsageAmount('storage', lines[1].limit)).toContain('10')
	})

	it('measures only an organisation with a record or storage quota', () => {
		expect(needsMeasuredUsage(oostwold)).toBe(true)
		expect(needsMeasuredUsage({ quota: { users: 5 } })).toBe(false)
		expect(needsMeasuredUsage({})).toBe(false)
	})

	it('lists the limited quotas in panel order with the measured use', () => {
		const lines = usageLines({
			quota: { users: 50, objects: 100, storage: 0 },
			usage: { users: 4, objects: null },
		})
		expect(lines.map((line) => line.kind)).toEqual(['objects', 'users'])
		expect(lines[0]).toMatchObject({ used: null, limit: 100, share: null })
		expect(lines[1]).toMatchObject({ used: 4, limit: 50 })
	})

	it('reads the usage block of the single read and survives a failure', async () => {
		const ok = jest.fn().mockResolvedValue({
			ok: true,
			json: async () => ({ organisation: { usage: { objects: 7 } } }),
		})
		await expect(fetchMeasuredUsage('a b', ok)).resolves.toEqual({ objects: 7 })
		expect(ok.mock.calls[0][0]).toContain('/api/organisations/a%20b')
		await expect(
			fetchMeasuredUsage('x', jest.fn().mockResolvedValue({ ok: false })),
		).resolves.toBeNull()
		await expect(
			fetchMeasuredUsage('x', jest.fn().mockRejectedValue(new Error('down'))),
		).resolves.toBeNull()
	})
})

describe('formatUsageAmount', () => {
	it('shows storage in binary units and counts as whole numbers', () => {
		expect(formatUsageAmount('storage', 9.1 * GB)).toBe('9.1 GB')
		expect(formatUsageAmount('storage', 10 * GB)).toBe('10 GB')
		expect(formatUsageAmount('storage', 512)).toBe('512 B')
		expect(formatUsageAmount('objects', 18440)).toBe('18,440')
	})

	it('keeps one decimal below 10 of a unit above bytes, none for bytes', () => {
		expect(formatUsageAmount('storage', 1536)).toBe('1.5 KB')
		expect(formatUsageAmount('storage', 1023)).toBe('1,023 B')
		expect(formatUsageAmount('storage', 12 * 1024 * 1024)).toBe('12 MB')
	})

	it('stops at TB however large the amount', () => {
		expect(formatUsageAmount('storage', 2048 * 1024 * GB)).toBe('2,048 TB')
	})
})
