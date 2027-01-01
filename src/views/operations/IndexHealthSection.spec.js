/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import axios from '@nextcloud/axios'
import { shallowMount } from '@vue/test-utils'
import IndexHealthSection from './IndexHealthSection.vue'

jest.mock('@nextcloud/axios', () => ({ get: jest.fn(), post: jest.fn() }))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => text }))
jest.mock('@nextcloud/vue', () => ({
	NcButton: { name: 'NcButton', render: () => null },
	NcTextField: { name: 'NcTextField', render: () => null },
}))
jest.mock('./indexHealth.js', () => ({
	REINDEX_JOB: 'reindex-job',
	indexFindings: (data) => data.findings,
	planLine: (plan) => (plan ? 'would fix ' + plan.count : ''),
	reindexBody: (fields) => ({ body: fields }),
	runProgress: (details, run) => ({
		processed: details?.processed ?? 0,
		total: run?.total ?? 0,
		failed: details?.failed ?? 0,
	}),
}))

function section() {
	return shallowMount(IndexHealthSection).vm
}

describe('IndexHealthSection', () => {
	beforeEach(() => jest.clearAllMocks())

	it('checks consistency, lists the findings and drops earlier plans', async () => {
		axios.get.mockResolvedValue({ data: { findings: [{ slug: 'orphans' }] } })
		const vm = section()
		vm.plans = { orphans: { count: 1 } }
		await vm.check()
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/consistency',
		)
		expect(vm.findings).toEqual([{ slug: 'orphans' }])
		expect(vm.plans).toEqual({})
		expect(vm.checking).toBe(false)
	})

	it('shows the server message of a failed check, else the request message', async () => {
		const vm = section()
		axios.get.mockRejectedValueOnce({
			response: { data: { message: 'Not an admin' } },
			message: 'Request failed',
		})
		await vm.check()
		expect(vm.error).toBe('Not an admin')
		axios.get.mockRejectedValueOnce(new Error('Network Error'))
		await vm.check()
		expect(vm.error).toBe('Network Error')
		expect(vm.checking).toBe(false)
	})

	it('previews the repair plan of one check and words it', async () => {
		axios.get.mockResolvedValue({ data: { count: 3 } })
		const vm = section()
		vm.plans = { other: { count: 1 } }
		await vm.preview('orphans')
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/repair-plan',
			{ params: { check: 'orphans' } },
		)
		expect(vm.plans).toEqual({ other: { count: 1 }, orphans: { count: 3 } })
		expect(vm.planText('orphans')).toBe('would fix 3')
		expect(vm.planText('missing')).toBe('')
	})

	it('applies a repair and checks again', async () => {
		axios.post.mockResolvedValue({ data: {} })
		axios.get.mockResolvedValue({ data: { findings: [] } })
		const vm = section()
		const repaired = vm.apply('orphans')
		expect(vm.repairing).toBe('orphans')
		await repaired
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/repair',
			{ check: 'orphans' },
		)
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/consistency',
		)
		expect(vm.repairing).toBeNull()
	})

	it('keeps the error of a failed repair and does not check again', async () => {
		axios.post.mockRejectedValue(new Error('Locked'))
		const vm = section()
		await vm.apply('orphans')
		expect(vm.error).toBe('Locked')
		expect(axios.get).not.toHaveBeenCalled()
		expect(vm.repairing).toBeNull()
	})

	it('starts a reindex for the typed scope and follows its run', async () => {
		axios.post.mockResolvedValue({ data: { id: 'run-1', total: 40 } })
		const vm = section()
		Object.assign(vm, {
			register: '3',
			schema: '7',
			ids: 'a,b',
			runDetails: { processed: 9 },
		})
		await vm.reindex()
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/reindex',
			{ body: { register: '3', schema: '7', ids: 'a,b' } },
		)
		expect(vm.run).toEqual({ id: 'run-1', total: 40 })
		expect(vm.runDetails).toBeNull()
		expect(vm.starting).toBe(false)
		expect(vm.progressLabel).toBe('0 / 40')
	})

	it('reads the latest reindex run of the last day for its progress', async () => {
		axios.get.mockResolvedValue({
			data: { results: [{ details: { processed: 12, failed: 2 } }] },
		})
		const vm = section()
		vm.run = { total: 40 }
		await vm.refreshRun()
		expect(axios.get).toHaveBeenCalledWith(
			'/apps/openregister/api/operations/runs',
			{ params: { job: 'reindex-job', hours: 24, limit: 1 } },
		)
		expect(vm.progressLabel).toBe('12 / 40')
		expect(vm.runFailed).toBe(2)
		axios.get.mockResolvedValue({ data: { results: [] } })
		await vm.refreshRun()
		expect(vm.runDetails).toBeNull()
	})
})
