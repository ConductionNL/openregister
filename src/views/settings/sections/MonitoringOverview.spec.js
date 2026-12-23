/*!
 * The Monitoring tab shows what /api/health and /api/monitoring answer: the checks,
 * the last request window with the alert thresholds, the totals and the metrics access.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import MonitoringOverview, {
	fulfilledData,
	healthDocument,
} from './MonitoringOverview.vue'

jest.mock('@nextcloud/axios', () => ({ get: jest.fn() }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => '/index.php' + path,
}))
jest.mock('@nextcloud/vue', () => ({ NcButton: {}, NcNoteCard: {} }))
jest.mock('vue-material-design-icons/Refresh.vue', () => ({}))
jest.mock('../../../components/shared/SettingsSection.vue', () => ({}))

const SUMMARY = {
	window: { minutes: 5, requests: 1840, errors: 3, averageMs: 84 },
	alerts: {
		errorRate: { threshold: 5, exceeded: false },
		responseTime: { threshold: 1000, exceeded: true },
	},
	totals: { objects: 48211, registers: 12, schemas: null },
	metrics: { tokenSet: true, allowedRanges: 2 },
}

/**
 * The component's state, computed values and methods on a plain object.
 *
 * @return {object} The view model
 */
function tab() {
	const vm = {
		...MonitoringOverview.data(),
		t: (app, text, vars = {}) =>
			text.replace(/{(\w+)}/g, (m, k) => (k in vars ? String(vars[k]) : m)),
	}
	for (const [name, method] of Object.entries(MonitoringOverview.methods)) {
		vm[name] = method.bind(vm)
	}
	for (const [name, getter] of Object.entries(MonitoringOverview.computed)) {
		Object.defineProperty(vm, name, { get: getter.bind(vm), configurable: true })
	}
	return vm
}

describe('MonitoringOverview', () => {
	beforeEach(() => axios.get.mockReset())

	it('reads health and the figures, and shows each check, threshold and total', async () => {
		axios.get.mockImplementation((url) =>
			Promise.resolve({
				data: url.endsWith('/api/health')
					? { status: 'ok', checks: { database: 'ok', filesystem: 'ok' } }
					: SUMMARY,
			}),
		)
		const vm = tab()

		await vm.load()

		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/health',
		)
		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/monitoring',
		)
		expect(vm.failed).toBe(false)
		expect(vm.healthChecks).toEqual([
			{ id: 'database', passed: true, message: '' },
			{ id: 'filesystem', passed: true, message: '' },
		])
		expect(vm.statusLabel(vm.health.status)).toBe('Passed')
		expect(vm.windowDescription).toBe(
			'Last window: 5 min, updated at every alert check',
		)
		expect(vm.alertRows).toEqual([
			{
				key: 'error-rate',
				label: 'Error rate',
				threshold: '5%',
				outcome: 'Within threshold',
				tone: 'good',
			},
			{
				key: 'response-time',
				label: 'Response time (95th percentile)',
				threshold: '1000 ms',
				outcome: 'Exceeded',
				tone: 'bad',
			},
		])
		expect(vm.totals.map((total) => total.value)).toEqual([48211, 12, null])
		expect(vm.metricsPath).toBe('/index.php/apps/openregister/api/metrics')
	})

	it('still shows the checks when health answers 503', async () => {
		axios.get.mockImplementation((url) =>
			url.endsWith('/api/health')
				? Promise.reject({
						response: {
							status: 503,
							data: {
								status: 'error',
								checks: { database: 'failed: connection refused' },
							},
						},
					})
				: Promise.resolve({ data: SUMMARY }),
		)
		const vm = tab()

		await vm.load()

		expect(vm.statusLabel(vm.health.status)).toBe('Error')
		expect(vm.pillTone(vm.health.status)).toBe('bad')
		expect(vm.healthChecks).toEqual([
			{ id: 'database', passed: false, message: 'connection refused' },
		])
	})

	it('says the figures could not be loaded when /api/monitoring fails', async () => {
		axios.get.mockImplementation((url) =>
			url.endsWith('/api/health')
				? Promise.resolve({ data: { status: 'degraded', checks: {} } })
				: Promise.reject(new Error('403')),
		)
		const vm = tab()

		await vm.load()

		expect(vm.failed).toBe(true)
		expect(vm.summary).toBeNull()
		expect(vm.statusLabel('degraded')).toBe('Warning')
		expect(vm.pillTone('degraded')).toBe('warn')
	})

	it('names an unset threshold and has no window description before the second alert check', () => {
		const vm = tab()
		vm.summary = {
			...SUMMARY,
			window: null,
			alerts: {
				errorRate: { threshold: null, exceeded: false },
				responseTime: { threshold: null, exceeded: false },
			},
		}

		expect(vm.windowDescription).toBe('')
		expect(
			vm.alertRows.map((row) => [row.threshold, row.outcome, row.tone]),
		).toEqual([
			[null, 'Not set', 'neutral'],
			[null, 'Not set', 'neutral'],
		])
	})
})

describe('MonitoringOverview settled results', () => {
	it('takes the health document from an answer or a refusal, only when it has a status', () => {
		expect(
			healthDocument({
				status: 'fulfilled',
				value: { data: { status: 'ok' } },
			}),
		).toEqual({ status: 'ok' })
		expect(
			healthDocument({
				status: 'rejected',
				reason: { response: { data: { status: 'error' } } },
			}),
		).toEqual({ status: 'error' })
		expect(
			healthDocument({ status: 'fulfilled', value: { data: { checks: [] } } }),
		).toBeNull()
		expect(
			healthDocument({ status: 'fulfilled', value: { data: 'down' } }),
		).toBeNull()
		expect(
			healthDocument({ status: 'rejected', reason: new Error('network') }),
		).toBeNull()
	})

	it('takes the body of a fulfilled request only', () => {
		expect(
			fulfilledData({ status: 'fulfilled', value: { data: { a: 1 } } }),
		).toEqual({ a: 1 })
		expect(fulfilledData({ status: 'fulfilled', value: {} })).toBeNull()
		expect(
			fulfilledData({
				status: 'rejected',
				reason: { response: { data: { a: 1 } } },
			}),
		).toBeNull()
	})
})
