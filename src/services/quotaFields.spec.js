/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The quota form bindings: MB in the form, bytes in the stored quota, and 0
 * meaning unlimited.
 *
 * @spec exclude Unit test of client-side quota form bindings.
 */

import { quotaFields, unlimitedQuota } from './quotaFields.js'

const MB = 1024 * 1024

/**
 * @param {object} quotaItem The form item the component names
 * @return {object} The mixin methods and computeds bound to that item
 */
function bind(quotaItem) {
	const vm = { quotaItem }
	Object.entries(quotaFields.methods).forEach(([name, fn]) => {
		vm[name] = fn.bind(vm)
	})
	Object.entries(quotaFields.computed).forEach(([name, fn]) => {
		Object.defineProperty(vm, name, { get: fn.bind(vm) })
	})
	return vm
}

describe('quotaFields', () => {
	it('starts without limits: every dimension is 0', () => {
		expect(unlimitedQuota()).toEqual({
			storage: 0,
			bandwidth: 0,
			requests: 0,
			users: 0,
			groups: 0,
		})
	})

	it('stores the MB entered as bytes and shows the bytes stored as whole MB', () => {
		const vm = bind({})

		vm.updateStorageQuota('5')
		vm.updateBandwidthQuota(2)

		expect(vm.quotaItem.quota.storage).toBe(5 * MB)
		expect(vm.quotaItem.quota.bandwidth).toBe(2 * MB)
		expect(vm.storageQuotaMB).toBe(5)
		expect(vm.bandwidthQuotaMB).toBe(2)
	})

	it('rounds a stored byte count to the nearest whole MB', () => {
		const vm = bind({ quota: { storage: Math.round(1.6 * MB), bandwidth: 0 } })

		expect(vm.storageQuotaMB).toBe(2)
	})

	it('reads 0 MB for an item without a quota and creates none on read', () => {
		const item = {}
		const vm = bind(item)

		expect(vm.storageQuotaMB).toBe(0)
		expect(vm.bandwidthQuotaMB).toBe(0)
		expect(item.quota).toBeUndefined()
	})

	it('treats an empty entry as 0, the unlimited value', () => {
		const vm = bind({ quota: { storage: 3 * MB } })

		vm.updateStorageQuota('')
		vm.updateRequestQuota(undefined)

		expect(vm.quotaItem.quota.storage).toBe(0)
		expect(vm.quotaItem.quota.requests).toBe(0)
	})

	it('keeps requests, users, groups and objects as plain counts, not bytes', () => {
		const vm = bind({})

		vm.updateRequestQuota('100')
		vm.updateUserQuota('7')
		vm.updateGroupQuota('3')
		vm.updateObjectQuota('250')

		expect(vm.quotaItem.quota).toMatchObject({
			requests: 100,
			users: 7,
			groups: 3,
			objects: 250,
		})
	})

	it('trims the schema the object quota counts, and null counts every schema', () => {
		const vm = bind({})

		vm.updateObjectQuotaSchema('  zaak  ')
		expect(vm.quotaItem.quota.objectsSchema).toBe('zaak')

		vm.updateObjectQuotaSchema('   ')
		expect(vm.quotaItem.quota.objectsSchema).toBeNull()

		vm.updateObjectQuotaSchema(undefined)
		expect(vm.quotaItem.quota.objectsSchema).toBeNull()
	})

	it('keeps the other dimensions when one is changed', () => {
		const vm = bind({ quota: { storage: 4 * MB, users: 9 } })

		vm.updateGroupQuota('2')

		expect(vm.quotaItem.quota).toEqual({ storage: 4 * MB, users: 9, groups: 2 })
	})
})
