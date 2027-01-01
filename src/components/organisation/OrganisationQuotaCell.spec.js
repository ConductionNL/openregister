/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { flushPromises, mount } from '@vue/test-utils'
import OrganisationQuotaCell from './OrganisationQuotaCell.vue'

jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))

const cell = (wrapper) => wrapper.get('[data-testid="organisation-quota-percent"]')

describe('OrganisationQuotaCell', () => {
	it('shows a dash for an organisation without quota', () => {
		const wrapper = mount(OrganisationQuotaCell, { props: { row: { uuid: 'a' }, fetchUsage: jest.fn() } })
		expect(cell(wrapper).text()).toBe('-')
		expect(cell(wrapper).classes()).not.toContain('quotaPercent--high')
	})

	it('shows the highest share in use from the row itself', () => {
		const row = { uuid: 'a', quota: { users: 10 }, usage: { users: 4 } }
		const fetchUsage = jest.fn()
		const wrapper = mount(OrganisationQuotaCell, { props: { row, fetchUsage } })
		expect(cell(wrapper).text()).toBe('40%')
		// A users quota is counted on the row, so nothing is measured.
		expect(fetchUsage).not.toHaveBeenCalled()
	})

	it('reads the measured usage for a record quota and marks nine tenths as high', async () => {
		const row = { uuid: 'b', quota: { objects: 100 }, usage: {} }
		const fetchUsage = jest.fn().mockResolvedValue({ objects: 95 })
		const wrapper = mount(OrganisationQuotaCell, { props: { row, fetchUsage } })
		expect(cell(wrapper).text()).toBe('-')
		await flushPromises()
		expect(fetchUsage).toHaveBeenCalledWith('b')
		expect(cell(wrapper).text()).toBe('95%')
		expect(cell(wrapper).classes()).toContain('quotaPercent--high')
	})

	it('drops a measurement that arrives after the row changed', async () => {
		let resolveFirst
		const fetchUsage = jest.fn()
			.mockImplementationOnce(() => new Promise((resolve) => { resolveFirst = resolve }))
			.mockResolvedValueOnce(null)
		const wrapper = mount(OrganisationQuotaCell, {
			props: { row: { uuid: 'c', quota: { storage: 10 }, usage: {} }, fetchUsage },
		})
		await wrapper.setProps({ row: { uuid: 'd', quota: { storage: 10 }, usage: { storage: 1 } } })
		resolveFirst({ storage: 9 })
		await flushPromises()
		expect(cell(wrapper).text()).toBe('10%')
	})
})
