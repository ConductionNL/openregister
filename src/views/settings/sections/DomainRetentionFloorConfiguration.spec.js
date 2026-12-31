/*!
 * DomainRetentionFloorConfiguration: shows the audit retention floor, asks for
 * a reason when it is lowered below ten years and stores both.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 * @spec openspec/changes/audit-retention-default-floor/specs/audit-trail-immutable/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import DomainRetentionFloorConfiguration, {
	isBelowDefault,
	periodDays,
} from './DomainRetentionFloorConfiguration.vue'
import { useSettingsStore } from '../../../store/settings.js'

jest.mock('../../../store/settings.js', () => {
	const { reactive } = require('vue')
	const store = reactive({
		saving: false,
		loadAuditSettings: jest.fn(),
		updateAuditSettings: jest.fn(),
	})
	return { useSettingsStore: () => store }
})
jest.mock('@nextcloud/vue', () => {
	const { h } = require('vue')
	const stub = (name) => ({
		name,
		inheritAttrs: false,
		render() {
			const slots = Object.values(this.$slots).map((s) => s({}))
			return h('div', { ...this.$attrs, class: `stub-${name}` }, slots)
		},
	})
	return {
		__esModule: true,
		NcButton: stub('NcButton'),
		NcTextField: stub('NcTextField'),
	}
})

/**
 * Mount the section.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountIt() {
	const wrapper = mount(DomainRetentionFloorConfiguration, {
		global: { mocks: { t: (app, text) => text } },
	})
	await flushPromises()
	return wrapper
}

describe('isBelowDefault', () => {
	it('counts months and years by the calendar, as the server does', () => {
		expect(isBelowDefault('P120M')).toBe(false)
		expect(isBelowDefault('P3650D')).toBe(true)
		expect(isBelowDefault('P10Y')).toBe(false)
		expect(isBelowDefault('P9Y11M')).toBe(true)
	})

	it('is false for text that is not a date duration', () => {
		expect(isBelowDefault('ten years')).toBe(false)
	})
})

describe('periodDays', () => {
	it('counts an ISO 8601 date duration in days', () => {
		expect(periodDays('P10Y')).toBe(3650)
		expect(periodDays('P6M')).toBe(180)
		expect(periodDays('P2W')).toBe(14)
	})

	it('refuses text that is not a date duration', () => {
		expect(periodDays('ten years')).toBeNull()
		expect(periodDays('P')).toBeNull()
		expect(periodDays('')).toBeNull()
	})
})

describe('DomainRetentionFloorConfiguration', () => {
	let store
	beforeEach(() => {
		store = useSettingsStore()
		store.loadAuditSettings.mockReset()
		store.updateAuditSettings.mockReset()
		store.saving = false
	})

	it('shows the stored floor and its reason', async () => {
		store.loadAuditSettings.mockResolvedValue({
			domainRetentionFloor: 'P5Y',
			domainRetentionFloorReason: 'Statutory five years',
		})
		const wrapper = await mountIt()

		expect(wrapper.vm.period).toBe('P5Y')
		expect(wrapper.vm.reason).toBe('Statutory five years')
		expect(wrapper.vm.loading).toBe(false)
	})

	it('shows P10Y when nothing is stored', async () => {
		store.loadAuditSettings.mockResolvedValue({})
		const wrapper = await mountIt()

		expect(wrapper.vm.period).toBe('P10Y')
		expect(wrapper.vm.needsReason).toBe(false)
	})

	it('refuses a floor below ten years without a reason', async () => {
		store.loadAuditSettings.mockResolvedValue({})
		const wrapper = await mountIt()
		wrapper.vm.period = 'P1Y'

		expect(wrapper.vm.needsReason).toBe(true)
		expect(wrapper.vm.canSave).toBe(false)
		await wrapper.vm.save()
		expect(store.updateAuditSettings).not.toHaveBeenCalled()
	})

	it('stores a floor below ten years together with its reason', async () => {
		store.loadAuditSettings.mockResolvedValue({})
		const wrapper = await mountIt()
		wrapper.vm.period = ' P1Y '
		wrapper.vm.reason = ' Retention in the sector code '
		await wrapper.vm.save()

		expect(store.updateAuditSettings).toHaveBeenCalledWith(
			{
				domainRetentionFloor: 'P1Y',
				domainRetentionFloorReason: 'Retention in the sector code',
			},
			expect.any(Object),
		)
	})

	it('stores a floor of ten years or more with no reason', async () => {
		store.loadAuditSettings.mockResolvedValue({
			domainRetentionFloor: 'P1Y',
			domainRetentionFloorReason: 'old reason',
		})
		const wrapper = await mountIt()
		wrapper.vm.period = 'P12Y'
		await wrapper.vm.save()

		expect(store.updateAuditSettings.mock.calls[0][0]).toEqual({
			domainRetentionFloor: 'P12Y',
			domainRetentionFloorReason: '',
		})
	})

	it('does not save text that is not a duration', async () => {
		store.loadAuditSettings.mockResolvedValue({})
		const wrapper = await mountIt()
		wrapper.vm.period = 'soon'

		expect(wrapper.vm.periodInvalid).toBe(true)
		expect(wrapper.vm.canSave).toBe(false)
	})
})
