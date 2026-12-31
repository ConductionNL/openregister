/*!
 * relationTab binds a tab to one object (reloading it when the object
 * changes), builds the object's API URLs, formats dates, and keeps the
 * failure state; storeRelationTab reads its items and loading flag from the
 * relation store under the object's key, loads through it and unlinks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side tab plumbing.
 */

import { flushPromises, mount } from '@vue/test-utils'
import { objectKey } from '../../store/modules/object-relations/relationCache.js'
import { relationTab, storeRelationTab } from './relationTab.js'

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, vars) =>
		path.replace(/\{(\w+)\}/g, (match, key) => vars[key]),
}))

const props = { register: 3, schema: 'case', objectId: 'obj-1' }

function mountTab(definition, extra = {}) {
	return mount({ ...definition, template: '<div />', ...extra }, { props })
}

describe('relationTab', () => {
	it('loads when mounted with an object and again when it changes', async () => {
		const load = jest.fn()
		const wrapper = mountTab({ mixins: [relationTab], methods: { load } })
		expect(load).toHaveBeenCalledTimes(1)

		await wrapper.setProps({ objectId: 'obj-2' })

		expect(load).toHaveBeenCalledTimes(2)
	})

	it('does not load for an empty object id', async () => {
		const load = jest.fn()
		const wrapper = mountTab({ mixins: [relationTab], methods: { load } }, {})
		load.mockClear()

		await wrapper.setProps({ objectId: '' })

		expect(load).not.toHaveBeenCalled()
	})

	it('names the object a store action takes', () => {
		const wrapper = mountTab({ mixins: [relationTab], methods: { load() {} } })

		expect(wrapper.vm.relationObject).toEqual({
			register: 3,
			schema: 'case',
			id: 'obj-1',
		})
	})

	it('builds the API URL of the object and lets extra variables in', () => {
		const wrapper = mountTab({ mixins: [relationTab], methods: { load() {} } })

		expect(wrapper.vm.objectApiUrl('/emails')).toBe(
			'/apps/openregister/api/v1/objects/3/case/obj-1/emails',
		)
		expect(wrapper.vm.objectApiUrl('/emails/{mail}', { mail: 'm9' })).toBe(
			'/apps/openregister/api/v1/objects/3/case/obj-1/emails/m9',
		)
	})

	it('formats a date in the locale, or gives the value back', () => {
		const wrapper = mountTab({ mixins: [relationTab], methods: { load() {} } })

		expect(wrapper.vm.formatDate('')).toBe('')
		expect(wrapper.vm.formatDate(null)).toBe('')
		expect(wrapper.vm.formatDate('not a date')).toBe('not a date')
		expect(wrapper.vm.formatDate('2026-12-21T10:00:00Z')).toBe(
			new Date('2026-12-21T10:00:00Z').toLocaleString(),
		)
	})

	it('keeps the server error, else the message, and clears both', () => {
		const wrapper = mountTab({ mixins: [relationTab], methods: { load() {} } })

		wrapper.vm.showFailure({
			response: { data: { error: 'Denied' } },
			message: 'x',
		})
		expect([wrapper.vm.error, wrapper.vm.errorMessage]).toEqual([true, 'Denied'])

		wrapper.vm.showFailure({ message: 'Network down' })
		expect(wrapper.vm.errorMessage).toBe('Network down')

		wrapper.vm.showFailure({})
		expect(wrapper.vm.errorMessage).toBe('')
		expect(wrapper.vm.error).toBe(true)

		wrapper.vm.showFailure({ message: 'again' })
		wrapper.vm.clearFailure()
		expect([wrapper.vm.error, wrapper.vm.errorMessage]).toEqual([false, ''])
	})
})

describe('storeRelationTab', () => {
	const key = objectKey({ register: 3, schema: 'case', id: 'obj-1' })

	function makeStore() {
		return {
			byObject: { [key]: [{ id: 'a' }, { id: 'b' }] },
			loading: { [key]: true },
			fetch: jest.fn().mockResolvedValue(),
			unlink: jest.fn().mockResolvedValue(),
		}
	}

	it('reads items and loading from the store under the object key', () => {
		const store = makeStore()
		const wrapper = mountTab(storeRelationTab(() => store))

		expect(wrapper.vm.items).toEqual([{ id: 'a' }, { id: 'b' }])
		expect(wrapper.vm.loading).toBe(true)
	})

	it('has no items and is not loading for an object the store does not know', () => {
		const store = {
			byObject: {},
			loading: {},
			fetch: jest.fn(),
			unlink: jest.fn(),
		}
		const wrapper = mountTab(storeRelationTab(() => store))

		expect(wrapper.vm.items).toEqual([])
		expect(wrapper.vm.loading).toBe(false)
	})

	it('fetches the object on mount', () => {
		const store = makeStore()
		mountTab(storeRelationTab(() => store))

		expect(store.fetch).toHaveBeenCalledWith({
			register: 3,
			schema: 'case',
			id: 'obj-1',
		})
	})

	it('shows a failed fetch and clears it on the next load', async () => {
		const store = makeStore()
		store.fetch.mockRejectedValueOnce(new Error('Boom'))
		const wrapper = mountTab(storeRelationTab(() => store))
		await flushPromises()
		expect(wrapper.vm.errorMessage).toBe('Boom')

		await wrapper.vm.load()

		expect(wrapper.vm.error).toBe(false)
		expect(wrapper.vm.errorMessage).toBe('')
	})

	it('unlinks through the store and reports the new count', async () => {
		const store = makeStore()
		const wrapper = mountTab(storeRelationTab(() => store))

		await wrapper.vm.unlink('a', 'changed')

		expect(store.unlink).toHaveBeenCalledWith(
			{ register: 3, schema: 'case', id: 'obj-1' },
			'a',
		)
		expect(wrapper.emitted('changed')).toEqual([[2]])
	})

	it('shows a failed unlink and emits nothing', async () => {
		const store = makeStore()
		store.unlink.mockRejectedValueOnce(new Error('Locked'))
		const wrapper = mountTab(storeRelationTab(() => store))

		await wrapper.vm.unlink('a', 'changed')

		expect(wrapper.vm.errorMessage).toBe('Locked')
		expect(wrapper.emitted('changed')).toBeUndefined()
	})
})
